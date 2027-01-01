# 02 Systemarchitektur

## Komponenten

| Komponente | Technik (Version laut Konfiguration) | Ort |
| --- | --- | --- |
| SPA | Vue 3, TypeScript, Vite 6, Vue Router 4, Pinia, vue-i18n 11, Vuetify 4, Tailwind 3, Axios (`frontend/package.json`) | `frontend/` |
| API | Symfony 7.4 LTS (`symfony/framework-bundle ^7.4`), PHP 8.4 im Container (`backend/Dockerfile`; `composer.json` verlangt `>=8.1`) | `backend/` |
| Datenbank | PostgreSQL 16 (`docker-compose.yml`, `backend/config/packages/doctrine.yaml`) | Service `db` |
| Reverse Proxy lokal | nginx | `docker/nginx/default.conf` |
| CI | GitHub Actions, PHP 8.4 / Node 22 | `.github/workflows/ci.yml` |

`IMPLEMENTIERT` Backend-Pakete mit Architekturwirkung (`backend/composer.json`): Doctrine ORM 2 + Migrations, `lexik/jwt-authentication-bundle`, `gesdinet/jwt-refresh-token-bundle`, `nelmio/cors-bundle`, `symfony/rate-limiter`, `symfony/mailer` (+ Amazon-Transport), `symfony/http-client`, `spomky-labs/otphp` (TOTP), `dompdf/dompdf`, `endroid/qr-code`, `mikehaertl/php-pdftk`.

