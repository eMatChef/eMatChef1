#!/usr/bin/env bash
# Einmalige Umstellung einer bestehenden Umgebung auf das Schema des Neuaufbaus (Basismigration
# Version20261026120000). Ablauf und Entscheid: docs/MIGRATIONSPFAD-NEUAUFBAU.md.
#
# Was das Skript tut:
#   1. Sicherung der laufenden DB mit pg_dump (Custom-Format) nach $BACKUP_DIR.
#   2. Wiederherstellungsprobe: Dump in eine Hilfs-DB einspielen, Tabellen und Migrationen zählen, Hilfs-DB löschen.
#   3. Schema `public` leeren (DROP SCHEMA … CASCADE) – erst nach Eingabe des Compose-Projektnamens.
#   4. Backend neu starten: Der Entrypoint wendet die Basismigration auf die leere DB an.
#   5. Startdaten: --seed demo (app:demo:sync --all + app:demo:verify --all) oder
#      --seed superadmin --email <adresse> (app:ensure-superadmin, Passwort wird verdeckt gefragt).
#   6. Prüfen: doctrine:migrations:status, app:integrity:check.
#
# Aufruf auf dem Server im Deploy-Verzeichnis, nachdem der Code mit der Basismigration dort liegt
# (CD ist dabei mit «[schema-check] ABBRUCH» rot, die DB unverändert):
#   COMPOSE_PROJECT=ematchef-develop bash deploy/neuaufbau-cutover.sh --seed demo
#   COMPOSE_PROJECT=ematchef-prod    bash deploy/neuaufbau-cutover.sh --seed superadmin --email admin@example.org
#
# Optionen:
#   --dry-run       nur Sicherung und Wiederherstellungsprobe, nichts löschen
#   --backup-only   wie --dry-run
#   --yes           Rückfrage überspringen (nur für Probeläufe auf Kopien)
#
# Rückweg: docs/MIGRATIONSPFAD-NEUAUFBAU.md, Abschnitt «Zurück auf den alten Stand».
set -euo pipefail

COMPOSE_PROJECT="${COMPOSE_PROJECT:?COMPOSE_PROJECT setzen, z. B. ematchef-develop}"
DB_NAME="${DB_NAME:-mvdb}"
DB_USER="${DB_USER:-mvuser}"
BACKUP_DIR="${BACKUP_DIR:-$HOME/ematchef-backups}"
SEED=""
EMAIL=""
DRY_RUN=0
ASSUME_YES=0

while [[ $# -gt 0 ]]; do
  case "$1" in
    --seed) SEED="${2:-}"; shift 2 ;;
    --email) EMAIL="${2:-}"; shift 2 ;;
    --dry-run|--backup-only) DRY_RUN=1; shift ;;
    --yes) ASSUME_YES=1; shift ;;
    *) echo "Unbekannte Option: $1" >&2; exit 2 ;;
  esac
done

if [[ "$DRY_RUN" -eq 0 ]]; then
  case "$SEED" in
    demo) ;;
    superadmin) [[ -n "$EMAIL" ]] || { echo "--seed superadmin braucht --email" >&2; exit 2; } ;;
    *) echo "--seed demo oder --seed superadmin --email <adresse> angeben" >&2; exit 2 ;;
  esac
fi

dc() { docker compose -p "$COMPOSE_PROJECT" "$@"; }

# Demo-Befehle verlangen EMATCHEF_ENV_NAME im Backend (DemoEnvironmentGuard); vorher prüfen statt nach dem Leeren scheitern.
if [[ "$SEED" == "demo" && "$DRY_RUN" -eq 0 ]]; then
  ENV_NAME="$(dc config --format json 2>/dev/null | python3 -c 'import json,sys; print((json.load(sys.stdin)["services"]["backend"].get("environment") or {}).get("EMATCHEF_ENV_NAME",""))' 2>/dev/null || true)"
  if [[ "$ENV_NAME" != "develop" && "$ENV_NAME" != "staging" && "$ENV_NAME" != "local" ]]; then
    echo "EMATCHEF_ENV_NAME ist im Backend nicht develop/staging/local (gefunden: '${ENV_NAME}')." >&2
    echo "In docker-compose.override.yml beim Backend unter environment: ergänzen (siehe deploy/docker-compose.override.*.example.yml). Abbruch, DB unverändert." >&2
    exit 1
  fi
fi
psql_db() { dc exec -T db psql -v ON_ERROR_STOP=1 -U "$DB_USER" -d "$1" -tA -c "$2"; }

echo "==> Projekt ${COMPOSE_PROJECT}, DB ${DB_NAME}"
dc up -d db >/dev/null
for i in $(seq 1 30); do
  dc exec -T db pg_isready -U "$DB_USER" -d "$DB_NAME" >/dev/null 2>&1 && break
  sleep 2
  [[ "$i" -eq 30 ]] && { echo "Postgres nicht bereit." >&2; exit 1; }
done

BASE="DoctrineMigrations\\Version20261026120000"
HAS_TABLE="$(psql_db "$DB_NAME" "SELECT to_regclass('public.doctrine_migration_versions') IS NOT NULL")"
if [[ "$HAS_TABLE" == "t" ]]; then
  OLD_COUNT="$(psql_db "$DB_NAME" "SELECT count(*) FROM doctrine_migration_versions")"
  HAS_BASE="$(psql_db "$DB_NAME" "SELECT count(*) FROM doctrine_migration_versions WHERE version = '${BASE}'")"
