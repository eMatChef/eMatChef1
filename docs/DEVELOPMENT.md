# Entwicklung

Git, Branches, PR, CI/CD: [CONTRIBUTING.md](../CONTRIBUTING.md). Übersetzungen: [TRANSLATION.md](./TRANSLATION.md). Diese Datei nur für den lokalen Arbeitsablauf. Öffentliche Benutzer- und Entwickleranleitung (Testumgebung, Demo-Konten): [docs.ematchef.ch](https://docs.ematchef.ch), Quelle im Repository `eMatChef/documentation`.

## Struktur

```text
frontend/     Vue-SPA
backend/      Symfony-API, Entities, Migrationen, PHPUnit
docs/         Entwicklerdoku (dieses Verzeichnis)
deploy/       Droplet, Caddy, Server-Updates
docker/       Nginx, lokale Certs
scripts/      Locales, Migrationstest, Deploy-Builds, Git-Hooks
.github/      CI/CD
```

Lokal: `docker compose up` im Repo-Root (Postgres, Backend, Frontend, Nginx). Host-UID setzen, damit Volumes nicht root gehören — Kommentar in `docker-compose.yml`.

## Wo eine Änderung hingehört

| Änderung | Zuerst suchen, dann erweitern |
| --- | --- |
| HTTP-Endpunkt | bestehender Controller unter `backend/src/Controller/`, Logik in `backend/src/Service/` |
| Tabelle / Beziehung | Entity + Doctrine-Migration in `backend/migrations/` |
| API-Aufruf im Client | `frontend/src/api/<ressource>.ts` |
| Seite | `frontend/src/views/…` und Route in `frontend/src/router/index.ts` — Pfadkonvention (`/dep/…`, `/ga/…`, global) in [ARCHITECTURE.md → URL-Struktur](./ARCHITECTURE.md) |
| Wiederverwendbare UI | `frontend/src/components/`, Konventionen [ui/vuetify-standards.md](./ui/vuetify-standards.md) |
| Sichtbarer Text | zuerst `frontend/src/locales/de.json` |
| Department-Rolle | `DepartmentRole`, `MembershipRoleCatalog`, Router-Guards in `useDepartmentMemberRole.ts` |

Kein paralleles Modul, wenn Controller, Service oder View für dasselbe Thema schon existieren.

## Namenskonvention Grossanlass / GA

Fachlich heisst es «Grossanlass». Das Kürzel `Ga`/`GA` ist nur dort zulässig, wo die Tabelle es erlaubt.

| Bereich | Konvention |
| --- | --- |
| Vue-Komponenten und Views | `Grossanlass*` |
| Gemeinsam genutzte Composables (`src/composables/`) | `useGrossanlass*` |
| View-lokale Composables und Mock-Hilfen (neben der View) | `useGa*` / `ga*` zulässig |
| Frontend-Types / Interfaces | `Ga*` |
| API- und Utility-Dateien | `grossanlass*` |
| Interne Funktionen / Variablen | `ga*` zulässig |
| Konstanten | `GA_*` zulässig |
| i18n | `grossanlass.*` |
| Backend, Entities, Services | `Grossanlass*` (bestehend) |
| UI-Texte | «Grossanlass»; fachliche Kürzel (`GA-HV`, `GA-MW`) zulässig |

Persistente und öffentliche Kennungen bleiben unverändert und werden nicht umbenannt: API-Pfade (`/api/departments/grossanlass/…`), Router-URLs (`/ga/…`, `/i/ga/:placeCode`, `help/ga/…`), QR-Adressen, Tabellen, Spalten und Migrationen, Activity-Kinds (`grossanlass*`), Display-Template- und Widget-IDs (`ga_*`), gespeicherte Layouts und Konfigurationen, Demo-Konten (`ga-mw`) und E2E-Variablen (`E2E_GA_*`). E2E-Dateien heissen bewusst in der Kurzform `ga-*.spec.ts`. `GaUserCard` (Prototyp-Typ im Chain-Preview-Store) und `GrossanlassUserCard` (API-Typ) sind verschiedene Typen und bleiben nebeneinander bestehen. Neue Dateien folgen der Tabelle; bestehende Abweichungen werden nur gezielt bereinigt, nicht per Massenumbenennung.

## Commands

Backend im Compose-Container (`backend` ist der Service-Name):

```bash
docker compose exec backend php bin/console doctrine:migrations:migrate --no-interaction
docker compose exec backend ./vendor/bin/phpunit
docker compose exec backend ./vendor/bin/phpstan analyse --memory-limit=1G --no-progress
```

Migrationen gegen eine Wegwerf-DB, ohne die lokale `mvdb` zu verändern:

```bash
./scripts/test-migrations.sh
```

Tests mit Datenbankzugriff (Infoscreen-Geräte, Kopplung und Erinnerungen, Grossanlass, Demo-Seeds) liegen unter `backend/tests/Integration/` und nutzen `IsolatedDatabase`. Sie laufen nur mit `EMATCHEF_TEST_DB_URL` gegen eine isolierte, migrierte Datenbank (Name `val_*` oder `*_test`, nie `mvdb`) und sind ohne die Variable übersprungen. Die CI-Jobs «Backend integration (1/4 … 4/4)» stellen je eine Wegwerf-PostgreSQL (`val_ci`) bereit, migrieren sie und führen je einen Teil der Testsuite `integration` aus (`scripts/ci/phpunit-shard.sh`, Dateien reihum verteilt) mit `--fail-on-skipped`: ein übersprungener Test macht den Check rot. Unit-Tests (Testsuite `unit`) und PHPStan laufen parallel im Job «Backend unit + PHPStan». Jeder Test legt seine Departments selbst an und endet mit Rollback:

```bash
EMATCHEF_TEST_DB_URL='postgresql://val:val@127.0.0.1:55432/val_display?serverVersion=16&charset=utf8' ./vendor/bin/phpunit tests/Integration
```

Frontend (auf dem Host in `frontend/`, oder im Container wenn der Stack läuft):

```bash
npm run test          # Vitest
npm run lint
npm run typecheck
npm run build
```

Locales (CI-Job „Locales“):

```bash
bash scripts/check-locales.sh
```

Playwright gegen die laufende Develop-App, nicht gegen localhost: [E2E.md](./E2E.md).

Git-Hooks (Pre-Push ohne Playwright, Prepare-Commit-Msg): `./scripts/install-git-hooks.sh`.

**Pre-Push** (`.githooks/pre-push`, gleiche Checks wie `ci.yml`, ohne Playwright): Locales, danach Frontend (ESLint, Vitest, vue-tsc, Vite-Build) und Backend (`composer validate`, PHPUnit-Testsuite `unit` mit `--fail-on-skipped`, PHPStan). Die Integrationstests laufen standardmässig nur in der CI (parallel, «CI ok» ist Pflicht); lokal die volle Suite mit `EMATCHEF_HOOK_FULL=1 git push`. Der Hook lädt Node über nvm (`~/.nvm/nvm.sh`) und verwendet nie ein Windows-npm unter `/mnt/c`. Frontend und Backend laufen über `scripts/hooks/docker-checks.sh frontend|backend`, das in jedem Worktree funktioniert:

- Sind die Werkzeuge im Worktree vorhanden (`frontend/node_modules/.bin`, bzw. `backend/vendor/bin`; mit `EMATCHEF_HOOK_FULL=1` zusätzlich gesetztes `EMATCHEF_TEST_DB_URL`), laufen sie lokal.
- Sonst (typisch in zusätzlichen Worktrees, wo `node_modules`/`vendor` nur leere Docker-Mountpunkte sind) laufen die Prüfungen per `docker exec` im **zentralen Dev-Stack** (Hauptordner, `docker compose up -d`); pro Worktree wird kein eigener Container, kein Netz und keine eigene PostgreSQL gestartet. Der Quellcode ist eine Kopie des **aktuellen Worktrees** unter `/tmp/ematchef-hook-<id>` im laufenden Container (am Ende entfernt; Worktree und Hauptordner werden nicht beschrieben). Das Frontend nutzt das `node_modules` des Frontend-Containers; fehlt dort ein Paket dieses Branches, bricht der Hook ab (Branch in `lokal/integration` mergen, `docker compose restart frontend`). `vendor` wird in die Kopie kopiert, weil Composer seine Autoload-Pfade über den echten Pfad auflöst.
- Wenig Arbeitsspeicher: jede Prüfung (ESLint, Vitest, vue-tsc, vite build, PHPUnit, PHPStan) ist ein eigener Prozess, alle laufen nacheinander. `vite build` bekommt 4096 MB Heap (`EMATCHEF_HOOK_VITE_HEAP_MB`), weil es mit dem Node-Standard (~2 GB) abbricht.
- Mit `EMATCHEF_HOOK_FULL=1` legt der Hook im zentralen PostgreSQL eine eigene Datenbank `val_hook_<id>` an, migriert sie, führt Unit- und Integrationstests aus und löscht sie danach; `mvdb` wird nie berührt.
- Läuft der Stack nicht, bricht der Hook mit Meldung ab; nichts wird still übersprungen. Das Compose-Projekt ist per `EMATCHEF_HOOK_COMPOSE_PROJECT` überschreibbar (Standard `ematchef`). Das Dev-Image läuft mit Node 22 (wie die CI); ESLint gibt im Container JSON aus (Ergebnis und Exit-Code unverändert).
- Dauer: Frontend ca. 3–5 Minuten, Backend (Unit + PHPStan) wenige Minuten; mit `EMATCHEF_HOOK_FULL=1` deutlich länger.

## Lokalen Docker-Stack auf einen Worktree umstellen

Der lokale Stack (`https://app.ematchef.test`) bindet `./backend` und `./frontend` per Bind-Mount ein; Datenbank (`ematchef_postgres_data`), `backend_vendor` und `frontend_node_modules` sind benannte Volumes und bleiben erhalten. Um einen anderen Worktree zu zeigen, im Worktree ausführen (Projektname kommt aus `COMPOSE_PROJECT_NAME` der `.env`):

```bash
cp -a <haupt>/.env <haupt>/docker-compose.override.yml .
cp -a <haupt>/backend/.env.local backend/
mkdir -p backend/config/jwt docker/certs && cp -a <haupt>/backend/config/jwt/. backend/config/jwt/ && cp -a <haupt>/docker/certs/. docker/certs/
docker compose -p ematchef up -d --no-deps --force-recreate backend frontend
docker exec ematchef-nginx-1 nginx -s reload   # Upstream-IPs neu auflösen, sonst 502
```

- Der Entrypoint des Backends führt beim Start `doctrine:migrations:migrate` gegen die gemeinsame Datenbank aus. Kennt der Worktree Migrationen nicht, die bereits angewendet sind (anderer Branch), meldet Doctrine nur eine Warnung.
- Zurück zum Hauptworktree: derselbe `up`-Befehl im Hauptverzeichnis.
- Kein `node_modules`-Symlink im Worktree anlegen (liegt im Volume); Tests im Container ausführen: `docker exec ematchef-frontend-1 sh -c "cd /app && npx vitest run"`.

## Infoscreen-Domain lokal

`shop.ematchef.test` (Weiterverkaufs-Shop, nur der öffentliche Shop) braucht ebenfalls einen Hosts-Eintrag; Anleitung: [`deploy/SHOP-SUBDOMAIN.md`](../deploy/SHOP-SUBDOMAIN.md).

`display.ematchef.test` braucht einen Hosts-Eintrag (Windows, Administrator: `127.0.0.1 display.ematchef.test`); das mkcert-Wildcard-Zertifikat deckt die Subdomain ab. Nach Änderung an Vite-/Nginx-Konfiguration Frontend-Container neu starten und Nginx neu laden; wenn der Nginx die Konfiguration eines anderen Worktrees mountet, `scripts/dev-nginx-display.sh` ausführen. Erinnerungen: `php bin/console app:display:expiry-reminders`. Details: [devices/infoscreen.md](./devices/infoscreen.md).

## Lokale API-Startseite und Swagger UI

Nur lokal (Nginx + `API_DOCS_ENABLED=1`); Development und Produktion sind unverändert (dort 404).

- `https://api.ematchef.test/` – API-Startseite (HTML, `?format=json` für JSON), gleiche Implementierung wie `api.ematchef.ch` (`ApiDiscoveryController`).
- `https://api.ematchef.test/api/doc` – Swagger UI, `/api/doc.json` – OpenAPI 3. Controller: `ApiDocsController`. Die Beschreibung wird aus den Symfony-Routen (`App\Controller`) erzeugt (nur Pfade, Methoden, Pfadparameter; keine Schemas), weil keine API-Platform-Ressourcen existieren. Swagger-UI-Assets kommen aus `api-platform/core`.
- Voraussetzungen: `127.0.0.1 api.ematchef.test` in der hosts-Datei (Windows und ggf. WSL), HTTPS-Override (`docker-compose.override.https.example.yml` setzt `API_DOCS_ENABLED=1`; im HTTP-Modus `API_DOCS_ENABLED=1` in die Repo-Root-`.env`), danach `docker compose up -d backend nginx`. Das mkcert-Zertifikat deckt `*.ematchef.test` bereits ab.
- Login: in der App anmelden (`https://app.ematchef.test`). Das HttpOnly-Cookie `BEARER` (Domain `.ematchef.test`) wird von «Try it out» mitgesendet; Rollen und Berechtigungen gelten unverändert. `POST /api/auth/login_check` in Swagger liefert bei aktivem MFA nur eine Challenge; den Login also in der App abschliessen.
- `/api/docs` (API Platform) bleibt geschützt und ist ohne Ressourcen leer.

## Tests

| Suite | Ort | CI |
| --- | --- | --- |
| PHPUnit | `backend/tests/` | Job Backend in `.github/workflows/ci.yml` |
| PHPStan | `backend/` | derselbe Job |
| Vitest | `frontend/src/**/*.spec.ts` | Job Frontend (`npm test`) |
| Playwright-Smoke | `frontend/e2e/` | `ci.yml` und `e2e-smoke.yml`, siehe [E2E.md](./E2E.md) |

CI läuft auf Push/PR gegen `develop`, `staging`, `prod` und filtert Frontend/Backend/Locales.

## Migrationen

Neue Schemaänderung nur als Doctrine-Migration unter `backend/migrations/`. Der Backend-Container führt Migrationen beim Start aus (`backend/docker-entrypoint.sh`). Nicht an der laufenden Dev-DB „vorbeifixen“, ohne eine Migration einzuchecken.

## Übersetzungen

Neue UI-Keys in `frontend/src/locales/de.json`. Weitere Sprachen und Org-Deltas kommen über Weblate, nicht als freie neue Locale-Dateien. Erlaubte Codes: [TRANSLATION.md](./TRANSLATION.md).
