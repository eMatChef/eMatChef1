#!/usr/bin/env bash
# Tägliches, verschlüsseltes Backup an einen oder mehrere externe Orte (restic). Anleitung: deploy/BACKUP.md
#
# Auf dem Server als root:
#   backup.sh init                       # Schlüssel erzeugen (falls keiner da ist), Ziele anlegen
#   backup.sh run                        # sichern, alte Stände nach Aufbewahrung entfernen, Heartbeat senden
#   backup.sh status                     # Alter des letzten Backups je Ziel; Exit 1, wenn älter als 26 Stunden
#   backup.sh restore-test [ziel]        # neuesten Stand in eine Wegwerf-Datenbank zurückspielen und prüfen
#   backup.sh restic <ziel> <argumente>  # restic direkt gegen ein Ziel, z. B. «snapshots»
#   backup.sh cron                       # /etc/cron.d/ematchef-backup und Logrotation anlegen
#
# Einstellungen: /etc/ematchef/backup.env (Vorlage: deploy/backup.env.example)
# Das Skript braucht den Repo-Stand des Servers nicht und kann ausserhalb von /opt/ematchef/prod liegen.
set -euo pipefail

CONFIG="${EMATCHEF_BACKUP_CONFIG:-/etc/ematchef/backup.env}"
if [[ -f "$CONFIG" ]]; then
  # shellcheck disable=SC1090
  source "$CONFIG"
fi

ROOT="${EMATCHEF_PROD_ROOT:-/opt/ematchef/prod}"
PROJECT="${COMPOSE_PROJECT_NAME:-ematchef-prod}"
TARGETS="${EMATCHEF_BACKUP_TARGETS:-}"
KEY_FILE="${EMATCHEF_BACKUP_KEY_FILE:-/etc/ematchef/backup.key}"
STATE_DIR="${EMATCHEF_BACKUP_STATE_DIR:-/var/lib/ematchef-backup}"
MAX_AGE_HOURS="${EMATCHEF_BACKUP_MAX_AGE_HOURS:-26}"
KEEP_DAILY="${EMATCHEF_BACKUP_KEEP_DAILY:-14}"
KEEP_WEEKLY="${EMATCHEF_BACKUP_KEEP_WEEKLY:-8}"
KEEP_MONTHLY="${EMATCHEF_BACKUP_KEEP_MONTHLY:-12}"
PG_IMAGE="${EMATCHEF_BACKUP_PG_IMAGE:-postgres:16-alpine}"
STAGE="${STATE_DIR}/stage"
DUMP="${STAGE}/datenbank.dump"
CRON_FILE=/etc/cron.d/ematchef-backup
LOG_FILE=/var/log/ematchef-backup.log

umask 077

log() { echo "$(date -u +%Y-%m-%dT%H:%M:%SZ) $*"; }
fail() { log "Fehler: $*" >&2; exit 1; }

require_config() {
  [[ -f "$CONFIG" ]] || fail "Einstellungen fehlen: ${CONFIG} (Vorlage: deploy/backup.env.example)."
  [[ -n "$TARGETS" ]] || fail "EMATCHEF_BACKUP_TARGETS ist leer (${CONFIG})."
  command -v restic >/dev/null || fail "restic ist nicht installiert (apt install restic)."
  local t
  for t in $TARGETS; do repo_of "$t" >/dev/null; done
}

repo_of() {
  [[ "$1" =~ ^[a-z][a-z0-9_]*$ ]] || fail "Ungültiger Zielname «$1» (erlaubt: a-z, 0-9, _)."
  local var="EMATCHEF_BACKUP_REPO_$1"
  [[ -n "${!var:-}" ]] || fail "${var} fehlt in ${CONFIG}."
  printf '%s' "${!var}"
}

restic_for() {
  local target="$1" repo
  shift
  repo="$(repo_of "$target")" || return 1
  [[ -s "$KEY_FILE" ]] || { log "Fehler: Schlüssel fehlt: ${KEY_FILE}." >&2; return 1; }
  RESTIC_REPOSITORY="$repo" RESTIC_PASSWORD_FILE="$KEY_FILE" restic "$@"
}

heartbeat() {
  [[ -n "${EMATCHEF_BACKUP_HEARTBEAT_URL:-}" ]] || return 0
  curl -fsS -m 20 --retry 3 -o /dev/null "${EMATCHEF_BACKUP_HEARTBEAT_URL}$1" \
    || log "Hinweis: Heartbeat nicht zugestellt." >&2
}