else
  OLD_COUNT=0; HAS_BASE=0
fi
if [[ "$HAS_BASE" != "0" ]]; then
  echo "Die DB hat die Basismigration bereits. Nichts zu tun." ; exit 0
fi
echo "    Alte Migrationen in der DB: ${OLD_COUNT}"

# 1. Sicherung
mkdir -p "$BACKUP_DIR"
STAMP="$(date -u +%Y%m%d-%H%M%S)"
DUMP="${BACKUP_DIR}/${COMPOSE_PROJECT}-${DB_NAME}-pre-neuaufbau-${STAMP}.dump"
echo "==> Sicherung nach ${DUMP}"
dc exec -T db pg_dump -U "$DB_USER" -d "$DB_NAME" -Fc > "$DUMP"
[[ -s "$DUMP" ]] || { echo "Sicherung ist leer." >&2; exit 1; }
sha256sum "$DUMP" > "${DUMP}.sha256"

# 2. Wiederherstellungsprobe
CHECK_DB="${DB_NAME}_restore_check"
echo "==> Wiederherstellungsprobe in ${CHECK_DB}"
psql_db postgres "DROP DATABASE IF EXISTS ${CHECK_DB}" >/dev/null
psql_db postgres "CREATE DATABASE ${CHECK_DB} OWNER ${DB_USER}" >/dev/null
dc exec -T db pg_restore -U "$DB_USER" -d "$CHECK_DB" --no-owner --exit-on-error < "$DUMP"
SRC_TABLES="$(psql_db "$DB_NAME" "SELECT count(*) FROM pg_tables WHERE schemaname='public'")"
CHK_TABLES="$(psql_db "$CHECK_DB" "SELECT count(*) FROM pg_tables WHERE schemaname='public'")"
SRC_ROWS="$(psql_db "$DB_NAME" "SELECT coalesce(sum(n_live_tup),0) FROM pg_stat_user_tables")"
if [[ "$HAS_TABLE" == "t" ]]; then
  CHK_MIG="$(psql_db "$CHECK_DB" "SELECT count(*) FROM doctrine_migration_versions")"
else
  CHK_MIG=0
fi
psql_db postgres "DROP DATABASE ${CHECK_DB}" >/dev/null
echo "    Tabellen: Quelle ${SRC_TABLES}, Probe ${CHK_TABLES}; Migrationen: Quelle ${OLD_COUNT}, Probe ${CHK_MIG}; Zeilen (ca.) ${SRC_ROWS}"
if [[ "$SRC_TABLES" != "$CHK_TABLES" || "$OLD_COUNT" != "$CHK_MIG" ]]; then
  echo "Wiederherstellungsprobe weicht ab. Abbruch, DB unverändert." >&2; exit 1
fi

if [[ "$DRY_RUN" -eq 1 ]]; then
  echo "==> Probelauf fertig. Sicherung: ${DUMP}"; exit 0
fi

# 3. Leeren
if [[ "$ASSUME_YES" -ne 1 ]]; then
  echo
  echo "ACHTUNG: Alle Daten in ${COMPOSE_PROJECT}/${DB_NAME} werden gelöscht (Sicherung liegt vor)."
  read -r -p "Zum Bestätigen den Projektnamen eintippen: " ANSWER
  [[ "$ANSWER" == "$COMPOSE_PROJECT" ]] || { echo "Abgebrochen, DB unverändert."; exit 1; }
fi
echo "==> Backend stoppen, Schema leeren"
dc stop backend >/dev/null 2>&1 || true
psql_db "$DB_NAME" "DROP SCHEMA public CASCADE; CREATE SCHEMA public AUTHORIZATION ${DB_USER};" >/dev/null

# 4. Basismigration über den Entrypoint
echo "==> Backend starten (Basismigration)"
export HOST_UID="${HOST_UID:-$(id -u)}" HOST_GID="${HOST_GID:-$(id -g)}"
dc up -d --build backend backend-web >/dev/null
for i in $(seq 1 180); do
  if dc exec -T backend test -f /tmp/backend-entrypoint-ready 2>/dev/null; then break; fi
  sleep 2
  if [[ "$i" -eq 180 ]]; then
    dc logs backend --tail 80 >&2; echo "Backend nicht bereit." >&2; exit 1
  fi
done

# Der Cache in var/cache/prod stammt noch vom alten Code (CD hat am Schema-Check abgebrochen): neu aufbauen.
console() { dc exec -T backend php bin/console "$@"; }
echo "==> Symfony-Cache neu aufbauen"
dc exec -T -u 0 backend rm -rf var/cache/prod
console cache:warmup --env=prod

# 5. Startdaten
if [[ "$SEED" == "demo" ]]; then
  echo "==> Demo-Szenarien"
  console app:demo:sync --all
  console app:demo:verify --all
else
  echo "==> Superadmin ${EMAIL}"
  dc exec backend php bin/console app:ensure-superadmin "$EMAIL"
fi

# 6. Prüfen
echo "==> Prüfen"
console doctrine:migrations:status
console app:integrity:check
echo "==> Fertig. Sicherung: ${DUMP}"
