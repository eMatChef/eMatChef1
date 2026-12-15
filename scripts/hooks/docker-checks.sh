#!/usr/bin/env bash
# Frontend- und Backend-Prüfungen des Pre-Push-Hooks, in jedem Worktree lauffähig.
#
# Lokale Werkzeuge (frontend/node_modules, backend/vendor) werden genutzt, wenn sie vorhanden sind. Sonst laufen die
# Prüfungen im zentralen Dev-Stack (Hauptordner, `docker compose up -d`) per `docker exec` – es werden keine eigenen
# Container, Netze oder Datenbanken pro Worktree gestartet:
#   - Quellcode: eine Kopie des Worktrees unter /tmp/ematchef-hook-<id> im laufenden Container (der Worktree und der
#     Code des Hauptordners werden nie beschrieben). Die Kopie wird am Ende entfernt.
#   - Abhängigkeiten: node_modules des Frontend-Containers (Symlink); backend/vendor wird kopiert, weil Composer seine
#     Autoload-Pfade über den echten Pfad auflöst und sonst den Code des Hauptordners prüfen würde.
#   - Datenbank (nur EMATCHEF_HOOK_FULL=1): eine eigene Datenbank val_hook_<id> im zentralen PostgreSQL; `mvdb`
#     wird nicht berührt, die Hook-Datenbank wird am Ende gelöscht.
# Wenig Arbeitsspeicher: jede Prüfung ist ein eigener Prozess, alle laufen nacheinander. Nur vite build bekommt mehr
# Heap (EMATCHEF_HOOK_VITE_HEAP_MB, Standard 4096), weil es mit dem Node-Standard (~2 GB) abbricht.
# Läuft der Stack nicht oder fehlt eine Abhängigkeit, bricht der Hook mit einer Meldung ab (nichts wird übersprungen).
#
# Backend: standardmässig nur Unit-Tests (Testsuite `unit`, ohne Datenbank) und PHPStan, damit ein Push nicht
# 25–45 Minuten wartet. Die Integrationstests (Testsuite `integration`) laufen parallel in der CI («CI ok» ist Pflicht).
# Volle Suite inkl. Integrationstests lokal: EMATCHEF_HOOK_FULL=1 git push
set -euo pipefail

ROOT="$(git rev-parse --show-toplevel)"
COMPOSE_PROJECT="${EMATCHEF_HOOK_COMPOSE_PROJECT:-ematchef}"
VITE_HEAP_MB="${EMATCHEF_HOOK_VITE_HEAP_MB:-4096}"
HOOK_FULL="${EMATCHEF_HOOK_FULL:-0}"
HOOK_ID="$$-$RANDOM"
WORK="/tmp/ematchef-hook-$HOOK_ID"

die() { echo "pre-push: $*" >&2; exit 1; }

