#!/usr/bin/env bash
# Ein Befehl auf dem API-Server: Code aktualisieren, Backend-Image bauen, db/backend/backend-web starten und prüfen.
# Override-Prüfung, Image-Bau und DB-Backup laufen vor dem Stopp: Schlägt etwas davon fehl, läuft der alte Stand weiter.
#
# Nutzung (z. B. /opt/ematchef/prod):
#   chmod +x deploy/prod-update.sh
#   EMATCHEF_PROD_ROOT=/opt/ematchef/prod ./deploy/prod-update.sh reset
#
# Modi:
#   reset  — git fetch + reset --hard origin/<branch> (Server = exakt wie Remote, typisch für Droplet)
#   pull   — git pull (wenn du lokal committest und mergen willst)
#   up     — nur Docker (kein Git), z. B. nach manuellem git
#
# Umgebungsvariablen (optional):
#   EMATCHEF_PROD_ROOT   Standard: /opt/ematchef/prod
#   EMATCHEF_GIT_BRANCH  Standard: prod
#   COMPOSE_PROJECT_NAME Standard: ematchef-prod
#   EMATCHEF_BACKEND_READY_TIMEOUT Standard: 300 (Sekunden für Composer/Migrationen im Entrypoint)
#   EMATCHEF_HEALTH_TIMEOUT        Standard: 60 (Sekunden, bis /api/health über backend-web antworten muss)
#   EMATCHEF_GIT_SSH_IDENTITY — privater Deploy-Key für git@github.com (Pfad, ~ erlaubt). Z. B. für GitHub
#     Actions (non-interactive SSH): sonst „Permission denied (publickey)“ bei git fetch.
#   EMATCHEF_BACKUP_DIR  Standard: ~/ematchef-backups (DB-Dump vor jedem Deploy, siehe SERVER-UPDATE.md)
#   EMATCHEF_BACKUP_KEEP Standard: 10 (automatische Dumps pro COMPOSE_PROJECT_NAME, ältere werden gelöscht)

set -euo pipefail

ROOT="${EMATCHEF_PROD_ROOT:-/opt/ematchef/prod}"
BRANCH="${EMATCHEF_GIT_BRANCH:-prod}"
PROJECT="${COMPOSE_PROJECT_NAME:-ematchef-prod}"
MODE="${1:-reset}"

cd "$ROOT"

if [[ -n "${EMATCHEF_GIT_SSH_IDENTITY:-}" ]]; then
  _git_ssh_id="${EMATCHEF_GIT_SSH_IDENTITY/#\~/$HOME}"
  if [[ ! -f "$_git_ssh_id" ]]; then
    echo "Fehler: EMATCHEF_GIT_SSH_IDENTITY gesetzt, aber Datei fehlt: ${_git_ssh_id}" >&2
    exit 1
  fi
  export GIT_SSH_COMMAND="ssh -i ${_git_ssh_id} -o IdentitiesOnly=yes -o StrictHostKeyChecking=accept-new"
fi

fix_git_dir_permissions() {
  if [[ -x "${ROOT}/deploy/fix-git-permissions.sh" ]]; then
    EMATCHEF_PROD_ROOT="$ROOT" "${ROOT}/deploy/fix-git-permissions.sh"
    return
  fi
  local git_dir="${ROOT}/.git"
  [[ -d "${git_dir}/objects" ]] || return 0
  [[ -w "${git_dir}/objects" && -w "${git_dir}/logs" ]] && return 0
  local uid gid
  uid="$(id -u)"
  gid="$(id -g)"
  echo "==> .git Rechte reparieren (${uid}:${gid}) …"
  chown -R "${uid}:${gid}" "${git_dir}" 2>/dev/null && chmod -R u+rwX "${git_dir}" 2>/dev/null && return 0
  docker run --rm -u 0 -v "${git_dir}:/git" alpine:3.20 \
    sh -c "chown -R ${uid}:${gid} /git && chmod -R u+rwX /git"
}

git_fetch_deploy_branch() {
  # Expliziter Refspec — aktualisiert nur origin/<branch>, nie andere Remote-Refs.
  local refspec="+refs/heads/${BRANCH}:refs/remotes/origin/${BRANCH}"
  fix_git_dir_permissions
  if git fetch --no-tags origin "${refspec}"; then
    return 0
  fi
  echo "git fetch erneut nach Rechte-Fix …"
  fix_git_dir_permissions
  if git fetch --no-tags origin "${refspec}"; then
    return 0
  fi
  echo "git fetch --no-tags origin ${refspec} fehlgeschlagen." >&2
  echo "Manuell: sudo chown -R $(whoami):$(whoami) \"${ROOT}/.git\"" >&2
  return 1
}

