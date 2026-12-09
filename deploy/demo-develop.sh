#!/usr/bin/env bash
# Demo-Seeds auf Develop (dev.ematchef.ch) einspielen, prüfen und den Takt für die Demo-Zeitleiste einrichten.
#
# Auf dem Server ematchef-api-dev als root im Deploy-Verzeichnis ausführen:
#   cd /opt/ematchef/develop
#   bash deploy/demo-develop.sh status        # nur lesend: Departments, Uhr, Ledger je Szenario
#   bash deploy/demo-develop.sh seed          # app:demo:sync --all, danach app:demo:verify --all (additiv, idempotent)
#   bash deploy/demo-develop.sh verify        # nur lesend
#   bash deploy/demo-develop.sh cron          # /etc/cron.d/ematchef-demo-advance anlegen bzw. aktualisieren
#   bash deploy/demo-develop.sh reset <szenario>   # ein Szenario auf den Seed zurücksetzen
#   bash deploy/demo-develop.sh all           # seed + cron + status
#
# Szenarien: materialverwaltung | grossanlass-event | grossanlass-camp | grossanlass-setup
#
# Umgebung:
#   COMPOSE_PROJECT_NAME   Standard: ematchef-develop (wie in cd-develop.yml)
#   EMATCHEF_DEPLOY_ROOT   Standard: aktuelles Verzeichnis
#
# Nie auf Staging oder Production: DemoEnvironmentGuard lehnt dort ohnehin ab; das Skript bricht zusätzlich vorher ab.
set -euo pipefail

PROJECT="${COMPOSE_PROJECT_NAME:-ematchef-develop}"
ROOT="${EMATCHEF_DEPLOY_ROOT:-$(pwd)}"
CRON_FILE=/etc/cron.d/ematchef-demo-advance
LOG_FILE=/var/log/ematchef-demo-advance.log
SCENARIOS=(materialverwaltung grossanlass-event grossanlass-camp grossanlass-setup)

console() {
  docker compose -p "$PROJECT" exec -T backend php bin/console "$@" --env=prod
}

check_environment() {
  case "$PROJECT" in
    *prod*|*staging*) echo "Abbruch: Compose-Projekt «$PROJECT» ist nicht Develop." >&2; exit 2 ;;
  esac
  if ! docker compose -p "$PROJECT" ps --status running --services backend 2>/dev/null | grep -qx backend; then
    echo "Abbruch: Backend-Container von «$PROJECT» läuft nicht (cd ${ROOT}; docker compose -p ${PROJECT} ps)." >&2
    exit 1
  fi
  local name
  name="$(docker compose -p "$PROJECT" exec -T backend printenv EMATCHEF_ENV_NAME 2>/dev/null | tr -d '[:space:]' || true)"
  if [[ "$name" != "develop" ]]; then
    echo "Abbruch: EMATCHEF_ENV_NAME im Backend ist «${name:-leer}», erwartet «develop» (docker-compose.override.yml)." >&2
    exit 1
  fi
}

do_status() { console app:demo:status; }

do_seed() {
  echo "==> app:demo:sync --all"
  console app:demo:sync --all
  do_verify
}

do_verify() {
  echo "==> app:demo:verify --all"
  console app:demo:verify --all
}

do_cron() {
  echo "==> ${CRON_FILE}"
  cat > "${CRON_FILE}.tmp" <<CRON
# Von deploy/demo-develop.sh verwaltet. Spielt erreichte Schritte der Demo-Zeitleisten ab (nur Develop).
SHELL=/bin/bash
PATH=/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin
* * * * * root cd ${ROOT} && flock -n /run/ematchef-demo-advance.lock docker compose -p ${PROJECT} exec -T backend php bin/console app:demo:advance --all --env=prod >> ${LOG_FILE} 2>&1
CRON
  chmod 0644 "${CRON_FILE}.tmp"
  mv "${CRON_FILE}.tmp" "${CRON_FILE}"
  touch "${LOG_FILE}"
  cat "${CRON_FILE}"
  echo "==> Probelauf app:demo:advance --all"
  console app:demo:advance --all
  echo "Log: tail -f ${LOG_FILE}"
}

do_reset() {
  local scenario="${1:-}"
  if [[ ! " ${SCENARIOS[*]} " =~ " ${scenario} " ]]; then
    echo "Szenario angeben: ${SCENARIOS[*]}" >&2
    exit 2
  fi
  echo "==> app:demo:reset --scenario=${scenario}"
  console app:demo:reset --scenario="${scenario}" --confirm="${scenario}"
}

cmd="${1:-}"
shift || true
cd "$ROOT"
check_environment
case "$cmd" in
  status) do_status ;;
  seed) do_seed ;;
  verify) do_verify ;;
  cron) do_cron ;;
  reset) do_reset "${1:-}" ;;
  all) do_seed; do_cron; do_status ;;
  *) sed -n '2,19p' "$0"; exit 2 ;;
esac