# Git-Hooks laufen in einer nicht-interaktiven Shell: ~/.bashrc (und damit nvm) ist nicht geladen. Unter WSL findet
# `npm` dann das Windows-npm aus /mnt/c, das mit dem Linux-Worktree nicht funktioniert. Darum nvm laden, falls
# vorhanden, und ein Windows-npm nie verwenden.
load_node() {
  local npm_path
  npm_path="$(command -v npm 2>/dev/null || true)"
  if [[ -z "$npm_path" || "$npm_path" == /mnt/* ]]; then
    export NVM_DIR="${NVM_DIR:-$HOME/.nvm}"
    if [[ -s "$NVM_DIR/nvm.sh" ]]; then
      # shellcheck disable=SC1091
      . "$NVM_DIR/nvm.sh" >/dev/null 2>&1 || true
      nvm use --silent default >/dev/null 2>&1 || nvm use --silent node >/dev/null 2>&1 || true
    fi
    npm_path="$(command -v npm 2>/dev/null || true)"
  fi
  [[ -n "$npm_path" && "$npm_path" != /mnt/* ]]
}

# Laufender Container eines Dienstes im zentralen Stack (Compose-Projekt $COMPOSE_PROJECT).
stack_container() {
  command -v docker >/dev/null 2>&1 || die "Werkzeuge fehlen im Worktree und docker ist nicht verfügbar ($1)."
  local c
  # oneoff=False: «docker run» aus dem Stack-Image erbt die Projekt-Labels, ist aber nicht der Stack.
  c="$(docker ps -q --filter "label=com.docker.compose.project=$COMPOSE_PROJECT" \
    --filter "label=com.docker.compose.service=$1" --filter "label=com.docker.compose.oneoff=False" | head -n1)"
  [[ -n "$c" ]] || die "Zentraler Stack läuft nicht ($1). Im Hauptordner: docker compose up -d"
  echo "$c"
}

# Kopiert Pfade (relativ zum Worktree) nach $WORK im Container $1; Rest der Argumente sind tar-Optionen und Pfade.
copy_in() {
  local c="$1"; shift
  tar -C "$ROOT" "$@" -cf - | docker exec -i "$c" sh -c "mkdir -p '$WORK' && tar -C '$WORK' -xf -"
}

# Entfernt die Kopie in allen Containern, die sie bekommen haben.
CLEANUP_CONTAINERS=()
CLEANUP_DB=""
cleanup() {
  local c
  for c in "${CLEANUP_CONTAINERS[@]}"; do docker exec "$c" rm -rf "$WORK" >/dev/null 2>&1 || true; done
  if [[ -n "$CLEANUP_DB" ]]; then
    docker exec "$(stack_container db)" dropdb -U mvuser --if-exists --force "$CLEANUP_DB" >/dev/null 2>&1 || true
  fi
}
trap cleanup EXIT
trap "exit 130" INT TERM  # damit auch Ctrl+C und kill aufräumen

frontend_local() {
  local t
  for t in eslint vitest vue-tsc vite; do [[ -x "$ROOT/frontend/node_modules/.bin/$t" ]] || return 1; done
  load_node || die "frontend/node_modules ist vorhanden, aber kein Linux-npm gefunden (nvm installiert? Windows-npm unter /mnt/c wird nicht verwendet)."
}

backend_local() {
  [[ -x "$ROOT/backend/vendor/bin/phpunit" && -x "$ROOT/backend/vendor/bin/phpstan" ]] || return 1
  # Die Integrationstests brauchen eine isolierte Test-Datenbank; ohne sie im zentralen Stack (eigene Hook-Datenbank).
  [[ "$HOOK_FULL" != "1" || -n "${EMATCHEF_TEST_DB_URL:-}" ]]
}

phpunit_args() {
  if [[ "$HOOK_FULL" == "1" ]]; then
    echo "pre-push: Backend Unit- und Integrationstests (EMATCHEF_HOOK_FULL=1)..." >&2
    echo "--fail-on-skipped"
  else
    echo "pre-push: Backend Unit-Tests (Integrationstests laufen in der CI; volle Suite: EMATCHEF_HOOK_FULL=1)..." >&2
    echo "--testsuite unit --fail-on-skipped"
  fi
}

frontend_checks() {
  if frontend_local; then
    echo "pre-push: Frontend-Werkzeuge: lokal"
    (cd "$ROOT/frontend" && echo "pre-push: Frontend ESLint..." && npm run lint:ci \
      && echo "pre-push: Frontend Unit tests..." && npm test \
      && echo "pre-push: Frontend Typecheck (vue-tsc)..." && npm run typecheck \
      && echo "pre-push: Frontend Build (vite build)..." \
      && node --max-old-space-size="$VITE_HEAP_MB" node_modules/vite/bin/vite.js build)
    return
  fi
  local c
  c="$(stack_container frontend)"
  echo "pre-push: Frontend-Werkzeuge: zentraler Stack (Container $c, Quellen: $ROOT/frontend)"
  CLEANUP_CONTAINERS+=("$c")
  copy_in "$c" --exclude=./frontend/node_modules --exclude=./frontend/dist ./frontend
  # Als Host-Benutzer, damit Caches in node_modules nicht root gehören.
  fe() { docker exec -u "$(id -u):$(id -g)" -w "$WORK/frontend" "$c" sh -c "$1"; }
  fe 'ln -s /app/node_modules node_modules'

  # Das node_modules des Stacks gehört zum Hauptordner; fehlt ein Paket dieses Branches, klar abbrechen.
  # shortcut: prüft nur fehlende Pakete, keine Versionsabweichungen; bei Bedarf npm ls auswerten.
  fe 'node -e "
    const p=require(\"./package.json\");const fs=require(\"fs\");
    const miss=Object.keys({...p.dependencies,...p.devDependencies}).filter(n=>!fs.existsSync(\"node_modules/\"+n+\"/package.json\"));
    if(miss.length){console.error(\"pre-push: im zentralen node_modules fehlen: \"+miss.join(\", \"));process.exit(1)}"' \
    || die "node_modules des zentralen Stacks passt nicht zu diesem Branch. Branch in lokal/integration mergen, dann im Hauptordner: docker compose restart frontend"

  echo "pre-push: Frontend ESLint..."
  # JSON-Ausgabe: der Standard-Formatter von ESLint 10 braucht ein neueres Node als das Dev-Image.
  fe '
    set +e; node node_modules/eslint/bin/eslint.js . --max-warnings 2000 -f json -o eslint.json; rc=$?; set -e
    node -e "const r=require(\"./eslint.json\");let e=0,w=0;for(const f of r){e+=f.errorCount;w+=f.warningCount;for(const m of f.messages)if(m.severity===2)console.log(f.filePath+\":\"+m.line+\" \"+m.ruleId+\" \"+m.message)}console.log(\"eslint: \"+e+\" errors, \"+w+\" warnings\")"
    [ "$rc" -eq 0 ] || { echo "pre-push: ESLint fehlgeschlagen (Exit $rc)" >&2; exit "$rc"; }'
  echo "pre-push: Frontend Unit tests..."
  fe 'node node_modules/vitest/vitest.mjs run'
  echo "pre-push: Frontend Typecheck (vue-tsc)..."
  fe 'node --max-old-space-size=4096 node_modules/vue-tsc/bin/vue-tsc.js --noEmit'
  echo "pre-push: Frontend Build (vite build)..."
  fe "node --max-old-space-size=$VITE_HEAP_MB node_modules/vite/bin/vite.js build"
}

backend_checks() {
  if backend_local; then
    echo "pre-push: Backend-Werkzeuge: lokal"
    echo "pre-push: Backend Composer validate..."
    if command -v composer >/dev/null 2>&1; then
      (cd "$ROOT/backend" && composer validate --strict --no-interaction)
    else
      local cv
      cv="$(stack_container backend)"
      CLEANUP_CONTAINERS+=("$cv")
      copy_in "$cv" ./backend/composer.json ./backend/composer.lock
      docker exec -w "$WORK/backend" "$cv" composer validate --strict --no-interaction
    fi
    local args
    args="$(phpunit_args)"
    # shellcheck disable=SC2086
    (cd "$ROOT/backend" && ./vendor/bin/phpunit $args && echo "pre-push: PHPStan..." \
      && ./vendor/bin/phpstan analyse --memory-limit=1G --no-progress)
    return
  fi

  local c env=(-e APP_ENV=test)
  c="$(stack_container backend)"
  echo "pre-push: Backend-Werkzeuge: zentraler Stack (Container $c, Quellen: $ROOT/backend)"
  CLEANUP_CONTAINERS+=("$c")
  # Backend-Tests vergleichen Frontend-Fixtures (z. B. DisplayLayoutTemplateFixtureTest) unter ../frontend/src/test-fixtures.
  copy_in "$c" --exclude=./backend/vendor --exclude=./backend/var ./backend ./frontend/src/test-fixtures
  docker exec -w "$WORK/backend" "$c" sh -c 'cp -a /var/www/html/vendor vendor && mkdir -p var'

  if [[ "$HOOK_FULL" == "1" ]]; then
    local db url
    db="$(stack_container db)"
    CLEANUP_DB="val_hook_${HOOK_ID//-/_}"  # IsolatedDatabase verlangt val_* oder *_test
    docker exec "$db" createdb -U mvuser "$CLEANUP_DB"
    url="postgresql://mvuser:mvpass@db:5432/$CLEANUP_DB?serverVersion=16&charset=utf8"
    env+=(-e DATABASE_URL="$url" -e EMATCHEF_TEST_DB_URL="$url")
    echo "pre-push: Migrationen (Hook-Datenbank $CLEANUP_DB im zentralen PostgreSQL)..."
    docker exec "${env[@]}" -w "$WORK/backend" "$c" php bin/console doctrine:migrations:migrate --no-interaction >/dev/null
  fi

  be() { docker exec "${env[@]}" -w "$WORK/backend" "$c" "$@"; }
  echo "pre-push: Backend Composer validate..."
  be composer validate --strict --no-interaction
  local args
  args="$(phpunit_args)"
  # shellcheck disable=SC2086
  be php -d memory_limit=-1 vendor/bin/phpunit $args --cache-directory var/phpunit-cache
  echo "pre-push: PHPStan..."
  be php -d memory_limit=-1 vendor/bin/phpstan analyse --memory-limit=1G --no-progress
}

case "${1:-}" in
  frontend) frontend_checks ;;
  backend) backend_checks ;;
  *) die "Aufruf: docker-checks.sh frontend|backend" ;;
esac