case "$MODE" in
  reset)
    git_fetch_deploy_branch
    git reset --hard "origin/${BRANCH}"
    # Skript neu starten: git reset überschreibt diese Datei, laufendes Bash behält sonst alte Version (offene Inode).
    if [[ -z "${EMATCHEF_DEPLOY_REEXEC:-}" ]]; then
      export EMATCHEF_DEPLOY_REEXEC=1
      exec "$0" "$@"
    fi
    ;;
  pull)
    git pull origin "$BRANCH"
    if [[ -z "${EMATCHEF_DEPLOY_REEXEC:-}" ]]; then
      export EMATCHEF_DEPLOY_REEXEC=1
      exec "$0" "$@"
    fi
    ;;
  up) ;;
  *)
    echo "Usage: $0 [reset|pull|up]" >&2
    exit 1
    ;;
esac

if [[ -f .env ]] && [[ ! -r .env ]]; then
  echo "Fehler: .env ist für Benutzer $(whoami) nicht lesbar (häufig: als root mit chmod 600 angelegt)." >&2
  echo "Fix auf dem Server: sudo chown $(whoami):$(whoami) \"$ROOT/.env\" && chmod 600 \"$ROOT/.env\"" >&2
  exit 1
fi

# HOST_UID/GID: Compose-.env auf dem Server hat Vorrang (oft 1000:1000), sonst Deploy-User
if [[ -f .env ]]; then
  # shellcheck disable=SC1091
  set -a && source .env && set +a
fi
export HOST_UID="${HOST_UID:-$(id -u)}"
export HOST_GID="${HOST_GID:-$(id -g)}"

# backend/var muss dem Container-USER gehören (kein sudo — CI/SSH ist non-interactive)
fix_backend_var_permissions() {
  [[ -d backend/var ]] || return 0
  if chown -R "${HOST_UID}:${HOST_GID}" backend/var 2>/dev/null; then
    chmod -R u+rwX backend/var 2>/dev/null || true
    return 0
  fi
  echo "==> backend/var: Rechte per Docker (root) auf ${HOST_UID}:${HOST_GID} …"
  docker run --rm -u 0 \
    -v "${ROOT}/backend/var:/var" \
    alpine:3.20 \
    sh -c "chown -R ${HOST_UID}:${HOST_GID} /var && chmod -R u+rwX /var"
}

# vendor/ liegt in benanntem Compose-Volume — nach root-Runs oder neuen composer.lock-Paketen
# schlägt composer install sonst fehl („vendor/mikehaertl does not exist and could not be created“).
fix_backend_vendor_volume_permissions() {
  local vendor_volume="${PROJECT}_backend_vendor"
  if ! docker volume inspect "$vendor_volume" >/dev/null 2>&1; then
    return 0
  fi
  echo "==> backend/vendor-Volume (${vendor_volume}): Rechte auf ${HOST_UID}:${HOST_GID} …"
  docker run --rm -u 0 \
    -v "${vendor_volume}:/vendor" \
    alpine:3.20 \
    sh -c "chown -R ${HOST_UID}:${HOST_GID} /vendor && chmod -R u+rwX /vendor"
}

# Develop/Prod-Override setzen oft security_opt: no-new-privileges — exec -u 0 scheitert dann.
# Cache daher bevorzugt auf dem Host (bind mount), nicht per root im laufenden Container.
clear_symfony_prod_cache_dir() {
  local cache_dir="${ROOT}/backend/var/cache/prod"
  echo "==> Symfony prod cache leeren …"
  fix_backend_var_permissions
  if [[ -e "$cache_dir" ]]; then
    if ! rm -rf "$cache_dir" 2>/dev/null; then
      echo "==> var/cache/prod: rm per Docker (root) auf dem Host-Volume …"
      docker run --rm -u 0 \
        -v "${ROOT}/backend/var:/var" \
        alpine:3.20 \
        sh -c "rm -rf /var/cache/prod"
      fix_backend_var_permissions
    fi
  fi
}

wait_for_backend_ready() {
  local waited=0
  local max_wait="${EMATCHEF_BACKEND_READY_TIMEOUT:-300}"
  echo "==> Warten auf Backend (Composer/Migrationen im Entrypoint) …"
  while (( waited < max_wait )); do
    if docker compose -p "$PROJECT" ps --status running --services backend 2>/dev/null | grep -qx backend; then
      if docker compose -p "$PROJECT" exec -T backend test -f /tmp/backend-entrypoint-ready 2>/dev/null \
        && docker compose -p "$PROJECT" exec -T backend php bin/console about --env=prod >/dev/null 2>&1; then
        echo "==> Backend bereit (${waited}s)."
        return 0
      fi
    fi
    sleep 2
    waited=$((waited + 2))
  done
  echo "Fehler: Backend nach ${max_wait}s nicht bereit (Entrypoint/Composer?)." >&2
  docker compose -p "$PROJECT" logs backend --tail 80 >&2 || true
  return 1
}