do_init() {
  require_config
  if [[ ! -s "$KEY_FILE" ]]; then
    mkdir -p "$(dirname "$KEY_FILE")"
    openssl rand -hex 32 > "$KEY_FILE"
    log "Neuer Schlüssel: ${KEY_FILE}. JETZT zusätzlich im Passwortmanager ablegen, ohne ihn ist kein Backup lesbar."
  fi
  local t
  for t in $TARGETS; do
    if restic_for "$t" cat config >/dev/null 2>&1; then
      log "Ziel «${t}» ist bereits angelegt."
    else
      restic_for "$t" init
    fi
  done
}

dump_database() {
  log "Datenbank sichern …"
  # Unkomprimiert (-Z0): restic komprimiert selbst und erkennt so unveränderte Teile zwischen den Tagen.
  (cd "$ROOT" && docker compose -p "$PROJECT" exec -T db \
    sh -c 'pg_dump -Fc -Z0 -U "$POSTGRES_USER" -d "$POSTGRES_DB"') > "$DUMP" || return 1
  [[ -s "$DUMP" ]] || return 1
  (cd "$ROOT" && docker compose -p "$PROJECT" exec -T db pg_restore --list) < "$DUMP" >/dev/null || return 1
}

backup_target() {
  local target="$1"
  shift
  log "Ziel «${target}»: sichern …"
  restic_for "$target" unlock >/dev/null || return 1 # entfernt nur verwaiste Sperren
  restic_for "$target" backup --quiet --host "$PROJECT" --tag ematchef "$@" || return 1
  date -u +%s > "${STATE_DIR}/${target}.ok"

  local forget=(forget --quiet --host "$PROJECT" --tag ematchef --group-by host
    --keep-daily "$KEEP_DAILY" --keep-weekly "$KEEP_WEEKLY" --keep-monthly "$KEEP_MONTHLY")
  # Sonntags zusätzlich Speicher freigeben und das Ziel auf Fehler prüfen.
  [[ "$(date -u +%u)" == 7 ]] && forget+=(--prune)
  restic_for "$target" "${forget[@]}" || return 1
  if [[ "$(date -u +%u)" == 7 ]]; then
    restic_for "$target" check --quiet || return 1
  fi
  log "Ziel «${target}»: OK"
}

do_run() {
  local errors=0 paths=() p t
  # Bricht das Skript unerwartet ab, geht trotzdem eine Meldung hinaus.
  trap 'rc=$?; if (( rc != 0 )); then heartbeat /fail; fi' EXIT
  require_config
  mkdir -p "$STATE_DIR"
  exec 9>"${STATE_DIR}/lock"
  flock -n 9 || fail "Ein anderer Backup-Lauf ist noch aktiv."
  # Erst mit der Sperre aufräumen, sonst löscht ein zweiter Lauf den Dump des ersten.
  trap 'rc=$?; rm -rf "$STAGE"; if (( rc != 0 )); then heartbeat /fail; fi' EXIT
  rm -rf "$STAGE"
  mkdir -p "$STAGE"

  # Ohne Datenbank entsteht kein neuer Stand, damit «latest» immer vollständig ist.
  dump_database || fail "Datenbank-Dump fehlgeschlagen, nichts gesichert."
  paths+=("$DUMP")

  # Ohne diese Dateien lässt sich eMatChef nicht vollständig wiederherstellen.
  for p in "${ROOT}/.env" "${ROOT}/backend/config/jwt"; do
    if [[ -e "$p" ]]; then
      paths+=("$p")
    else
      log "Fehler: ${p} fehlt." >&2
      errors=1
    fi
  done
  # Je nach Umgebung vorhanden. Zusätzliche Pfade: EMATCHEF_BACKUP_EXTRA_PATHS (durch Leerzeichen getrennt).
  for p in "${ROOT}/docker-compose.override.yml" "${ROOT}/backend/.env.local" \
    "${ROOT}/backend/var/app" "${ROOT}/backend/var/uploads" ${EMATCHEF_BACKUP_EXTRA_PATHS:-}; do
    if [[ -e "$p" ]]; then paths+=("$p"); else log "Hinweis: ${p} nicht vorhanden, übersprungen."; fi
  done

  for t in $TARGETS; do
    # Ein ausgefallenes Ziel darf das andere nicht verhindern.
    if ! backup_target "$t" "${paths[@]}"; then
      log "Fehler: Ziel «${t}» fehlgeschlagen." >&2
      errors=1
    fi
  done

  (( errors == 0 )) || fail "Backup unvollständig, siehe oben."
  heartbeat ""
  log "Backup vollständig."
}

do_status() {
  require_config
  local t last age rc=0
  for t in $TARGETS; do
    if [[ ! -s "${STATE_DIR}/${t}.ok" ]]; then
      echo "${t}: noch kein Backup"
      rc=1
      continue
    fi
    last="$(< "${STATE_DIR}/${t}.ok")"
    age=$(( ($(date -u +%s) - last) / 3600 ))
    if (( age >= MAX_AGE_HOURS )); then
      echo "${t}: ZU ALT, letztes Backup vor ${age} Stunden"
      rc=1
    else
      echo "${t}: OK, letztes Backup vor ${age} Stunden"
    fi
  done
  return "$rc"
}

