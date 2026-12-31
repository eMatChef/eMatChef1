#!/usr/bin/env bash
# Zentralen Teil des Monitorings einrichten und prüfen. Anleitung: deploy/monitoring/README.md
#
# Als root auf dem Monitoring-Server, Einstellungen in /etc/ematchef/monitoring.env:
#   monitoring.sh up           # Konfiguration prüfen, starten oder aktualisieren
#   monitoring.sh status       # Zustand aller Ziele
#   monitoring.sh test-alert   # Testalarm und Entwarnung per E-Mail (auch an die Reserve)
set -euo pipefail

DIR="$(dirname "$(readlink -f "$0")")"
ENV_FILE="${EMATCHEF_CONFIG_DIR:-/etc/ematchef}/monitoring.env"
GENERATED="${DIR}/alertmanager/generated"

fail() { echo "Fehler: $*" >&2; exit 1; }

[[ -f "$ENV_FILE" ]] || fail "${ENV_FILE} fehlt (Vorlage: monitoring.env.example)."
set -a
# shellcheck disable=SC1090
source "$ENV_FILE"
set +a

# Compose liest die Werte aus der Umgebung (oben exportiert).
compose() { docker compose -f "${DIR}/docker-compose.yml" "$@"; }

write_targets() {
  local name kind available="${DIR}/prometheus/targets.available" active="${DIR}/prometheus/targets"
  [[ -n "${MONITORING_TARGETS:-}" ]] || fail "MONITORING_TARGETS ist leer (${ENV_FILE})."
  for name in $MONITORING_TARGETS; do
    [[ -f "${available}/${name}.server.yml" ]] || fail "Unbekanntes Ziel «${name}»."
  done
  for kind in server web; do
    {
      echo "# Von monitoring.sh erzeugt, nicht bearbeiten"
      for name in $MONITORING_TARGETS; do
        if [[ -f "${available}/${name}.${kind}.yml" ]]; then cat "${available}/${name}.${kind}.yml"; fi
      done
    } > "${active}/${kind}.tmp"
    chmod 644 "${active}/${kind}.tmp"
    mv "${active}/${kind}.tmp" "${active}/${kind}.yml"
  done
}

render_alertmanager() {
  local var
  for var in SMTP_HOST SMTP_PORT SMTP_USER SMTP_PASSWORD ALERT_FROM ALERT_TO HEARTBEAT_URL; do
    [[ -n "${!var:-}" ]] || fail "${var} fehlt in ${ENV_FILE}."
  done
  export ALERT_TO_RESERVE="${ALERT_TO_RESERVE:-$ALERT_TO}" SMTP_SMARTHOST="${SMTP_HOST}:${SMTP_PORT}"
  mkdir -p "$GENERATED"
  # JSON-Zeichenketten sind gültiges YAML, Sonderzeichen im Passwort stören so nicht.
  (umask 077 && python3 - "${DIR}/alertmanager/alertmanager.yml.template" > "${GENERATED}/neu" <<'PY'
import json, os, re, sys
text = open(sys.argv[1], encoding="utf-8").read()
sys.stdout.write(re.sub(r"\$([A-Z_]+)", lambda m: json.dumps(os.environ[m[1]]), text))
PY
  )
  install -m 444 "${DIR}/alertmanager/mail.tmpl" "${GENERATED}/mail.tmpl"
  chown 65534:65534 "${GENERATED}/neu" # Benutzer von Alertmanager im Container
  mv "${GENERATED}/neu" "${GENERATED}/alertmanager.yml"
}

do_up() {
  bash "${DIR}/check-private-ip.sh" "${MONITORING_PRIVATE_IP:-}"
  write_targets
  render_alertmanager
  compose config --quiet
  # Prüfen, bevor die laufenden Dienste die neue Konfiguration bekommen.
  compose run --rm --no-deps -T --entrypoint promtool prometheus check config /etc/prometheus/prometheus.yml
  compose run --rm --no-deps -T --entrypoint amtool alertmanager check-config /etc/alertmanager/alertmanager.yml
  # Laufende Dienste neu einlesen lassen; frisch gestartete lesen den neuen Stand ohnehin.
  if [[ -n "$(compose ps --status running -q prometheus)" ]]; then compose kill -s HUP prometheus alertmanager blackbox; fi
  compose up -d --remove-orphans
  echo "Läuft. In etwa 2 Minuten prüfen mit: $0 status"
}

do_status() {
  local targets
  targets="$(curl -fsS "http://${MONITORING_PRIVATE_IP}:9090/api/v1/targets?state=active")" || fail "Prometheus antwortet nicht."
  python3 -c '
import json, sys
bad = 0
for t in sorted(json.load(sys.stdin)["data"]["activeTargets"], key=lambda t: sorted(t["labels"].items())):
    l = t["labels"]
    bad |= t["health"] != "up"
    print("{:8} {:11} {:13} {}".format(t["health"], l["environment"], l["service"], l["instance"]))
sys.exit(bad)' <<<"$targets"
}

do_test_alert() {
  local start end severity
  start="$(date -u +%Y-%m-%dT%H:%M:%SZ)"
  # Endet von selbst, danach kommt die Entwarnung.
  end="$(date -u -d '+3 minutes' +%Y-%m-%dT%H:%M:%SZ)"
  for severity in critical escalation; do
    compose exec -T alertmanager amtool --alertmanager.url=http://localhost:9093 alert add Testalarm \
      severity="$severity" environment=test service=test instance=test \
      --annotation='summary="Testalarm, bitte ignorieren"' --start="$start" --end="$end"
  done
  echo "Testalarm ausgelöst: E-Mail in etwa 1 Minute, Entwarnung nach etwa 6 Minuten."
}

case "${1:-}" in
  up) do_up ;;
  status) do_status ;;
  test-alert) do_test_alert ;;
  *) sed -n '2,7p' "$0"; exit 2 ;;
esac