reset_symfony_prod_cache() {
  clear_symfony_prod_cache_dir
  docker compose -p "$PROJECT" exec -T backend php bin/console cache:warmup --env=prod
}

# DB-Sicherung vor Backend-Neustart (Migrationen laufen im Entrypoint). Fehler → Abbruch.
backup_database() {
  local dir="${EMATCHEF_BACKUP_DIR:-$HOME/ematchef-backups}"
  local keep="${EMATCHEF_BACKUP_KEEP:-10}"
  if ! [[ "$keep" =~ ^[1-9][0-9]*$ ]]; then
    echo "Fehler: EMATCHEF_BACKUP_KEEP muss eine Zahl >= 1 sein (ist: ${keep})." >&2
    return 1
  fi

  if ! grep -qx db <<<"$(docker compose -p "$PROJECT" ps --status running --services db 2>/dev/null)"; then
    if ! docker volume inspect "${PROJECT}_postgres_data" >/dev/null 2>&1; then
      echo "==> DB-Backup übersprungen: kein DB-Volume ${PROJECT}_postgres_data (Erstinstallation)."
      return 0
    fi
    # Volume vorhanden, DB gestoppt: Daten existieren, also starten und sichern.
    echo "==> DB-Backup: db läuft nicht, starte sie …"
    docker compose -p "$PROJECT" up -d db
    local waited=0
    until docker compose -p "$PROJECT" exec -T db sh -c 'pg_isready -q -U "$POSTGRES_USER" -d "$POSTGRES_DB"' 2>/dev/null; do
      if (( waited >= 120 )); then
        echo "Fehler: DB nach 120s nicht bereit — Deployment abgebrochen (kein Backup)." >&2
        return 1
      fi
      sleep 2
      waited=$((waited + 2))
    done
  fi

  mkdir -p "$dir"
  chmod 700 "$dir"
  local file
  file="${dir}/${PROJECT}-$(date -u +%Y%m%dT%H%M%SZ)-$(git rev-parse --short HEAD 2>/dev/null || echo nogit).dump"
  echo "==> DB-Backup nach ${file} …"
  # Dump enthält Personendaten: nur für den Deploy-User lesbar.
  if ! (umask 077 && docker compose -p "$PROJECT" exec -T db \
        sh -c 'pg_dump -Fc -U "$POSTGRES_USER" -d "$POSTGRES_DB"' > "${file}.partial"); then
    rm -f "${file}.partial"
    echo "Fehler: pg_dump fehlgeschlagen — Deployment abgebrochen, Migrationen nicht gestartet." >&2
    return 1
  fi
  if [[ ! -s "${file}.partial" ]]; then
    rm -f "${file}.partial"
    echo "Fehler: DB-Backup ist leer — Deployment abgebrochen, Migrationen nicht gestartet." >&2
    return 1
  fi
  if ! docker compose -p "$PROJECT" exec -T db pg_restore --list < "${file}.partial" >/dev/null; then
    echo "Fehler: DB-Backup nicht lesbar (pg_restore --list), behalten als ${file}.partial — Deployment abgebrochen." >&2
    return 1
  fi
  mv "${file}.partial" "$file"
  echo "==> DB-Backup OK: ${file} ($(du -h "$file" | cut -f1))"

  # Aufbewahrung: nur automatische Dumps dieses Projekts (Namensmuster), älteste zuerst (Zeitstempel im Namen).
  local dumps=()
  local f
  shopt -s nullglob
  for f in "${dir}/${PROJECT}-"[0-9][0-9][0-9][0-9][0-9][0-9][0-9][0-9]T[0-9][0-9][0-9][0-9][0-9][0-9]Z-*.dump; do
    dumps+=("$f")
  done
  shopt -u nullglob
  local excess=$(( ${#dumps[@]} - keep ))
  if (( excess > 0 )); then
    for f in "${dumps[@]:0:excess}"; do
      echo "==> DB-Backup: altes Backup entfernt: ${f}"
      rm -f -- "$f"
    done
  fi
}

# PHP-FPM bearbeitet Anfragen nie als root, sondern als www-data. Der darf .env.local, JWT-Schlüssel und var/ nicht lesen.
check_host_uid() {
  [[ "$HOST_UID" != "0" ]] && return 0
  cat >&2 <<EOF
Fehler: Das Backend würde als root laufen (HOST_UID=0). Nichts gestoppt, der bisherige Stand läuft weiter.
In ${ROOT}/.env setzen: HOST_UID=1000 und HOST_GID=1000, dann: chown -R 1000:1000 ${ROOT}/backend
Danach erneut starten: $0 up  (mit denselben EMATCHEF_*-/COMPOSE_PROJECT_NAME-Variablen)
EOF
  return 1
}

# Der Host-Port gehört an backend-web, nur an 127.0.0.1. Ein Override aus der Zeit vor PHP-FPM veröffentlicht ihn am
# Dienst backend (Portkonflikt) oder lässt "8081:8081" an allen Adressen offen.
check_compose_override() {
  local problems
  if ! problems="$(docker compose -p "$PROJECT" config --format json | python3 -c '
import json, sys
services = json.load(sys.stdin)["services"]
if services["backend"].get("ports"):
    print("- Dienst backend veröffentlicht noch einen Host-Port (ports entfernen).")
ports = services["backend-web"].get("ports") or []
if not ports or any(p.get("host_ip") != "127.0.0.1" for p in ports):
    print("- Dienst backend-web muss genau an 127.0.0.1 veröffentlicht sein.")
')"; then
    echo "Fehler: Compose-Konfiguration nicht prüfbar (docker compose config / python3). Nichts gestoppt." >&2
    return 1
  fi
  [[ -z "$problems" ]] && return 0
  cat >&2 <<EOF
Fehler: ${ROOT}/docker-compose.override.yml passt nicht zu PHP-FPM. Nichts gestoppt, der bisherige Stand läuft weiter.
${problems}
So anpassen (Vorlage: deploy/docker-compose.override.{develop,staging,prod}.example.yml):
  1. Beim Dienst backend den Block «ports: !override» samt Portzeile löschen.
  2. Unter services: ergänzen (Port wie bisher: develop/prod 8081, staging 8082):
       backend-web:
         ports: !override
           - "127.0.0.1:8081:8081"
         restart: unless-stopped
         security_opt:
           - no-new-privileges:true
  3. Deployment erneut starten: $0 up  (mit denselben EMATCHEF_*-/COMPOSE_PROJECT_NAME-Variablen)
Details: deploy/SERVER-UPDATE.md, Abschnitt «Umstellung auf PHP-FPM».
EOF
  return 1
}

# Prüft den ganzen Weg nginx → FPM → Symfony → DB.
wait_for_api_health() {
  local waited=0
  local max_wait="${EMATCHEF_HEALTH_TIMEOUT:-60}"
  echo "==> Prüfen: /api/health über backend-web …"
  while (( waited < max_wait )); do
    if docker compose -p "$PROJECT" exec -T backend-web wget -q -T 5 -O - http://127.0.0.1:8081/api/health 2>/dev/null | grep -q '"status":"ok"'; then
      echo "==> API gesund (${waited}s)."
      return 0
    fi
    sleep 2
    waited=$((waited + 2))
  done
  echo "Fehler: /api/health nach ${max_wait}s nicht gesund. Rückweg: deploy/SERVER-UPDATE.md, «Umstellung auf PHP-FPM»." >&2
  docker compose -p "$PROJECT" ps -a >&2 || true
  docker compose -p "$PROJECT" logs backend backend-web --tail 80 >&2 || true
  return 1
}

check_host_uid
check_compose_override

echo "==> Backend-Image bauen (der bisherige Stand läuft weiter) …"
if ! docker compose -p "$PROJECT" build backend || ! docker compose -p "$PROJECT" pull --policy missing backend-web; then
  echo "Fehler: Image nicht verfügbar — Deployment abgebrochen, nichts gestoppt." >&2
  exit 1
fi

backup_database

fix_backend_var_permissions
fix_backend_vendor_volume_permissions

docker compose -p "$PROJECT" stop backend backend-web 2>/dev/null || true
docker compose -p "$PROJECT" rm -f backend backend-web 2>/dev/null || true

docker compose -p "$PROJECT" up -d db backend backend-web

fix_backend_var_permissions

# Nach git reset: Entrypoint (Composer + Migrationen) abwarten, dann Prod-Cache
wait_for_backend_ready
reset_symfony_prod_cache
wait_for_api_health

# Ersetzte Backend-Images dieses Projekts entfernen (nur ungetaggte mit genau diesen Compose-Labels).
docker image prune -f \
  --filter "label=com.docker.compose.project=${PROJECT}" \
  --filter "label=com.docker.compose.service=backend" || true

# Build-Cache entfernen, den seit 48 Stunden kein Build gebraucht hat (gilt für den ganzen Server, nicht nur dieses Projekt).
docker builder prune -af --filter "until=48h" || true

echo ""
echo "OK: ${PROJECT} db + backend + backend-web gestartet."
echo "Logs:"
echo "  docker compose -p ${PROJECT} logs backend backend-web --tail 60"
