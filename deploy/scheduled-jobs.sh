#!/usr/bin/env bash
# Geplante Jobs der App auf dem Server ausführen und einrichten (eMatChef hat keinen internen Scheduler).
#
# Auf dem Server als root:
#   scheduled-jobs.sh list            # Jobs und ob der Command auf diesem Server vorhanden ist
#   scheduled-jobs.sh dry-run         # Aufräumjobs nur ankündigen, nichts ändern
#   scheduled-jobs.sh run <job>       # einen Job ausführen
#   scheduled-jobs.sh cron            # /etc/cron.d/ematchef-jobs und Logrotation anlegen
#
# Jobs: security-context | mail-log | media-retention | display-reminders
# Fehlt ein Command im Stand des Servers, wird der Job mit Hinweis übersprungen und läuft nach dem Release von selbst mit.
#
# Umgebung: EMATCHEF_PROD_ROOT (Standard /opt/ematchef/prod), COMPOSE_PROJECT_NAME (Standard ematchef-prod)
set -euo pipefail

ROOT="${EMATCHEF_PROD_ROOT:-/opt/ematchef/prod}"
PROJECT="${COMPOSE_PROJECT_NAME:-ematchef-prod}"
JOBS=(security-context mail-log media-retention display-reminders)
CRON_FILE=/etc/cron.d/ematchef-jobs
LOG_FILE=/var/log/ematchef-jobs.log
METRICS_DIR="${EMATCHEF_METRICS_DIR:-/var/lib/ematchef-monitoring/textfile}"

log() { echo "$(date -u +%Y-%m-%dT%H:%M:%SZ) $*"; }

command_of() {
  case "$1" in
    security-context) echo app:security-activity:purge-context ;;
    mail-log) echo app:mail-log:purge ;;
    media-retention) echo app:media:retention ;;
    display-reminders) echo app:display:expiry-reminders ;;
    *) echo "Unbekannter Job «$1». Möglich: ${JOBS[*]}" >&2; return 2 ;;
  esac
}

console() {
  (cd "$ROOT" && docker compose -p "$PROJECT" exec -T backend php bin/console "$@" --env=prod)
}

AVAILABLE=""
load_available() {
  AVAILABLE="$(console list app --raw)" || { log "Fehler: Backend von «${PROJECT}» nicht erreichbar." >&2; exit 1; }
}
is_available() { grep -qE "^$1( |\$)" <<<"$AVAILABLE"; }

do_list() {
  load_available
  local job name
  for job in "${JOBS[@]}"; do
    name="$(command_of "$job")"
    if is_available "$name"; then echo "${job}: ${name}"; else echo "${job}: ${name} (auf diesem Server noch nicht vorhanden)"; fi
  done
}

do_run() {
  local job="$1" name rc=0 start
  shift
  name="$(command_of "$job")"
  load_available
  if ! is_available "$name"; then
    log "${job}: ${name} auf diesem Server noch nicht vorhanden, übersprungen."
    return 0
  fi
  start="$(date +%s)"
  log "${job}: Start"
  console "$name" "$@" || rc=$?
  log "${job}: Ende (Exit ${rc})"
  # Probeläufe (--dry-run) zählen nicht.
  if (( $# == 0 )); then write_metrics "$job" "$start" "$rc" || log "Hinweis: Messwerte nicht geschrieben."; fi
  return "$rc"
}

# Letzter Lauf für das Monitoring (deploy/monitoring/). Ohne eingerichteten Agent fehlt der Ordner, dann passiert nichts.
write_metrics() {
  local job="$1" start="$2" rc="$3" file tmp success
  [[ -d "$METRICS_DIR" ]] || return 0
  file="${METRICS_DIR}/ematchef_job_${job}.prom"
  tmp="${file}.tmp"
  if (( rc == 0 )); then
    success="$start"
  else
    success="$(awk '/^ematchef_job_last_success_timestamp_seconds/ { print $2 }' "$file" 2>/dev/null || true)"
  fi
  {
    echo "ematchef_job_last_run_timestamp_seconds{job_name=\"${job}\"} ${start}"
    echo "ematchef_job_duration_seconds{job_name=\"${job}\"} $(( $(date +%s) - start ))"
    echo "ematchef_job_last_exit_code{job_name=\"${job}\"} ${rc}"
    if [[ -n "$success" ]]; then echo "ematchef_job_last_success_timestamp_seconds{job_name=\"${job}\"} ${success}"; fi
  } > "$tmp" && chmod 0644 "$tmp" && mv "$tmp" "$file"
}

do_cron() {
  local self
  self="$(readlink -f "$0")"
  cat > "${CRON_FILE}.tmp" <<CRON
# Von deploy/scheduled-jobs.sh verwaltet, siehe deploy/SERVER-UPDATE.md.
SHELL=/bin/bash
PATH=/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin
EMATCHEF_PROD_ROOT=${ROOT}
COMPOSE_PROJECT_NAME=${PROJECT}
10 3 * * * root bash ${self} run security-context >> ${LOG_FILE} 2>&1
20 3 * * * root bash ${self} run mail-log >> ${LOG_FILE} 2>&1
30 3 1 * * root bash ${self} run media-retention >> ${LOG_FILE} 2>&1
20 6 * * * root bash ${self} run display-reminders >> ${LOG_FILE} 2>&1
CRON
  chmod 0644 "${CRON_FILE}.tmp"
  mv "${CRON_FILE}.tmp" "$CRON_FILE"
  touch "$LOG_FILE"
  chmod 0600 "$LOG_FILE"
  cat > /etc/logrotate.d/ematchef-jobs <<ROTATE
${LOG_FILE} {
  monthly
  rotate 6
  compress
  missingok
  notifempty
}
ROTATE
  chmod 0644 /etc/logrotate.d/ematchef-jobs
  cat "$CRON_FILE"
}

cmd="${1:-}"
shift || true
case "$cmd" in
  list) do_list ;;
  dry-run)
    for job in security-context mail-log media-retention; do do_run "$job" --dry-run; done
    ;;
  run)
    [[ -n "${1:-}" ]] || { echo "Job angeben: ${JOBS[*]}" >&2; exit 2; }
    do_run "$1"
    ;;
  cron) do_cron ;;
  *) sed -n '2,14p' "$0"; exit 2 ;;
esac
