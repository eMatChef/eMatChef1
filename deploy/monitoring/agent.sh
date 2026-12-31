#!/usr/bin/env bash
# Messpunkte auf einem überwachten Server einrichten. Anleitung: deploy/monitoring/README.md
#
# Als root, <name> gehört zu /etc/ematchef/agent-<name>.env (prod, develop, staging, weblate):
#   agent.sh db-user <name> <datenbank-container>   # Datenbankbenutzer mit reinem Leserecht (pg_monitor) anlegen
#   agent.sh up <name>                              # Einstellungen prüfen, starten oder aktualisieren
#   agent.sh status <name>                          # antworten alle Messpunkte?
#   agent.sh down <name>                            # Messpunkte dieses Agents entfernen
set -euo pipefail

DIR="$(dirname "$(readlink -f "$0")")"
CONFIG_DIR="${EMATCHEF_CONFIG_DIR:-/etc/ematchef}"
TEXTFILE_DIR=/var/lib/ematchef-monitoring/textfile

fail() { echo "Fehler: $*" >&2; exit 1; }

load() {
  [[ "${1:-}" =~ ^[a-z][a-z0-9-]*$ ]] || fail "Name des Agents fehlt (z. B. prod)."
  NAME="$1"
  ENV_FILE="${CONFIG_DIR}/agent-${NAME}.env"
  PASSWORD_FILE="${CONFIG_DIR}/agent-${NAME}.dbpass"
  [[ -f "$ENV_FILE" ]] || fail "${ENV_FILE} fehlt (Vorlage: agent/agent.env.example)."
  set -a
  # shellcheck disable=SC1090
  source "$ENV_FILE"
  set +a
  export AGENT_DB_PASSWORD_FILE="$PASSWORD_FILE"
  bash "${DIR}/check-private-ip.sh" "${AGENT_PRIVATE_IP:-}"
}

compose() {
  COMPOSE_PROFILES="${AGENT_PROFILES:-}" docker compose -p "ematchef-agent-${NAME}" \
    -f "${DIR}/agent/docker-compose.yml" "$@"
}

has_profile() { [[ ",${AGENT_PROFILES:-}," == *",$1,"* ]]; }

do_db_user() {
  local container="${1:-}" password
  [[ -n "$container" ]] || fail "Container der Datenbank angeben (docker ps), z. B. ematchef-prod-db-1."
  password="$(openssl rand -hex 24)"
  # pg_monitor liest Statistiken, keine Tabelleninhalte. Über stdin, damit das Passwort in keiner Prozessliste steht.
  docker exec -i "$container" sh -c 'psql -q -v ON_ERROR_STOP=1 -U "$POSTGRES_USER" -d "$POSTGRES_DB"' <<SQL
DO \$\$ BEGIN
  IF NOT EXISTS (SELECT FROM pg_roles WHERE rolname = 'ematchef_monitor') THEN CREATE ROLE ematchef_monitor; END IF;
END \$\$;
ALTER ROLE ematchef_monitor WITH LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE CONNECTION LIMIT 5 PASSWORD '${password}';
ALTER ROLE ematchef_monitor SET statement_timeout = '10s';
ALTER ROLE ematchef_monitor SET default_transaction_read_only = on;
GRANT pg_monitor TO ematchef_monitor;
SQL
  (umask 077 && printf '%s' "$password" > "$PASSWORD_FILE")
  chown 65534:65534 "$PASSWORD_FILE" # Benutzer des Exporters im Container
  echo "Datenbankbenutzer ematchef_monitor bereit, Passwort in ${PASSWORD_FILE}."
}

do_up() {
  docker network inspect "$AGENT_APP_NETWORK" >/dev/null 2>&1 \
    || fail "Docker-Netz ${AGENT_APP_NETWORK} fehlt (docker network ls)."
  if has_profile db && [[ ! -s "$PASSWORD_FILE" ]]; then
    fail "Datenbankbenutzer fehlt, zuerst: agent.sh db-user ${NAME} <datenbank-container>"
  fi
  # Backup und geplante Jobs legen hier ihre Messwerte ab, sobald es den Ordner gibt.
  if has_profile host; then install -d -m 755 "$(dirname "$TEXTFILE_DIR")" "$TEXTFILE_DIR"; fi
  compose up -d --remove-orphans
  # nginx.conf ist ein Datei-Mount: Nach einem Update zeigt er sonst auf den alten Stand.
  compose up -d --no-deps --force-recreate proxy
}

do_status() {
  local base="http://${AGENT_PRIVATE_IP}:${AGENT_PORT:-9180}/metrics" rc=0 urls=() url
  if has_profile host; then urls+=("http://${AGENT_PRIVATE_IP}:9100/metrics" "${base}/containers"); fi
  if has_profile db; then urls+=("${base}/postgres"); fi
  # Nur eMatChef liefert diese beiden, Weblate nicht.
  if [[ "$AGENT_APP_NETWORK" == ematchef-* ]]; then urls+=("${base}/api" "${base}/php-fpm"); fi
  for url in "${urls[@]}"; do
    if curl -fsS -m 15 -o /dev/null "$url"; then echo "OK      ${url#http://}"; else echo "FEHLER  ${url#http://}"; rc=1; fi
  done
  if has_profile db && ! grep -qx 'pg_up 1' <<<"$(curl -fsS -m 15 "${base}/postgres")"; then
    echo "FEHLER  Datenbank nicht lesbar (pg_up ist nicht 1)"
    rc=1
  fi
  if has_profile host && ! grep -q '^container_memory_working_set_bytes{container_label_com' <<<"$(curl -fsS -m 15 "${base}/containers")"; then
    echo "FEHLER  cAdvisor sieht keine Container (docker logs ematchef-agent-${NAME}-cadvisor-1)"
    rc=1
  fi
  return "$rc"
}

cmd="${1:-}"
shift || true
case "$cmd" in
  db-user) load "${1:-}"; do_db_user "${2:-}" ;;
  up) load "${1:-}"; do_up ;;
  status) load "${1:-}"; do_status ;;
  down) load "${1:-}"; compose down ;;
  *) sed -n '2,8p' "$0"; exit 2 ;;
esac
