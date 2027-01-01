#!/usr/bin/env bash
# Tägliches, verschlüsseltes Backup an einen oder mehrere externe Orte (restic). Anleitung: deploy/BACKUP.md
#
# Auf dem Server als root:
#   backup.sh init                       # Schlüssel erzeugen (falls keiner da ist), Ziele anlegen
#   backup.sh run                        # sichern, alte Stände nach Aufbewahrung entfernen, Heartbeat senden
#   backup.sh status                     # Alter des letzten Backups je Ziel; Exit 1, wenn älter als 26 Stunden
#   backup.sh restore-test [ziel]        # neuesten Stand in eine Wegwerf-Datenbank zurückspielen und prüfen
#   backup.sh restic <ziel> <argumente>  # restic direkt gegen ein Ziel, z. B. «snapshots»
#   backup.sh fetch <ziel>               # FTPS-Ziel nach Serververlust in den leeren lokalen Ordner zurückholen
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
METRICS_DIR="${EMATCHEF_METRICS_DIR:-/var/lib/ematchef-monitoring/textfile}"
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
  for t in $TARGETS; do
    repo_of "$t" >/dev/null
    [[ -z "$(mirror_of "$t")" ]] || command -v lftp >/dev/null || fail "lftp ist nicht installiert (apt install lftp)."
  done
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

# Ziele mit FTPS: restic schreibt in einen lokalen Ordner, lftp überträgt ihn danach und vergleicht jede Datei.
# Direkt über FTP schreibt restic nicht zuverlässig, weil abgeschnittene Dateien dort unbemerkt bleiben.
mirror_of() {
  local var="EMATCHEF_BACKUP_MIRROR_$1"
  printf '%s' "${!var:-}"
}