RESTORE_DIR=""
RESTORE_CONTAINER=""
cleanup_restore_test() {
  [[ -z "$RESTORE_CONTAINER" ]] || docker rm -f -v "$RESTORE_CONTAINER" >/dev/null 2>&1 || true
  [[ -z "$RESTORE_DIR" ]] || rm -rf "$RESTORE_DIR"
}

do_restore_test() {
  require_config
  local target="${1:-${TARGETS%% *}}" dump expected actual migrations waited=0
  mkdir -p "$STATE_DIR"
  trap cleanup_restore_test EXIT
  RESTORE_DIR="$(mktemp -d "${STATE_DIR}/restore-test.XXXXXX")"

  log "Probe: neuesten Stand von «${target}» holen …"
  restic_for "$target" restore latest --quiet --host "$PROJECT" --tag ematchef --target "$RESTORE_DIR"
  dump="${RESTORE_DIR}${DUMP}"
  [[ -s "$dump" ]] || fail "Im Backup fehlt der Datenbank-Dump."
  [[ -s "${RESTORE_DIR}${ROOT}/.env" ]] || fail "Im Backup fehlt .env."
  compgen -G "${RESTORE_DIR}${ROOT}/backend/config/jwt/*.pem" >/dev/null || fail "Im Backup fehlen die JWT-Schlüssel."

  # Eigener Container ohne Netzwerk: die laufende Datenbank wird nicht berührt.
  RESTORE_CONTAINER="ematchef-restore-test-$$"
  docker run -d --name "$RESTORE_CONTAINER" --network none --memory 1g \
    -e POSTGRES_USER=probe -e POSTGRES_DB=probe -e POSTGRES_HOST_AUTH_METHOD=trust "$PG_IMAGE" >/dev/null
  # -h 127.0.0.1: der Init-Server des Images hört nur auf den Socket und zählt noch nicht als bereit.
  until docker exec "$RESTORE_CONTAINER" pg_isready -q -h 127.0.0.1 -U probe -d probe 2>/dev/null; do
    (( waited < 120 )) || fail "Probe-Datenbank nach 120 Sekunden nicht bereit."
    sleep 1
    waited=$((waited + 1))
  done
  docker exec -i "$RESTORE_CONTAINER" pg_restore -U probe -d probe --no-owner --no-privileges --exit-on-error < "$dump"

  expected="$(docker exec -i "$RESTORE_CONTAINER" pg_restore --list < "$dump" | grep -c ' TABLE DATA ' || true)"
  actual="$(docker exec "$RESTORE_CONTAINER" psql -U probe -d probe -Atc \
    "select count(*) from pg_tables where schemaname not in ('pg_catalog','information_schema')")"
  migrations="$(docker exec "$RESTORE_CONTAINER" psql -U probe -d probe -Atc 'select count(*) from doctrine_migration_versions')"
  if (( expected == 0 || expected != actual || migrations == 0 )); then
    fail "Probe fehlgeschlagen: ${actual} von ${expected} Tabellen, ${migrations} Migrationen."
  fi
  log "Probe OK: ${actual} Tabellen und ${migrations} Migrationen aus «${target}» zurückgespielt."
}

do_cron() {
  require_config
  local self
  self="$(readlink -f "$0")"
  cat > "${CRON_FILE}.tmp" <<CRON
# Von deploy/backup.sh verwaltet, siehe deploy/BACKUP.md.
SHELL=/bin/bash
PATH=/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin
30 1 * * * root bash ${self} run >> ${LOG_FILE} 2>&1
30 4 2 * * root bash ${self} restore-test >> ${LOG_FILE} 2>&1
CRON
  chmod 0644 "${CRON_FILE}.tmp"
  mv "${CRON_FILE}.tmp" "$CRON_FILE"
  touch "$LOG_FILE"
  cat > /etc/logrotate.d/ematchef-backup <<ROTATE
${LOG_FILE} {
  monthly
  rotate 6
  compress
  missingok
  notifempty
}
ROTATE
  chmod 0644 /etc/logrotate.d/ematchef-backup
  cat "$CRON_FILE"
}

cmd="${1:-}"
shift || true
case "$cmd" in
  init) do_init ;;
  run) do_run ;;
  status) do_status ;;
  restore-test) do_restore_test "${1:-}" ;;
  restic)
    [[ $# -ge 2 ]] || fail "Aufruf: backup.sh restic <ziel> <argumente>"
    require_config
    restic_for "$@"
    ;;
  cron) do_cron ;;
  *) sed -n '2,13p' "$0"; exit 2 ;;
esac
