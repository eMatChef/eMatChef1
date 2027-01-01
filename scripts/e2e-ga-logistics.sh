#!/usr/bin/env bash
# GA-Logistik Ende-zu-Ende gegen eine reproduzierbare Wegwerf-Umgebung (docs/E2E.md):
# frische Datenbank -> Migrationen -> app:demo:sync -> zweites Backend (:8083) -> Frontend-Build (:5199) -> Playwright -> Aufräumen.
# Rührt mvdb und die Dev-Container nicht an (nur lesender Zugriff auf deren Image/Volumes).
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
DB_NAME="${E2E_DB_NAME:-val_e2e_ga_flow}"
DB_URL="postgresql://mvuser:mvpass@db:5432/${DB_NAME}?serverVersion=16&charset=utf8"
BE=be_e2e_flow
DIST="$(mktemp -d)"
cleanup() {
  # npx startet die Vorschau als Kindprozess: den Listener auf dem Port beenden (kein pkill, das würde fremde Prozesse treffen)
  for pid in $(ss -ltnp "sport = :5199" 2>/dev/null | grep -o 'pid=[0-9]*' | cut -d= -f2); do kill "$pid" 2>/dev/null || true; done
  rm -rf "$DIST"
  docker rm -f "$BE" >/dev/null 2>&1 || true
  docker exec ematchef-db-1 psql -U mvuser -d postgres -c "drop database if exists ${DB_NAME}" >/dev/null 2>&1 || true
}
trap cleanup EXIT
docker exec ematchef-db-1 psql -U mvuser -d postgres -c "drop database if exists ${DB_NAME}" -c "create database ${DB_NAME}" >/dev/null
docker rm -f "$BE" >/dev/null 2>&1 || true
docker run -d --name "$BE" --user "$(id -u):$(id -g)" --network ematchef_default -p 8083:8081 -v "$ROOT/backend:/var/www/html" -v ematchef_backend_vendor:/var/www/html/vendor \
  -e DATABASE_URL="$DB_URL" -e AUTH_COOKIE_SECURE=false -e AUTH_COOKIE_DOMAIN=.ematchef.test -e APP_ENV=dev -e TZ=UTC -e PHP_CLI_SERVER_WORKERS=4 \
  -e JWT_PASSPHRASE=your-secret-passphrase-change-in-production \
  -e 'CORS_ALLOW_ORIGIN=^https?://(ematchef\.test|app\.ematchef\.test|localhost|127\.0\.0\.1)(:[0-9]+)?$' \
  -e APP_FRONTEND_URL=http://app.ematchef.test:5199 ematchef-backend php -S 0.0.0.0:8081 -t public public/router.php >/dev/null
# Der Entrypoint installiert, migriert und erzeugt die JWT-Keys; erst danach darf das Skript weiterarbeiten
for _ in $(seq 1 150); do
  docker exec "$BE" test -f /tmp/backend-entrypoint-ready 2>/dev/null && break
  [ "$(docker inspect -f '{{.State.Running}}' "$BE")" = true ] || break
  sleep 2
done
docker exec "$BE" test -f /tmp/backend-entrypoint-ready || { docker logs --tail 40 "$BE"; exit 1; }
# Seed mit dem Code dieses Checkouts, nicht mit dem des Dev-Containers
run() { docker exec -w /var/www/html "$BE" "$@"; }
run php -d memory_limit=2G bin/console app:demo:sync --all >/dev/null
DEPT="$(docker exec ematchef-db-1 psql -U mvuser -d "$DB_NAME" -tA -c "select id from department where name='Demo Grossanlass Event'")"
# Zeitpunkt, an dem alle Stufen nebeneinander bestehen: nach dem letzten Schritt «aufbau» der Demo-Zeitleiste (31.05.2027 14:00)
docker exec ematchef-db-1 psql -U mvuser -d "$DB_NAME" -q -c "update department set demo_clock_offset_seconds = extract(epoch from timestamptz '2027-05-31 16:00+00' - now())::int where id='$DEPT'"
run php -d memory_limit=2G bin/console app:demo:advance --scenario=grossanlass-event
PASSWORD="$(run php -r 'require "vendor/autoload.php"; echo App\Util\DemoAccounts::password();')"
cd "$ROOT/frontend"
# Fertiger Build statt Dev-Server: der lädt nach einem frischen npm ci mitten im Test neu, sobald er weitere Abhängigkeiten findet.
# --mode development: Hosts und relative API aus .env.development
NODE_OPTIONS=--max-old-space-size=4096 npx vite build --mode development --outDir "$DIST" --emptyOutDir --logLevel error
VITE_API_PROXY_TARGET=http://127.0.0.1:8083 npx vite preview --outDir "$DIST" --port 5199 --strictPort --host 0.0.0.0 >/dev/null 2>&1 &
for _ in $(seq 1 60); do curl -sf -o /dev/null http://127.0.0.1:5199/ && curl -sf -o /dev/null http://127.0.0.1:5199/api/health && break; sleep 2; done
# «execution» zuletzt: liefert den Teleskoplader ab, den «flow» als freigegeben erwartet
for spec in dispatch flow execution; do
  E2E_EXPECT_TIMEOUT=60000 E2E_GA_FLOW=1 E2E_GA_DISPATCH=1 E2E_GA_EXECUTION=1 E2E_BASE_URL=http://app.ematchef.test:5199 \
    E2E_HOST_RESOLVER='MAP *.ematchef.test 127.0.0.1, MAP ematchef.test 127.0.0.1' \
    E2E_DEPARTMENT_ID="$DEPT" E2E_USER_EMAIL=ga-mw@demo.ematchef.ch E2E_DRIVER_EMAIL=ga-lw@demo.ematchef.ch E2E_USER_PASSWORD="$PASSWORD" \
    npx playwright test "e2e/ga-logistics-$spec.spec.ts" --reporter=line --workers=1 --output=/tmp/e2e-ga-logistics-results "$@"
done