# lftp_for <ziel> <befehle>: Adresse ftp://benutzer@server/ordner, Verbindung nur mit TLS und geprüftem Zertifikat.
lftp_for() {
  local url user host pw_var="EMATCHEF_BACKUP_FTP_PASSWORD_$1"
  url="$(mirror_of "$1")"
  [[ "$url" =~ ^ftp://([A-Za-z0-9._@+-]+)@([^@/]+)/([A-Za-z0-9._/-]+)$ ]] || { log "Fehler: EMATCHEF_BACKUP_MIRROR_$1 muss ftp://benutzer@server/ordner sein." >&2; return 1; }
  user="${BASH_REMATCH[1]}"
  host="${BASH_REMATCH[2]}"
  [[ -n "${!pw_var:-}" ]] || { log "Fehler: ${pw_var} fehlt in ${CONFIG}." >&2; return 1; }
  LFTP_PASSWORD="${!pw_var}" lftp --norc -c "set cmd:fail-exit yes; set ftp:ssl-force yes; set ftp:ssl-protect-data yes;
    set ssl:verify-certificate yes; set net:timeout 30; set net:max-retries 5; set net:reconnect-interval-base 5;
    open --user '${user}' --env-password 'ftp://${host}'; $2"
}

mirror_upload() {
  local target="$1" repo dir listing tmp diff
  repo="$(repo_of "$target")" || return 1
  dir="$(mirror_of "$target")"
  dir="${dir#ftp://*/}"
  # Gehört der entfernte Ordner zu einem anderen Backup (z. B. nach neuem «init»), nichts überschreiben oder löschen.
  listing="$(lftp_for "$target" "mkdir -p -f ${dir}; cd ${dir}; cls -1")" || return 1
  if [[ -n "$listing" ]]; then
    tmp="$(mktemp -d)" || return 1
    if ! grep -qx config <<<"$listing" || ! lftp_for "$target" "get ${dir}/config -o ${tmp}/config" \
      || ! cmp -s "${tmp}/config" "${repo}/config"; then
      rm -rf "$tmp"
      log "Fehler: Entfernter Ordner ${dir} ist nicht leer und gehört nicht zu ${repo}. Nichts übertragen." >&2
      return 1
    fi
    rm -rf "$tmp"
  fi
  log "Ziel «${target}»: übertragen …"
  # config zuerst: Bricht die erste Übertragung ab, erkennt der nächste Lauf den Ordner als eigenen.
  local options="--reverse --delete --ignore-time --no-perms --exclude ^locks/"
  [[ -n "$listing" ]] || lftp_for "$target" "put ${repo}/config -o ${dir}/config" || return 1
  lftp_for "$target" "mirror ${options} --parallel=2 ${repo} ${dir}" || return 1
  # Zweiter Vergleich ohne Übertragung: Es darf keine Datei fehlen oder eine andere Grösse haben.
  diff="$(lftp_for "$target" "mirror ${options} --dry-run ${repo} ${dir}")" || return 1
  diff="$(grep -v '^mkdir ' <<<"$diff" || true)" # der Zielordner steht immer in der Liste
  if [[ -n "$diff" ]]; then
    log "Fehler: $(wc -l <<<"$diff") Datei(en) nicht vollständig übertragen." >&2
    return 1
  fi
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

# --- Messwerte für den Node Exporter (Textfile-Collector) ---
# Je Ziel und Ort (local = lokaler Ordner eines FTPS-Ziels, external = geprüfter externer Stand) eine Zustandsdatei
# mit «schlüssel=zahl». write_metrics macht daraus die .prom-Datei. Fehler hier lassen das Backup nie scheitern.
record_metric() { # <ziel> <ort> <schlüssel=zahl> …
  local file="${STATE_DIR}/$1.$2.metrics" old="" pair
  shift 2
  [[ ! -f "$file" ]] || old="$(< "$file")"
  for pair in "$@"; do
    old="$(grep -v "^${pair%%=*}=" <<<"$old" || true)"
    old+=$'\n'"$pair"
  done
  grep . <<<"$old" > "$file"
}

record_size() { # <ziel> <ort>
  local bytes count
  bytes="$(restic_for "$1" stats --mode raw-data --json 2>/dev/null | grep -o '"total_size":[0-9]*' | cut -d: -f2)"
  count="$(restic_for "$1" snapshots --host "$PROJECT" --tag ematchef --json 2>/dev/null | grep -o '"short_id"' | wc -l)"
  [[ "$bytes" =~ ^[0-9]+$ ]] && record_metric "$1" "$2" "size_bytes=${bytes}" "count=${count}"
}

write_metrics() {
  [[ -d "$METRICS_DIR" ]] || return 0
  local t key loc value tmp
  for t in $TARGETS; do
    tmp="${METRICS_DIR}/ematchef_backup_${t}.tmp"
    {
      for key in last_run_timestamp_seconds last_run_success last_success_timestamp_seconds duration_seconds \
        size_bytes count restore_test_timestamp_seconds; do
        echo "# TYPE ematchef_backup_${key} gauge"
        for loc in local external; do
          [[ -f "${STATE_DIR}/${t}.${loc}.metrics" ]] || continue
          value="$(grep "^${key}=" "${STATE_DIR}/${t}.${loc}.metrics" | cut -d= -f2)"
          [[ -z "$value" ]] || echo "ematchef_backup_${key}{target=\"${t}\",location=\"${loc}\"} ${value}"
        done
      done
    } > "$tmp" || true
    if ! { chmod 0644 "$tmp" && mv "$tmp" "${METRICS_DIR}/ematchef_backup_${t}.prom"; }; then
      rm -f "$tmp"
      log "Hinweis: Messwerte für «${t}» nicht geschrieben." >&2
    fi
  done
}

# Vor dem Sichern alles als «nicht erfolgreich» eintragen; nur geprüfte Schritte setzen den Erfolg.
metrics_begin() {
  local t loc now
  now="$(date -u +%s)"
  for t in $TARGETS; do
    for loc in local external; do
      [[ "$loc" == external || -n "$(mirror_of "$t")" ]] || continue
      record_metric "$t" "$loc" "last_run_timestamp_seconds=${now}" last_run_success=0 duration_seconds=0
    done
  done
}

metrics_result() { # <ziel> <ort> <beginn> <0|1 Erfolg>
  local now
  now="$(date -u +%s)"
  record_metric "$1" "$2" "last_run_timestamp_seconds=${now}" "last_run_success=$4" "duration_seconds=$((now - $3))"
  (( $4 == 0 )) || record_metric "$1" "$2" "last_success_timestamp_seconds=${now}"
}

# Orte ohne Erfolg in diesem Lauf: Dauer bis zum Fehler eintragen.
metrics_failed() { # <ziel> <beginn>
  local loc
  for loc in local external; do
    grep -qx last_run_success=0 "${STATE_DIR}/$1.${loc}.metrics" 2>/dev/null || continue
    metrics_result "$1" "$loc" "$2" 0
  done
}

backup_target() {
  local target="$1" mirror start
  shift
  mirror="$(mirror_of "$target")"
  start="$(date -u +%s)"
  log "Ziel «${target}»: sichern …"
  restic_for "$target" unlock >/dev/null || return 1 # entfernt nur verwaiste Sperren
  restic_for "$target" backup --quiet --host "$PROJECT" --tag ematchef "$@" || return 1
  [[ -n "$mirror" ]] || date -u +%s > "${STATE_DIR}/${target}.ok"

  local forget=(forget --quiet --host "$PROJECT" --tag ematchef --group-by host
    --keep-daily "$KEEP_DAILY" --keep-weekly "$KEEP_WEEKLY" --keep-monthly "$KEEP_MONTHLY")
  # Sonntags zusätzlich Speicher freigeben und das Ziel auf Fehler prüfen.
  [[ "$(date -u +%u)" == 7 ]] && forget+=(--prune)
  restic_for "$target" "${forget[@]}" || return 1
  if [[ "$(date -u +%u)" == 7 ]]; then
    restic_for "$target" check --quiet || return 1
  fi
  if [[ -n "$mirror" ]]; then
    { metrics_result "$target" local "$start" 1 && record_size "$target" local; } || true
    mirror_upload "$target" || return 1
    date -u +%s > "${STATE_DIR}/${target}.ok"
  fi
  { metrics_result "$target" external "$start" 1 && record_size "$target" external; } || true
  log "Ziel «${target}»: OK"
}

do_run() {
  local errors=0 paths=() p t started
  # Bricht das Skript unerwartet ab, geht trotzdem eine Meldung hinaus.
  trap 'rc=$?; if (( rc != 0 )); then heartbeat /fail; fi' EXIT
  require_config
  mkdir -p "$STATE_DIR"
  exec 9>"${STATE_DIR}/lock"
  flock -n 9 || fail "Ein anderer Backup-Lauf ist noch aktiv."
  # Erst mit der Sperre aufräumen, sonst löscht ein zweiter Lauf den Dump des ersten.
  trap 'rc=$?; rm -rf "$STAGE"; write_metrics || true; if (( rc != 0 )); then heartbeat /fail; fi' EXIT
  metrics_begin || true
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
    started="$(date -u +%s)"
    if ! backup_target "$t" "${paths[@]}"; then
      metrics_failed "$t" "$started" || true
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
  local target="${1:-${TARGETS%% *}}" mirror dump expected actual migrations waited=0
  mkdir -p "$STATE_DIR"
  trap cleanup_restore_test EXIT
  RESTORE_DIR="$(mktemp -d "${STATE_DIR}/restore-test.XXXXXX")"

  log "Probe: neuesten Stand von «${target}» holen …"
  mirror="$(mirror_of "$target")"
  if [[ -n "$mirror" ]]; then
    # Die übertragene Kopie prüfen, nicht den lokalen Ordner.
    lftp_for "$target" "mirror --parallel=2 ${mirror#ftp://*/} ${RESTORE_DIR}/repo"
    declare "EMATCHEF_BACKUP_REPO_${target}=${RESTORE_DIR}/repo"
  fi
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
  { record_metric "$target" external "restore_test_timestamp_seconds=$(date -u +%s)" && write_metrics; } || true
}

do_fetch() {
  require_config
  local target="${1:-}" repo dir
  [[ -n "$target" ]] || fail "Aufruf: backup.sh fetch <ziel>"
  repo="$(repo_of "$target")"
  dir="$(mirror_of "$target")"
  [[ -n "$dir" ]] || fail "«${target}» ist kein FTPS-Ziel, restic greift direkt darauf zu."
  [[ ! -e "$repo" ]] || fail "${repo} ist schon vorhanden, nichts überschrieben."
  mkdir -p "$(dirname "$repo")"
  lftp_for "$target" "mirror --parallel=2 ${dir#ftp://*/} ${repo}"
  restic_for "$target" snapshots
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
  fetch) do_fetch "${1:-}" ;;
  cron) do_cron ;;
  *) sed -n '2,14p' "$0"; exit 2 ;;
esac