`ENTSCHIEDEN` (#367) Alle Symfony-Pakete stehen einheitlich auf 7.4 LTS. `conflict` in `backend/composer.json` verhindert, dass einzelne Pakete auf 8 springen; der Wechsel auf 8 geschieht für alle zusammen.

`IMPLEMENTIERT` Die Endpunkte sind attributbasierte Controller (`#[Route('/api/…')]`, `backend/config/routes.yaml`). API Platform war ungenutzt und ist entfernt (#504). `ENTSCHIEDEN` (`AGENTS.md`): keine API-Platform-Ressourcen.

## Verzeichnisstruktur (Auszug)

```text
backend/
  src/Controller/      HTTP-Endpunkte (121 Dateien, flach; Unterordner Public/)
  src/Service/         Fachlogik, nach Bereichen: Grossanlass/, Auth/, Accounting/, Display/, Media/, Mail/, Admin/, Security/, Demo/ …
  src/Entity/          Doctrine-Entities (160), Attribute-Mapping
  src/Repository/      24 Repositories (nicht alle Entities haben eines)
  src/Security/        UserProvider, UserChecker, LoginSuccessHandler, Voter/SupplierCompanyVoter
  src/EventSubscriber/ Admin-MFA-Guard, Security-Header, Rate-Limit, JWT-Sitzung, GA-Gates
  src/Command/         Konsolen-Commands (Demo, Bootstrap, Retention, Import/Export)
  src/Enum/            AuthMethod
  migrations/          Doctrine-Migrationen (Namensschema VersionYYYYMMDDHHMMSS)
  config/packages/     security.yaml, doctrine.yaml, lexik_jwt…, gesdinet…, nelmio_cors.yaml, mailer.yaml
  tests/               PHPUnit (Command, Controller, Entity, Service, Security, Integration, Wiring …)
frontend/
  src/api/             Axios-Module je Fachbereich, zentral apiClient.ts
  src/router/index.ts  Gesamte Routen und globaler beforeEach-Guard
  src/stores/          Pinia-Stores (auth, permissions, toast, confirm, stepUp, businessClock …)
  src/composables/     Wiederverwendbare Logik (use*)
  src/components/      Nach Bereich; form/base (E*-Basiskomponenten), layout, common
  src/views/           Seiten nach Bereich (grossanlass/, supplier/, devices/, profile/ …)
  src/locales/         i18n-JSON (de, Varianten, en, fr …)
  e2e/                 Playwright
docker/nginx/          lokaler Proxy
deploy/                Server-Overrides und Update-Skripte
docs/                  historische Entwickler-Doku
knowledge/             Wissensbasis (diese Struktur)
```

## Laufzeit lokal (`docker-compose.yml`)

| Service | Port | Rolle |
| --- | --- | --- |
| `db` | intern | PostgreSQL 16, DB `mvdb` |
| `backend` | intern (9000) | PHP-FPM, mehrere Anfragen gleichzeitig (`backend/docker/fpm/zz-ematchef.conf`); Entrypoint (`backend/docker-entrypoint.sh`): auf DB warten → `composer install` → `doctrine:migrations:migrate` → JWT-Keypair erzeugen |
| `backend-web` | 8081 | nginx vor PHP-FPM (`docker/nginx/backend.conf`): Dateien aus `backend/public` direkt, alles andere an `index.php` |
| `frontend` | 5173 | `npm run dev` (Vite) |
| `nginx` | 80 | `*.ematchef.test`: `/api` und `/media` → backend-web, alles andere → frontend |
| `adminer` | 8082 | DB-Werkzeug |

`ENTSCHIEDEN` (`AGENTS.md`): Befehle und Tests im vorhandenen Docker-Setup ausführen, kein paralleler lokaler PHP-/Node-/DB-Stack.

`IMPLEMENTIERT` Server (Dev, Staging, Prod): dieselben Dienste `db`, `backend`, `backend-web` aus `docker-compose.yml` plus serverlokaler Override (`deploy/docker-compose.override.*.example.yml`). Caddy auf dem Host → `127.0.0.1` → `backend-web` → `backend` (PHP-FPM). Deployment und Prüfung: `deploy/prod-update.sh`; einmalige Umstellung je Umgebung und Rückweg: `deploy/SERVER-UPDATE.md`. Der eingebaute PHP-Server (`php -S`, `public/router.php`) dient nur noch `scripts/e2e-ga-logistics.sh` und dem Rückweg. Das Backend läuft als `HOST_UID`/`HOST_GID` (1000) aus der `.env`; `deploy/prod-update.sh` bricht bei `HOST_UID=0` vor dem Stopp ab und prüft nach dem Start den Inhalt von `/api/health`.

## Hosts und Kommunikation

```text
Browser (SPA, Origin app.*) ──HTTPS/JSON, Cookies──► /api/* (Symfony) ──Doctrine──► PostgreSQL
        │                                               │
        └─ gleiche SPA, host-spezifisches Routing:      ├─ Mailer (SES/SMTP via MAILER_DSN)
           qr.* (QR-Auflösung /i/…)                     ├─ OAuth-Login: Google, MiData (Hitobito); Gmail/Outlook (GA-Postfach)
           devices.* (Lager-Geräte-UI)                  ├─ Turnstile (Registrierung/Join)
           display.* (Infoscreen-Kiosk)                 └─ Dateien: var/uploads (MediaStorageService)
```

- `IMPLEMENTIERT` Eine einzige SPA bedient alle Hosts; der Router verzweigt per Host (`isDisplayHost()`, `applyQrHostRedirects`, `applyDevicesHostRouting` am Anfang von `router.beforeEach`, `frontend/src/router/index.ts`).
- `IMPLEMENTIERT` Cookies (`BEARER`, Refresh) gelten über `AUTH_COOKIE_DOMAIN` (lokal `.ematchef.test`) für alle Subdomains (`backend/config/packages/lexik_jwt_authentication.yaml`).
- `IMPLEMENTIERT` CORS per Regex aus `CORS_ALLOW_ORIGIN` für `^/api` und `^/media` (`backend/config/packages/nelmio_cors.yaml`).
- `IMPLEMENTIERT` Kein Message-Bus/Queue: keine `symfony/messenger`-Abhängigkeit; periodische Aufgaben sind Konsolen-Commands (`backend/src/Command/`, z. B. `MediaRetentionCommand`, `DisplayDeviceExpiryRemindersCommand`), per Host-Cron eingeplant mit `deploy/scheduled-jobs.sh` ([08](./08_Datenhaltung.md)).

## URL-Schema der App

- `IMPLEMENTIERT` Pfade unter `app.ematchef.ch/{departmentId}/…`: Grossanlass unter `/ga/…`, normales Department unter `/dep/…` (`frontend/src/router/index.ts`).
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-26) Alles für das normale Department liegt unter `/dep/…` (umgesetzt, Router, Links, Tests; Task im [Arbeitsvorrat](../06_development/03_Architektur-Arbeitsvorrat.md)).

## Qualitätssicherung (`.github/workflows/ci.yml`)

- Frontend: ESLint, Vitest (`npm test`), `npm run build` (inkl. `vue-tsc`).
- Backend: `composer validate`, Migration gegen Test-DB, PHPUnit (`--fail-on-skipped`), PHPStan (`backend/phpstan.neon`).
- E2E: Playwright-Smoke (`frontend/e2e/`).
- Weitere Workflows: Deploy je Umgebung (develop/staging/prod), CodeQL, Locale-Check (`scripts/check-locales.sh`).

## Offen

- Keine. Betrieb und Ausbaustufen: [09](./09_Betrieb-und-Skalierung.md).
