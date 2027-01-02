# Server: aktuellen Stand holen, Cache, Start

Für den **API-Server** (z. B. Hetzner), Projektverzeichnis z. B. `/opt/ematchef/prod`.

## Branch- und Domain-Zuordnung

- `develop` → Entwicklung (`app.dev.ematchef.ch`, `qr.dev.ematchef.ch`, `devices.dev.ematchef.ch`, API `api.dev.ematchef.ch`)
- `staging` → Release-Kandidat (`app.staging.ematchef.ch`, `qr.staging.ematchef.ch`, `devices.staging.ematchef.ch`, API `api.staging.ematchef.ch`)
- `prod` → Produktion (`ematchef.ch` Marketing/Hostpoint, `app.ematchef.ch`, `qr.ematchef.ch`, `devices.ematchef.ch`, API `api.ematchef.ch`)

Empfohlene Verzeichnisse:

- `/opt/ematchef/prod` (Branch `prod`, eigener Droplet oder Pfad)
- `/opt/ematchef/develop` (Branch `develop`, Develop-Droplet)
- `/opt/ematchef/staging` (Branch `staging`, **derselbe** Develop-Droplet, eigener Ordner + Compose `ematchef-staging`)

**Git auf dem Droplet:** Per SSH einloggen, ins Repo-Verzeichnis wechseln, dort die Befehle unten ausführen (die IDE führt kein Git auf deinem Server aus).

```bash
ssh BENUTZER@DROPLET_HOST_ODER_IP
cd /opt/ematchef/prod   # anpassen, falls dein Pfad anders ist
```

### Schnell: ein Skript statt vieler Zeilen

Im Repo liegt **`deploy/prod-update.sh`**: holt den konfigurierten Ziel-Branch (Standard `origin/prod`, per `EMATCHEF_GIT_BRANCH` ueberschreibbar) und startet **`db` + `backend` + `backend-web`**.

Ablauf: Override prüfen → Backend-Image bauen → DB-Backup → Backend stoppen und neu anlegen (Composer, Migrationen) → Prod-Cache → `/api/health` über `backend-web` prüfen → ersetzte Backend-Images dieses Projekts und seit 48 Stunden ungenutzten Docker-Build-Cache löschen. Scheitert einer der ersten drei Schritte, wurde nichts gestoppt. Bleibt `/api/health` rot, endet das Skript mit Logs und Exit-Code 1. Der Image-Bau nutzt den Docker-Cache; nur nach Änderungen an `backend/Dockerfile`, `composer.lock` oder am Basis-Image dauert er mehrere Minuten.

Beispiel Produktion:

```bash
cd /opt/ematchef/prod
chmod +x deploy/prod-update.sh
EMATCHEF_PROD_ROOT=/opt/ematchef/prod ./deploy/prod-update.sh reset
```

Beispiel Entwicklung (`develop` -> `dev.ematchef.ch`):

```bash
cd /opt/ematchef/develop
chmod +x deploy/prod-update.sh
EMATCHEF_PROD_ROOT=/opt/ematchef/develop \
EMATCHEF_GIT_BRANCH=develop \
COMPOSE_PROJECT_NAME=ematchef-develop \
./deploy/prod-update.sh reset
```

Beispiel Staging (`staging` → `api-staging.ematchef.ch`, gleicher Develop-Droplet):

```bash
cd /opt/ematchef/staging
chmod +x deploy/prod-update.sh
EMATCHEF_PROD_ROOT=/opt/ematchef/staging \
EMATCHEF_GIT_BRANCH=staging \
COMPOSE_PROJECT_NAME=ematchef-staging \
./deploy/prod-update.sh reset
```

### DB-Backup vor jedem Deployment

`deploy/prod-update.sh` sichert die Datenbank **vor** dem Neustart des Backends (dort laufen die Migrationen). Das gilt für alle Modi (`reset`, `pull`, `up`), also für CD Develop, CD Staging und CD Prod.

- **Ablage:** `~/ematchef-backups/<COMPOSE_PROJECT_NAME>-<UTC-Zeitstempel>-<Commit>.dump` (Home des Deploy-Users, z. B. `ematchef-develop-20261209T060000Z-f85586f.dump`). Format `pg_dump -Fc`. Der Commit ist der Stand, der gerade deployt wird; der Dump enthält die DB **vor** dessen Migrationen. Ordner `700`, Dateien `600` (Personendaten).
- **Prüfung:** Dump muss grösser als 0 Byte sein und `pg_restore --list` bestehen. Sonst bricht das Deployment ab, bevor das Backend neu startet. Ein unlesbarer Dump bleibt als `….dump.partial` zur Analyse liegen.
- **Log:** Pfad und Grösse stehen im Deployment-Log (`==> DB-Backup OK: …`).
- **Aufbewahrung:** pro Umgebung die letzten 10 automatischen Dumps (`EMATCHEF_BACKUP_KEEP`, Ordner per `EMATCHEF_BACKUP_DIR`). Gelöscht werden nur Dateien mit genau diesem Namensmuster; manuelle Backups mit anderem Namen bleiben.
- **Erstinstallation:** Gibt es noch kein Volume `<COMPOSE_PROJECT_NAME>_postgres_data`, wird die Sicherung mit Hinweis übersprungen. Ist das Volume da, die DB aber gestoppt, startet das Skript die DB und sichert trotzdem.
- **Grenzen:** Diese Dumps enthalten nur die Datenbank und liegen auf demselben Server; es gibt keine Platzprüfung. Das tägliche Backup an externe Orte samt Uploads und Schlüsseln beschreibt [BACKUP.md](BACKUP.md).

**Wiederherstellen** (Beispiel develop; zuerst in eine Hilfs-DB, dann prüfen):

```bash
cd /opt/ematchef/develop
F=~/ematchef-backups/ematchef-develop-…dump        # gewünschten Dump wählen
docker compose -p ematchef-develop exec -T db createdb -U mvuser restore_check
docker compose -p ematchef-develop exec -T db pg_restore -U mvuser -d restore_check --no-owner < "$F"
# Prüfen (Backend gegen Hilfs-DB):
docker compose -p ematchef-develop exec -T \
  -e DATABASE_URL="postgresql://mvuser:${POSTGRES_PASSWORD}@db:5432/restore_check?serverVersion=16&charset=utf8" \
  backend php bin/console app:integrity:check --env=prod
docker compose -p ematchef-develop exec -T db dropdb -U mvuser restore_check
```

Echte Rücksicherung der Umgebungs-DB (überschreibt Daten — nur bewusst): Backend stoppen, dann
`docker compose -p <projekt> exec -T db pg_restore -U mvuser -d mvdb --clean --if-exists --no-owner < "$F"`,
danach den zum Dump passenden Code-Stand deployen (sonst laufen neuere Migrationen erneut darüber).

**Develop-API / CORS:** Wenn der Browser von `https://app-dev.ematchef.ch` oder `https://devices-dev.ematchef.ch` aus `https://api-dev.ematchef.ch` blockiert („No Access-Control-Allow-Origin“), muss auf dem Develop-Server `CORS_ALLOW_ORIGIN` alle genutzten Frontends erlauben (siehe `deploy/CROSS-SUBDOMAIN-LOGIN.md`, `deploy/develop-droplet.env.example` und optional `deploy/docker-compose.override.develop.example.yml`).

**Staging-API / CORS:** analog mit `deploy/staging-droplet.env.example` und `deploy/docker-compose.override.staging.example.yml` (Backend-Host-Port z. B. `127.0.0.1:8082`, nicht derselbe Port wie develop).

### Einmalig: Geheimnisse & URLs (überleben `git reset --hard`)

`./deploy/prod-update.sh reset` macht **`git fetch` + `git reset --hard`** auf den Server-Klon. **Nur Dateien, die Git trackt**, werden dabei wieder exakt wie auf GitHub — lokale Änderungen daran sind weg.

**Bleibt in der Regel erhalten** (liegt nicht im Repo bzw. ist gitignored):

| Ort | Zweck |
|-----|--------|
| **Repo-Root `.env`** | Compose-Substitution (`JWT_PASSPHRASE`, `CORS_*`, `APP_*`, …); `init-prod-env.sh` legt sie für Prod an |
| **`docker-compose.override.yml`** im Repo-Root | Prod-Konfiguration (siehe `deploy/docker-compose.override.prod.example.yml`) |
| **`backend/.env.local`** | Symfony-Secrets (Mailer, Turnstile, …); **nicht** versioniert |
| **`config/jwt/*.pem`** unter `backend/` | Lexik-JWT-Schlüssel (gitignored); `--skip-if-exists` im Entrypoint |

**Wird bei jedem Reset überschrieben**, wenn du es nur auf dem Server geändert hast:

| Ort | Konsequenz |
|-----|----------------|
| **`docker-compose.yml`** (getrackt) | u. a. Default-CORS/JWT — deshalb Droplet-Werte in **`.env`** / **Override** |
| **`backend/.env`** (getrackt!) | Server-Anpassungen hier sind **falsch** — Geheimnisse in **`.env.local`** oder Compose-Env |

**JWT:** Die **Passphrase** muss zu den **bestehenden PEM-Dateien** passen. Nach Reset auf einen Default in Compose ohne passende Keys → Login bricht; Lösung: stabile `JWT_PASSPHRASE` in der **Root-`.env`** (Develop) bzw. in der **Prod-`.env`** setzen, die zum Keypair auf dem Volume passt — oder Keys neu erzeugen (bestehende Tokens ungültig). **Automatisch (nur nicht-Prod empfohlen):** `bash deploy/regenerate-droplet-jwt.sh --yes` im Repo-Root (siehe Skriptkopf; auf **Produktion** alle Nutzer ausloggen).

**Mailer:** In **Produktion** kommt `MAILER_DSN` (und ggf. `MAILER_FROM`) aus der **Server-`.env`** und dem **Override** (`docker-compose.override.prod.example.yml`). Wenn du es nur in einer **getrackten** Datei hattest, war es nach Deploy weg — dauerhaft in **`.env`** (und bei Bedarf `docker-compose.override.yml`) pflegen.

**Develop-Droplet:** Vorlage kopieren und ausfüllen:

```bash
cd /opt/ematchef/develop
cp deploy/docker-compose.override.develop.example.yml docker-compose.override.yml
cp deploy/develop-droplet.env.example .env
nano .env   # Domains, CORS, JWT_PASSPHRASE, optional Turnstile/Mailer
chmod 600 .env
EMATCHEF_PROD_ROOT=/opt/ematchef/develop EMATCHEF_GIT_BRANCH=develop COMPOSE_PROJECT_NAME=ematchef-develop ./deploy/prod-update.sh up
```

**Host-Port (Override):** Den Port veröffentlicht der Dienst `backend-web` (nginx), nicht `backend` (PHP-FPM, nur im Compose-Netz). `docker-compose.yml` mappt `8081:8081`; die Override-Vorlagen ersetzen das mit `ports: !override` durch `127.0.0.1:8081:8081` (develop, prod) bzw. `127.0.0.1:8082:8081` (staging). Ohne `!override` gäbe es zwei Bindings auf demselben Host-Port (`address already in use`); `!reset` leert `ports` komplett. `prod-update.sh` bricht ab, bevor es etwas stoppt, wenn der Override nicht passt. Prüfen:

```bash
docker compose -p ematchef-develop port backend-web 8081
# Erwartung: 127.0.0.1:8081
```

**Staging auf dem Develop-Droplet** (eigener Ordner `/opt/ematchef/staging`, Compose `ematchef-staging`, Host-Port z. B. `8082`):

```bash
mkdir -p /opt/ematchef && cd /opt/ematchef
git clone git@github.com:eMatChef/eMatChef1.git staging
cd staging
git fetch origin staging && git checkout staging
git config --global --add safe.directory /opt/ematchef/staging
cp deploy/docker-compose.override.staging.example.yml docker-compose.override.yml
cp deploy/staging-droplet.env.example .env
nano .env   # Domains, CORS, JWT_PASSPHRASE, optional MAILER_*
chmod 600 .env
# Nginx: api-staging.ematchef.ch → 127.0.0.1:8082 + TLS (nicht denselben Port wie api-dev)
EMATCHEF_PROD_ROOT=/opt/ematchef/staging \
EMATCHEF_GIT_BRANCH=staging \
COMPOSE_PROJECT_NAME=ematchef-staging \
./deploy/prod-update.sh up
```

### Staging: Ops-Checkliste (Cloudflare / Hostpoint / Hetzner / AWS / GitHub)

1. **Cloudflare DNS:** alle Staging-Hosts → Develop-Droplet ([docs/APP-ON-DROPLET.md](../docs/APP-ON-DROPLET.md)).
2. **Caddy:** App-SPA aus `STAGING_APP_WEBROOT` ausliefern.
3. **Hetzner:** Schritte oben (Ordner, Port ≠ develop, Nginx).
4. **AWS SES:** nichts Neues — Domain bereits verifiziert; `MAILER_DSN` in Staging-`.env` übernehmen.
5. **Turnstile:** Staging-Hosts im Widget erlauben (Cloudflare).
6. **GitHub:** Branch `staging` + Protection (`CI ok`); Secrets `STAGING_DEPLOY_PATH`, `STAGING_APP_WEBROOT` (optional `STAGING_SSH_*`).
7. Ersten Deploy: CD Staging + Deploy Frontend Staging (Droplet), dann im Browser anmelden.

**Prod-Droplet** (Reihenfolge wie in den Kommentaren der Beispieldateien):

```bash
cd /opt/ematchef/prod
cp deploy/docker-compose.override.prod.example.yml docker-compose.override.yml
bash deploy/init-prod-env.sh    # erzeugt .env mit DB-App-JWT-Geheimnissen, sofern noch keine .env
nano .env                       # MAILER_DSN, TURNSTILE_SECRET_KEY, …
chmod 600 .env
EMATCHEF_PROD_ROOT=/opt/ematchef/prod ./deploy/prod-update.sh reset
```

Migration ausführen
```bash
docker compose -p ematchef-prod exec backend php bin/console doctrine:migrations:migrate --no-interaction
docker compose -p ematchef-prod exec backend php bin/console doctrine:migrations:status
```

`docker compose down -v` (Datenbank leeren) ist **nur** nötig bei kaputtem DB-Stand oder Erstinstallation – **nicht** bei jedem normalen Update.

## Umstellung auf PHP-FPM (einmalig je Umgebung)

Bis zu dieser Umstellung lief das Backend mit `php -S` und veröffentlichte den Host-Port selbst. Neu liefert `backend` nur PHP-FPM, und `backend-web` (nginx) hält den Port. `docker-compose.override.yml` liegt nur auf dem Server und muss deshalb **pro Umgebung einmal von Hand** angepasst werden. Caddy bleibt unverändert.

**Reihenfolge:** Der neue Override passt nicht zum alten Code und der alte nicht zum neuen. Darum vorbereiten, mergen, dann tauschen.

1. **Vor dem Merge** auf dem Server (Beispiel develop) den neuen Override daneben anlegen, den aktiven nicht ändern:

   ```bash
   cd /opt/ematchef/develop
   cp -p docker-compose.override.yml docker-compose.override.vor-fpm.yml
   cp -p docker-compose.override.yml docker-compose.override.fpm.yml
   nano docker-compose.override.fpm.yml
   ```

   In der Kopie beim Dienst `backend` den Block `ports: !override` samt Portzeile löschen und unter `services:` ergänzen (staging: `127.0.0.1:8082:8081`):

   ```yaml
     backend-web:
       ports: !override
         - "127.0.0.1:8081:8081"
       restart: unless-stopped
       security_opt:
         - no-new-privileges:true
   ```

   Develop und Staging teilen sich einen Server: dort beim `backend` unter `environment:` zusätzlich `EMATCHEF_FPM_MAX_CHILDREN: "4"`.
   **Benutzer prüfen:** PHP-FPM bearbeitet Anfragen nie als root. In der `.env` müssen `HOST_UID=1000` und `HOST_GID=1000` stehen, und `backend/` muss diesem Benutzer gehören (`chown -R 1000:1000 backend`). Sonst kann PHP `.env.local` und die JWT-Schlüssel nicht lesen, und jede Anfrage scheitert. `prod-update.sh` bricht bei `HOST_UID=0` vor dem Stopp ab.
2. **Mergen.** Das automatische Deployment holt den neuen Code und bricht mit «passt nicht zu PHP-FPM» ab. Das ist erwartet: Die alten Container laufen weiter (`php -S` mit `public/router.php`).
3. **Gleich danach** tauschen und deployen:

   ```bash
   cd /opt/ematchef/develop
   cp -p docker-compose.override.fpm.yml docker-compose.override.yml
   EMATCHEF_PROD_ROOT=/opt/ematchef/develop EMATCHEF_GIT_BRANCH=develop COMPOSE_PROJECT_NAME=ematchef-develop \
     ./deploy/prod-update.sh up
   ```

   Der erste Image-Bau dauert mehrere Minuten, das alte Backend läuft dabei weiter. Develop zieht sonst stündlich selbst nach. **Staging und Prod nicht:** CD Staging überspringt einen Stand, der schon auf dem Server liegt; dort ist der Aufruf Pflicht.
4. **Prüfen:** `docker compose -p <projekt> ps` zeigt `backend` und `backend-web` als `healthy`, `curl -s http://127.0.0.1:8081/api/health` liefert `{"status":"ok"}`, und ein neuer Login zeigt im Sicherheitsprotokoll die eigene öffentliche IP.

Zwischen 2 und 3 liegt neuer Code unter den alten Containern, ohne dass Migrationen laufen. Die Umstellung deshalb allein mergen und Schritt 3 nicht liegen lassen.

**PHP-Prozesse einstellen** (Repo-Root-`.env` oder Override, danach `prod-update.sh up`):

| Variable | Standard | Bedeutung |
| --- | --- | --- |
| `EMATCHEF_FPM_MAX_CHILDREN` | 8 (Vorlagen develop/staging: 4) | gleichzeitige Anfragen; je Prozess bis 128 MB RAM |
| `EMATCHEF_FPM_MAX_REQUESTS` | 500 | Anfragen, nach denen ein Prozess ersetzt wird |
| `EMATCHEF_FPM_REQUEST_TIMEOUT` | 300 | Sekunden, nach denen eine Anfrage abgebrochen wird (nginx wartet 305 s) |

Auslastung ansehen (nur im Container erreichbar): `docker compose -p <projekt> exec backend sh -c 'SCRIPT_NAME=/fpm-status SCRIPT_FILENAME=/fpm-status REQUEST_METHOD=GET cgi-fcgi -bind -connect 127.0.0.1:9001'`. Steigt `max children reached`, reichen die Prozesse nicht.

**Rückweg auf `php -S`:** Die Datenbank ist nicht betroffen, das neue Image kann bleiben (es enthält die PHP-CLI, `php -S` läuft darin).

1. Umstellung auf dem Branch der Umgebung per Revert zurücknehmen. Das automatische Deployment scheitert dann am neuen Override; die Container laufen weiter.
2. Auf dem Server den alten Override einsetzen, den Port freigeben (`backend-web` ist im alten Compose unbekannt) und deployen:

   ```bash
   cd /opt/ematchef/develop
   cp -p docker-compose.override.vor-fpm.yml docker-compose.override.yml
   docker rm -f ematchef-develop-backend-web-1
   EMATCHEF_PROD_ROOT=/opt/ematchef/develop EMATCHEF_GIT_BRANCH=develop COMPOSE_PROJECT_NAME=ematchef-develop \
     ./deploy/prod-update.sh reset
   ```

## 1. Standard: Dienst stoppen → Pull → durchstarten

Container sauber beenden, Repo aktualisieren, `db`, `backend` und `backend-web` starten. Empfohlen ist `deploy/prod-update.sh` (baut vor dem Stopp und prüft danach). Von Hand:

```bash
cd /opt/ematchef/prod
docker compose -p ematchef-prod down
git pull
docker compose -p ematchef-prod up -d --build db backend backend-web
```

Anschließend Symfony-Prod-Cache (Abschnitt 3) nicht vergessen.

**Hinweis:** `down` **ohne** `-v` lässt die PostgreSQL-Daten auf dem Volume bestehen. Nur bei bewusstem Reset der Datenbank: `docker compose -p ematchef-prod down -v` (siehe `deploy/docker-compose.override.prod.example.yml`).

### DB healthy, Migrationen, kein „Hängen“

- **Reihenfolge:** `docker compose … up -d db` abwarten, bis `docker compose … ps` bei `db` **healthy** zeigt (oder Logs ohne Crash), danach `backend` starten — oder beides in einem Befehl: Compose startet `backend` erst, wenn die DB den Healthcheck besteht.
- **Entrypoint:** `backend/docker-entrypoint.sh` ruft vor `composer`/`migrate` **`php docker/wait-for-db.php`** auf (PDO `SELECT 1`, mehrere Versuche). So laufen Migrationen nicht gegen eine noch nicht bereite Postgres-Instanz.
- **Sehr langsames Droplet:** optional `WAIT_FOR_DB_ATTEMPTS=120` `WAIT_FOR_DB_SLEEP=3` in der `backend`-`environment`-Sektion der Compose-Override-Datei setzen.
- **`composer install` dauert lange:** im Entrypoint ist `COMPOSER_PROCESS_TIMEOUT` standardmäßig **1800** Sekunden — bei extrem langsamer Anbindung ggf. erhöhen.
- **Container `db` mit Exit `137`:** oft **OOM** (zu wenig RAM). Prüfen: `free -h`, Swap, `dmesg | tail -30` nach „Out of memory“. Ohne genug RAM/Swap kann Postgres gekillt werden — dann bleibt der Backend-Start beim Warten oder bei Migrationen hängen bzw. scheitern.

### Alternative ohne `down`

Wenn die Container weiterlaufen dürfen und nur Code/Image aktualisiert werden soll:

```bash
cd /opt/ematchef/prod
git pull
docker compose -p ematchef-prod up -d db backend backend-web
```

Bei HTTPS-Clone ggf. Personal Access Token oder SSH-Deploy-Key nutzen.

### Wenn `git pull` wegen `frontend/.env.production` abbricht

Diese Datei ist im Repo versioniert; **lokale Anpassungen auf dem Server** (z. B. Turnstile-Key) blockieren den Merge. Vor dem Pull wegstellen und danach wiederherstellen:

```bash
cd /opt/ematchef/prod
git stash push -m "prod frontend env" -- frontend/.env.production
git pull
git stash pop
```

Bei Konflikten nach `stash pop`: Datei manuell mergen oder deine Produktionswerte aus dem Stash wieder eintragen. Anschließend Deploy wie in Abschnitt 1 (`down` / `up -d` …), falls noch nicht erledigt.

**Alternative:** Kopie sichern, Pull mit Zurücksetzen der Datei, dann Werte aus der Kopie zurücksetzen:

```bash
cp frontend/.env.production /root/frontend.env.production.bak
git checkout -- frontend/.env.production
git pull
# Bei Bedarf: diff zur Backup-Datei und fehlende Keys wieder einfügen
```

Logs Auslessen
```bash
docker compose -p ematchef-prod logs backend --tail 200
```
## 2. Nur neu starten (ohne Rebuild)

Wenn sich am **Backend-Dockerfile** nichts geändert hat:

```bash
docker compose -p ematchef-prod up -d db backend backend-web
```

## 2a. Schritt 1: Security-Basics prüfen (Prod)

Nach dem Start einmal kurz verifizieren:

```bash
cd /opt/ematchef/prod

# Effektive Compose-Konfiguration (APP_ENV/APP_DEBUG, Port-Bindings)
docker compose -p ematchef-prod config | rg "APP_ENV|APP_DEBUG|MAILER_DSN|MAILER_FROM|127.0.0.1:8081|8081:8081"

# Laufende Container/Port-Mappings
docker compose -p ematchef-prod ps

# Offene Host-Ports (sollte 8081 NICHT als 0.0.0.0 zeigen)
ss -tulpen | rg ":80|:443|:8081|:9000|:5432"

# Runtime-Check im Backend-Container
docker compose -p ematchef-prod exec backend env | rg "^APP_ENV=|^APP_DEBUG=|^MAILER_DSN=|^MAILER_FROM="
```

Soll-Zustand:
- `APP_ENV=prod` und `APP_DEBUG=0`
- `backend-web` nur lokal veröffentlicht (`127.0.0.1:8081:8081`), `backend` (9000) gar nicht
- Kein öffentlicher Postgres-Port auf dem Host

## 3. Symfony-Prod-Cache leeren und aufwärmen

Nach Code- oder Config-Änderungen am Backend:

```bash
docker compose -p ematchef-prod exec backend rm -rf /var/www/html/var/cache/prod
docker compose -p ematchef-prod exec backend php bin/console cache:warmup --env=prod
```

Alternativ einzeilig:

```bash
docker compose -p ematchef-prod exec backend php bin/console cache:clear --env=prod
```

## 3a. E-Mail (Prod, MAILER_DSN)

Ausführliche Schritt-für-Schritt-Anleitung (SES, Cloudflare DNS, IAM, Prod-Test): **[docs/mail/README.md](../docs/mail/README.md)**.

**Transport im Backend:** Ausschliesslich **`MAILER_DSN` aus der Umgebung** (HTTPS-API, z. B. `ses+api://…`). Wenn `MAILER_DSN` leer ist oder `null://…` bleibt, **ist kein Versand moeglich** (Registrierung/Passwort-Reset schlagen fehl) — es gibt keinen SMTP-Fallback in `mail_outbound.json` und keinen lokalen Datei-Spool mehr.

**`mail_outbound.json` (optional, `var/app/`):** betrifft nur **Absender-Anzeige** (From-Name/Adresse in der App) und ggf. **Reply-To (Fallback)**, **nicht** den Transport. Vorrang hat weiterhin `MAILER_REPLY_TO` in der **Server-Env** (siehe unten). Der PHP-Prozess im `backend` läuft als `HOST_UID` / `HOST_GID` (Compose-Standard oft **1000:1000**). Schreibt das Host-Repo (z. B. per `root`) nach `git pull` als **`root`**, kann **`Permission denied` bei `var/app/mail_outbound.json`** erscheinen. Auf dem **Host** im Klon, UID/GID an eure `HOST_*` in `.env` bzw. Compose anpassen:

`sudo chown -R 1000:1000 backend/var` (oder: `id -u` / `id -g` statt 1000, so wie der `backend`‑Container tatsächlich startet) — danach Speichern in den E‑Mail-Einstellungen erneut testen; **nicht** dauerhaft 777 nötig.

**`.env` auf dem Server** (Compose/Override lädt die Variablen fürs `backend`; siehe `deploy/docker-compose.override.prod.example.yml` + `deploy/docker-compose.prod.env.example`):

- `MAILER_DSN` — z. B. `ses+api://ACCESS_KEY:SECRET@default?region=eu-central-1` (HTTPS-API; umgeht typische VPS-SMTP-Sperren).
- `MAILER_FROM` — sichtbare Absenderadresse, z. B. `noreply@ematchef.ch` (muss zur verifizierten Absender-Domain passen).
- `MAILER_REPLY_TO` — optional: **Antwort-Adresse** (Reply-To), z. B. `support@ematchef.ch` (Vorrang vor `reply_to_address` in `mail_outbound.json`).

**Wichtig (Pitfall bei Deployments / Docker):** Wird `MAILER_DSN` in der **Container-Umgebung** noch auf `null://null` gesetzt, gewinnt das **gegen** `backend/.env` / `backend/.env.local` (Prozess-Env > Dotenv-Dateien). Dann muss der Container/Service so neu erstellt werden, dass `MAILER_DSN` wirklich gesetzt ist.

### MAILER_DSN (HTTPS-API, empfohlen z. B. bei DigitalOcean / blockiertem SMTP 587)

Das Backend versendet ueber **Symfony Mailer** mit **`MAILER_DSN`** (HTTPS-API). Versand laeuft ueber **HTTPS** — **kein** ausgehendes TCP zu SMTP-Port 587 noetig.

1. Absender-Domain verifizieren (SPF/DKIM in Cloudflare/ DNS).
2. API-Zugangsdaten fuer den Mail-Provider erzeugen (Versand-Berechtigung).
3. **Server-`.env` / Compose-`environment`** fürs `backend`:

   ```env
   MAILER_FROM="noreply@ematchef.ch"
   MAILER_DSN="ses+api://ACCESS_KEY:SECRET@default?region=eu-central-1"
   ```

   Zugangsdaten **URL-encoden**, falls Sonderzeichen in der URL stoeren (`:`, `@`, …).

4. **Backend neu starten**, danach **`cache:clear --env=prod`** (Abschnitt 3).
5. **Test im Container:** `docker compose -p ematchef-prod exec backend php bin/console mailer:test deine@mail.de --env=prod`  
   Oder in der App: Superadmin → E-Mail → Testmail.

Nach jeder Änderung an **Mail-Env** (`MAILER_DSN`, ggf. `MAILER_FROM`/`MAILER_REPLY_TO`) oder outbounds JSON: **`cache:clear --env=prod`** (Abschnitt 3) bzw. Backend neu starten. **API-Check:** `GET /api/mail/settings` — `mailer_transport_mode` ist typischerweise **`env`**; wenn `MAILER_DSN` fehlt, **`env_missing`**. Testmail: Superadmin → E-Mail → Einstellungen, oder `POST /api/mail/test-send` mit `{"to":"…"}` (Superadmin / JWT je nach eurem Setup).

**Versandprotokoll:** Superadmin → E-Mail → Log (Tabelle `log_system_mail`, Suche nach Mail-ID) — protokolliert alle Versuche inkl. Registrierung, Passwort-Reset und fehlgeschlagene Sends.

### Testmail / Log: typische Fehlerbilder

Der Versand laeuft **nicht** über klassisches SMTP vom VPS, sondern per **HTTPS** (siehe `MAILER_DSN`). Wenn Mails fehlschlagen, lohnt sich fast immer zuerst:

- Provider-Dashboard (wurde die Mail angenommen? Bounce/Block?)
- **API-Key** gueltig und Versand-Berechtigung aktiv
- **From/Domain** verifiziert und entspricht `MAILER_FROM` / App-Absender-Einstellungen
- **`MAILER_DSN` wirklich gesetzt** (Pitfall: `MAILER_DSN=null://null` in Container-Env ueberstimmt Dotenv) und danach **`cache:clear --env=prod`**

Falls es am Provider liegt: ausgehendes **HTTPS (443)** vom Server pruefen.

## 3b. Hostpoint: Frontend bauen und per FTP hochladen (prod + staging + dev)

**Richtung:** Marketing/Landing bleibt auf Hostpoint. Die **App** (häufige Änderungen) soll auf dem API-Droplet per Caddy laufen — siehe **[docs/APP-ON-DROPLET.md](../docs/APP-ON-DROPLET.md)** und Workflow `Deploy App Develop (Droplet)`.

Das **API-Backend** läuft z. B. auf dem Droplet; die Websites auf Hostpoint sind in der Regel **statische Dateien**.
Dafuer erzeugt das Repo lokal passende Ordner; du laedst **den Inhalt** dieser Ordner in die passenden **Document Roots** hoch (FTP/SFTP).

### Was du auf Hostpoint hochladen musst (nach dem Build)

Fuer Produktion:

- Script: **`scripts/build-hostpoint-deploy-prod.sh`**
- Legacy-Alias (gleiches Ergebnis): **`scripts/build-hostpoint-deploy.sh`**
- Ausgabeordner:
  - `deploy/hostpoint/prod/home/` (**ematchef.ch**)
  - `deploy/hostpoint/prod/app/` (**app.ematchef.ch**)

Develop und Staging laufen vollständig auf dem Droplet (`deploy-frontend-develop.yml`, `deploy-frontend-staging.yml`), nicht mehr auf Hostpoint.

**GitHub Actions FTP:** Secrets `FTP_PATH_MAIN_*` und `FTP_PATH_APP_*` muessen **zwei verschiedene Document Roots** sein (Hauptdomain vs. App-Subdomain). Wenn `FTP_PATH_APP_*` fehlt, auf die Hauptdomain zeigt oder in dieselbe Verzeichnisstruktur wie MAIN zeigt, wirkt die App-Seite leer oder falsch — trotz erfolgreichem Build von `prod/app`.

Produktion:

| Lokaler Ordner (nach dem Script) | Typisch ins Hostpoint-Webverzeichnis für |
|----------------------------------|-----------------------------------------|
| **`deploy/hostpoint/prod/home/`** (Inhalt inkl. Unterordner) | die **Hauptdomain** bzw. den VHost fuer **`ematchef.ch`** |
| **`deploy/hostpoint/prod/app/`** (Inhalt inkl. Unterordner) | die **Subdomain** / den VHost fuer **`app.ematchef.ch`** (und **`qr.ematchef.ch`**, **`devices.ematchef.ch`** — gleicher Document Root auf Hostpoint) |

**API (Droplet):** `CORS_ALLOW_ORIGIN` auf Prod, Staging und Develop um die jeweiligen `devices-*.ematchef.ch` erweitern (siehe `deploy/docker-compose.override.*.example.yml`), dann Backend neu starten.

Dazu zählt jeweils **`index.html`**, der Ordner **`assets/`** und die Datei **`.htaccess`** ( Apache-Routing für die SPA). Ohne **`.htaccess` funktionieren direkte URLs** (z. B. Reload auf einer App-Route) **nicht**; beim FTP prüfen, ob versteckte Dateien wirklich mit hochgeladen werden.

### Warum `home` und `app` ‚ähnlich viel‘ an Dateien sind

Beide Zielordner (`home` und `app`) stammen von **derselben** Vue-Codebase (die Scripts fuehren jeweils **zweimal** `npm run build` aus, mit leicht unterschiedlichen Umgebungswerten, u. a. fuer die QR-/App-Domain). Es gibt **kein** separates, kleines „nur Marketing“-Bundle — beide Seiten bekommen die **komplette SPA**; Besucher der Hauptdomain laden trotzdem im Wesentlichen dieselbe App-Struktur (Nutzung/Links entscheidet, was tatsächlich abgerufen wird, nicht fehlende Dateien). Eine wirklich schlankere Hauptdomain braeuchte ein **eigenes, kleines** Frontprojekt oder statische Seiten (bewusst anders im Repo gepflegt).

**Hinweis:** Ein nacktes `npm run build` in `frontend/` legt nur **`frontend/dist/`** an. Fuer den Hostpoint-Upload willst du die Build-Skripte nutzen, weil sie getrennte Ausgabeordner erzeugen und die **`.htaccess` aus `scripts/hostpoint-spa.htaccess`** an die richtige Stelle kopieren.

### Build lokal (Node.js 18+)

1. **`frontend/.env.production` prüfen** (API-URL, Domains, ggf. Turnstile) — alles, was da steht, steckt im gebauten JavaScript. Siehe `deploy/TURNSTILE.md`, wenn der Login mit Cloudflare-Widget hängt.

2. Vom **Repo-Root** aus (Beispielpfad `/opt/ematchef/prod` = oft der Server; **auf deinem PC** den Weg zu deinem Klon nehmen, z. B. `~/projekte/eMatChef`):

   ```bash
   cd /opt/ematchef/prod/frontend
   npm ci
   cd /opt/ematchef/prod
   # Produktion
   bash scripts/build-hostpoint-deploy-prod.sh
   ```

3. Anschließend pro Hostpoint-Account die genannten Ordner **vollständig hoch synchronisieren** (bestehende alte `assets/`-Builds ersetzen). Wenn du nur eins der beiden Produkte änderst, reicht **ein** Zielordner; oft werden aber beide Läufe aus dem Skript frisch gebraucht, damit QR- vs. Main-Site-Build konsistent bleibt.

Nichts davon ersetzt ein Backend-Update auf dem API-Server (Abschnitte 1–3) — **API-Änderung ohne neues Frontend** ist ok, **neues Frontend ohne API** muss in `.env.production` zur API passen, die online ist.

## 4. Kurz prüfen

```bash
docker compose -p ematchef-prod ps
curl -sI "https://api.ematchef.ch/api/public/site-pages"
```

## 5. Superadmin anlegen (erstes Setup / fehlender Admin)

Legt bei Bedarf die globale System-Organisation (`GLOBALORG001`) und ein Department an und erstellt bzw. aktualisiert den Superadmin-User.

**Interaktiv** (Passwort wird verdeckt abgefragt; `-it` nötig):

```bash
docker compose -p ematchef-prod exec -it backend php bin/console app:ensure-superadmin deine@email.de --env=prod
```

**Nicht-interaktiv** (Passwort landet ggf. in der Shell-Historie):

```bash
docker compose -p ematchef-prod exec backend php bin/console app:ensure-superadmin deine@email.de --password='…' --env=prod
```

Bei **neuer, leerer Datenbank** zuerst Migrationen ausführen, dann dieses Command:

```bash
docker compose -p ematchef-prod exec backend php bin/console doctrine:migrations:migrate --no-interaction --env=prod
```

## 6. Git per SSH (Deploy-Key, kein Passwort bei jedem `pull`)

So arbeitet der Droplet **ohne** HTTPS-Benutzername/Passwort mit GitHub:

1. **Schlüssel auf dem Server erzeugen** (nur für diesen Server, leer lassen bei „Passphrase“ wenn Skripte ohne Eingabe laufen sollen):

   ```bash
   ssh-keygen -t ed25519 -C "ematchef-api-prod" -f ~/.ssh/ematchef_deploy_ed25519 -N ""
   ```

2. **Öffentlichen Schlüssel anzeigen** und kopieren:

   ```bash
   cat ~/.ssh/ematchef_deploy_ed25519.pub
   ```

3. **Auf GitHub:** Repository → **Settings** → **Deploy keys** → **Add deploy key** → Titel z. B. `DO API prod`, Key einfügen, bei nur Lesen **Allow write access** **nicht** anhaken (reicht für `git pull` / `fetch`).

4. **SSH-Config** (`~/.ssh/config`) — ausführlich

   **Was passiert ohne Config?** Wenn du `git clone git@github.com:…` oder `git fetch` ausführst, startet der SSH-Client eine Verbindung zu **`github.com`**. Er sucht dann nach einem passenden **privaten Schlüssel** (Standard: `~/.ssh/id_rsa`, `id_ed25519`, …). Auf einem Server gibt es oft **keinen** solchen Standard-Key — oder der falsche Key wird zuerst probiert, und GitHub lehnt ab. Mit einer **Host-Sektion** in `~/.ssh/config` sagst du explizit: *Für Verbindungen zu GitHub nimm genau diesen Key.*

   **Datei:** `~/.ssh/config` (pro Benutzer, z. B. `root` oder `deploy`). Wenn die Datei noch nicht existiert, wird sie angelegt. Existiert sie schon, **hänge** die folgenden Zeilen an (oder füge sie manuell mit einem Editor ein) — achte darauf, dass du keine **doppelte** `Host github.com`-Sektion erzeugst; dann gewinnt die **erste** passende Regel.

   **Bedeutung der Zeilen:**

   | Direktive | Erklärung |
   |-----------|-----------|
   | `Host github.com` | Trifft auf alle SSH-Verbindungen zu, bei denen du im Terminal **`github.com`** als Ziel schreibst — also genau bei `git@github.com:USER/REPO.git`. |
   | `HostName github.com` | Echter DNS-Name des Servers (hier gleich `github.com`; nötig, wenn du später z. B. `Host github-ematchef` als Alias nutzen willst). |
   | `User git` | GitHub erwartet den Login-Namen **`git`** für Git-over-SSH (nicht deinen GitHub-Benutzernamen). Ohne diese Zeile geht es oft trotzdem, weil die URL `git@github.com` den User schon setzt — explizit ist aber klar und hilft bei Tests mit `ssh github.com`. |
   | `IdentityFile ~/.ssh/ematchef_deploy_ed25519` | **Genau dieser private Key** wird für diese Verbindung verwendet — dein Deploy-Key. Pfad muss zur **privaten** Datei zeigen (ohne `.pub`). |
   | `IdentitiesOnly yes` | Wichtig auf Rechnern mit **mehreren** Keys: SSH darf **nur** die hier genannten Keys anbieten, nicht vorher alle Standard-Keys durchprobieren. So vermeidest du „zu viele fehlgeschlagene Versuche“ / den falschen Key. |

   **Rechte:** `~/.ssh` sollte für andere nicht schreibbar sein; `config` idealerweise **`chmod 600`** (nur Besitzer lesen/schreiben).

   **Anlegen (Append, wenn noch keine github-Sektion existiert):**

   ```bash
   printf '%s\n' \
     'Host github.com' \
     '  HostName github.com' \
     '  User git' \
     '  IdentityFile ~/.ssh/ematchef_deploy_ed25519' \
     '  IdentitiesOnly yes' \
     >> ~/.ssh/config
   chmod 600 ~/.ssh/config
   ```

   **Alternative:** Datei mit `nano ~/.ssh/config` bearbeiten und den Block von Hand einfügen.

   **Mehrere GitHub-Repos mit verschiedenen Keys:** Dann nicht alle unter `Host github.com` pflegen, sondern **Alias-Hosts**, z. B. `Host github-ematchef` mit `HostName github.com` und eigenem `IdentityFile`; die Git-URL wird dann `git@github-ematchef:USER/REPO.git`. Siehe GitHub-Doku zu mehreren Konten/Keys.

5. **Test:** `ssh -T git@github.com` — Meldung wie „Hi …! You've successfully authenticated“.

   **Falls `Permission denied (publickey)`:**

   1. **Verbose-Log** (zeigt, welcher Key angeboten wird): `ssh -vT git@github.com` — nach `Offering public key` bzw. `identity file` schauen.
   2. **Private Key vorhanden?** `ls -la ~/.ssh/ematchef_deploy_ed25519` — Datei muss existieren; Rechte **`chmod 600`** auf die **private** Datei (ohne `.pub`).
   3. **`~/.ssh/config`:** `grep -A5 'Host github.com' ~/.ssh/config` — `IdentityFile` muss **exakt** zum privaten Key passen (Pfad, Tippfehler). Nach Änderungen: keine doppelten widersprüchlichen `Host github.com`-Blöcke.
   4. **Öffentlichen Key auf GitHub:** Repo → **Settings** → **Deploy keys** — der Key aus **`*.pub`** muss **diesem** Repository zugeordnet sein (Deploy-Keys gelten nicht global). Alternativ: Key unter **GitHub → Settings → SSH and GPG keys** (Konto) — dann gilt er für alle Repos des Kontos.
   5. **Richtiger GitHub-User/Org:** Deploy-Key ist an **ein** Repo gebunden; anderes Repo → neuer Deploy-Key oder Konto-SSH-Key.
   6. **Als root vs. anderer User:** Keys liegen unter **`/root/.ssh`** nur für `root`. Wenn du später als `deploy`-User arbeitest, Key und `config` dort anlegen.

6. **Remote auf SSH umstellen** (im Projektverzeichnis — **keine** Platzhalter `USER/REPO` verwenden; echte Org/Repo-URL, z. B.):

   ```bash
   cd /opt/ematchef/prod
   git remote set-url origin git@github.com:eMatChef/eMatChef1.git
   git remote -v
   git fetch origin
   ```

   Repo heißt anders? In der URL `git@github.com:ORG/REPO.git` ersetzen (exakt wie in der Browser-Adresse auf GitHub).

**Hinweis:** Deploy-Keys gelten **pro Repository**. Mehrere Repos brauchen je einen Key oder ein [SSH-Multiplex](https://docs.github.com/en/authentication/connecting-to-github-with-ssh) mit mehreren `Host`-Aliasen.

### 6a. Checkliste: Prod-Droplet, dann Develop-Droplet (je eigener Deploy-Key)

Gleiches GitHub-Repository (z. B. `eMatChef/eMatChef1`), **zwei Server** → **zwei Schlüsselpaare** (nie denselben privaten Key auf zwei Maschinen kopieren). Unter **Deploy keys** dürfen **mehrere** Keys eingetragen sein (z. B. `DO API prod` und `DO API develop`).

**Auf GitHub (einmal pro Server-Key, Repo-Admin):** `https://github.com/eMatChef/eMatChef1` → **Settings** → **Deploy keys** → **Add deploy key** → öffentlichen Key einfügen → **Allow write access** nur anhaken, wenn dieser Server **pushen** soll (für `git fetch` / `pull` nicht nötig).

---

**A) Prod-Droplet** (`/opt/ematchef/prod`, Branch `prod`)

1. Per SSH auf den **Prod-Server** (z. B. als `root`).
2. Schlüssel **nur hier** erzeugen:

   ```bash
   ssh-keygen -t ed25519 -C "ematchef-api-prod" -f ~/.ssh/ematchef_deploy_ed25519 -N ""
   cat ~/.ssh/ematchef_deploy_ed25519.pub
   ```

3. Inhalt der **`.pub`-Datei** bei GitHub unter **Deploy keys** eintragen, Titel z. B. `DO API prod`.
4. SSH-Config (nur anhängen, wenn noch **kein** passender `Host github.com`-Block existiert — sonst siehe Hinweis zu doppelten Blöcken in Schritt 4 oben):

   ```bash
   printf '%s\n' \
     'Host github.com' \
     '  HostName github.com' \
     '  User git' \
     '  IdentityFile ~/.ssh/ematchef_deploy_ed25519' \
     '  IdentitiesOnly yes' \
     >> ~/.ssh/config
   chmod 600 ~/.ssh/config ~/.ssh/ematchef_deploy_ed25519
   ```

5. Remote, `safe.directory`, Test:

   ```bash
   cd /opt/ematchef/prod
   git config --global --add safe.directory /opt/ematchef/prod
   git remote set-url origin git@github.com:eMatChef/eMatChef1.git
   git remote -v
   ssh -T git@github.com
   git fetch origin
   ```

---

**B) Develop-Droplet** (`/opt/ematchef/develop`, Branch `develop`)

Wie **A)**, aber **eigenes** Schlüsselpaar auf dem **Develop-Server** und **zweiter** Eintrag unter **Deploy keys**:

1. Auf dem **Develop-Server**:

   ```bash
   ssh-keygen -t ed25519 -C "ematchef-api-develop" -f ~/.ssh/ematchef_deploy_develop_ed25519 -N ""
   cat ~/.ssh/ematchef_deploy_develop_ed25519.pub
   ```

2. Öffentlichen Key bei GitHub → **Deploy keys** → **Add deploy key**, Titel z. B. `DO API develop`.
3. SSH-Config auf **diesem** Server (`IdentityFile` zeigt auf den Develop-Key):

   ```bash
   printf '%s\n' \
     'Host github.com' \
     '  HostName github.com' \
     '  User git' \
     '  IdentityFile ~/.ssh/ematchef_deploy_develop_ed25519' \
     '  IdentitiesOnly yes' \
     >> ~/.ssh/config
   chmod 600 ~/.ssh/config ~/.ssh/ematchef_deploy_develop_ed25519
   ```

4. Remote, `safe.directory`, Test:

   ```bash
   cd /opt/ematchef/develop
   git config --global --add safe.directory /opt/ematchef/develop
   git remote set-url origin git@github.com:eMatChef/eMatChef1.git
   git remote -v
   ssh -T git@github.com
   git fetch origin
   ```

---

**Konflikt:** Existiert auf einem Server **schon** ein `Host github.com`-Block mit anderem `IdentityFile`, nicht einfach zweimal anhängen. Entweder Block anpassen oder **Alias** nutzen (`Host github-ematchef`, `HostName github.com`, …) und `git remote set-url origin git@github.com-ematchef:eMatChef/eMatChef1.git`.

---

## 6b. GitHub Actions → Droplet (CD) und `Permission denied (publickey)` bei `git fetch`

Die Workflows **`.github/workflows/cd-prod.yml`** und **`cd-develop.yml`** verbinden sich per **SSH** auf den Server und rufen **`deploy/prod-update.sh reset`** auf. Dabei läuft `git fetch` **auf dem Droplet** — dafür braucht der **SSH-Login-User** (z. B. `root`, Wert aus `PROD_SSH_USER`) einen **Deploy-Key** für GitHub, der unter **`$HOME/.ssh/…`** liegt:

| Workflow | Erwarteter private Key auf dem Server |
|----------|----------------------------------------|
| CD Prod | bevorzugt `/root/.ssh/ematchef_deploy_prod_ed25519` (Hetzner); Fallback `/home/deploy-prod/.ssh/ematchef_deploy_ed25519` (siehe `cd-prod.yml`) |
| CD Develop | `/home/<DEVELOP_SSH_USER>/.ssh/ematchef_deploy_develop_ed25519` |

Das Skript setzt intern **`GIT_SSH_COMMAND`** über die Umgebungsvariable **`EMATCHEF_GIT_SSH_IDENTITY`** (siehe `deploy/prod-update.sh`). Ohne passende Datei: Fehlermeldung beim Deploy; ohne Variable (manuelles SSH als root mit `~/.ssh/config`) wie bisher.

**GitHub Secrets (Repository → Settings → Secrets → Actions):** `PROD_SSH_HOST`, `PROD_SSH_USER`, `PROD_SSH_KEY`, `PROD_SSH_PORT` (z. B. `22`), `PROD_DEPLOY_PATH` (`/opt/ematchef/prod`); für Develop analog `DEVELOP_*`.

**Wichtig:** `PROD_SSH_KEY` ist der Key für **GitHub Actions → Droplet** (`authorized_keys`). Der **Deploy-Key** für **Droplet → GitHub** ist eine **andere** Datei — muss für denselben User existieren wie oben in der Tabelle.

**Pfad anders?** In den YAML-Workflows die Zeile `export EMATCHEF_GIT_SSH_IDENTITY=…` an euren echten Key-Pfad anpassen (oder denselben Dateinamen auf dem Server verwenden).

### Develop / Staging Auto-Deploy

| Was | Workflow | Wann |
|-----|----------|------|
| **API** (`api-dev`) | `.github/workflows/cd-develop.yml` | Push auf `develop`, plus alle **30 Minuten** (Cron). Ist der Server schon auf `origin/develop`, wird der Deploy übersprungen. |
| **Frontend Dev** | `.github/workflows/deploy-frontend-develop.yml` | Frontend-Änderungen auf `develop` (rsync auf das Droplet). |
| **API** (`api-staging`, Pfad `/opt/ematchef/staging`) | `.github/workflows/cd-staging.yml` | Push auf `staging`, plus Cron; Skip wenn schon aktuell. Secrets: `STAGING_DEPLOY_PATH` (+ optional `STAGING_SSH_*`, sonst `DEVELOP_SSH_*`). |
| **Frontend Staging** | `.github/workflows/deploy-frontend-staging.yml` | Frontend-Änderungen auf `staging` (rsync auf das Droplet). |

Ein SPA-Teilupdate einzelner Vue-Dateien geht nicht (Vite-Hashes); bei Frontend-Änderungen baut die CI alles neu.

---

## Hardening-Checklist (Cross-Subdomain Login)

1. **Security-Header aktiv (Backend)**
   - CSP aktiv (inkl. `frame-ancestors 'none'`, `object-src 'none'`)
   - `X-Content-Type-Options: nosniff`
   - `X-Frame-Options: DENY`
   - `Referrer-Policy: strict-origin-when-cross-origin`
   - `Permissions-Policy` ohne Kamera/Mikro/Geo
   - HSTS nur über HTTPS

2. **Rate-Limits auf Auth-Endpunkten**
   - Login-Throttling auf `/api/auth/login_check`
   - Session-Limit auf `/api/auth/session`
   - Refresh-Limit auf `/api/token/refresh`
   - Bei Überschreitung: `429` + `Retry-After`

3. **Refresh-Token-Rotation**
   - `gesdinet_jwt_refresh_token.single_use: true`
   - Ein Refresh-Token kann nur einmal verwendet werden

4. **Monitoring/Alerting**
   - 401/429 in Backend-/Proxy-Logs überwachen
   - Alert bei ungewöhnlichen Peaks (Brute-Force, kaputte Clients)
   - Metriken: Requests/min, 401-Rate, 429-Rate pro Endpoint

5. **E2E-Smoketest vor Deploy**
   - Auf `app.ematchef.ch` einloggen
   - `ematchef.ch` öffnen → Avatar sichtbar
   - `qr.ematchef.ch/i/m/<code>` öffnen → Avatar sichtbar
   - Auf QR „Zum Material“ klicken → Ziel unter `app.ematchef.ch/...`
   - Logout auf App → Main + QR zeigen nicht eingeloggt

---

**Hinweise**

- **Login über mehrere Subdomains (JWT/Refresh-Cookies, CORS, Cookies):** Abschnitt *Einmalig: Geheimnisse & URLs* oben; Compose-Variablen in `docker-compose.yml` + `deploy/develop-droplet.env.example` / Prod-Override.
- `docker-compose.override.yml` und `.env` mit Geheimnissen liegen **nur auf dem Server**, nicht im Git (siehe `.gitignore`).
- Neue **Console-Commands** erscheinen unter `APP_ENV=prod` erst nach **Cache-Warmup** (siehe Abschnitt 3).
- **Nginx** auf dem Host (443 → 8081) ist unabhängig von Docker; bei reinen PHP-Änderungen meist kein `systemctl reload nginx` nötig.

---

## Status page (Better Stack)

Öffentliche Uptime-Statusseite (wie eCamp): siehe **[`deploy/STATUS.md`](STATUS.md)**.

Health-Endpoint für Monitore: `GET /api/health` (ohne Auth, DB-Ping).

Messwerte, Alarme und Grafana: **[`deploy/monitoring/README.md`](monitoring/README.md)**.

---

## Geplante Jobs einrichten (`deploy/scheduled-jobs.sh`)

eMatChef hat keinen internen Scheduler. Das Skript legt alle Jobs in `/etc/cron.d/ematchef-jobs` an (Log: `/var/log/ematchef-jobs.log`, mit Rotation). Auf Prod liegt es in `/opt/ematchef/betrieb`, unabhängig vom App-Stand ([BACKUP.md](BACKUP.md#1-skripte-holen-auch-für-spätere-updates)).

```bash
cd /opt/ematchef/betrieb
./scheduled-jobs.sh list      # Jobs und ob der Command auf diesem Server vorhanden ist
./scheduled-jobs.sh dry-run   # Aufräumjobs nur ankündigen
./scheduled-jobs.sh cron      # einrichten bzw. aktualisieren
```

| Job | Command | Wann (Serverzeit) |
| --- | --- | --- |
| `security-context` | `app:security-activity:purge-context` | täglich 03:10 |
| `mail-log` | `app:mail-log:purge` | täglich 03:20 |
| `media-retention` | `app:media:retention` | am 1. des Monats 03:30 |
| `display-reminders` | `app:display:expiry-reminders` | täglich 06:20 |

Fehlt ein Command im Stand des Servers, überspringt ihn das Skript mit einem Hinweis im Log. Nach dem passenden Release läuft er ohne weitere Einrichtung. Die Abschnitte unten beschreiben, was die Jobs tun.

---

## Cron: Medien-Retention (Werkstatt-Fotos)

Abgeschlossene Werkstatt-Tickets: Fotos werden **X Jahre nach `completed_at`** gelöscht (Default: **10**, konfigurierbar in `backend/var/app/media_settings.json` → `retention_years`).

**Dry-run (empfohlen vor erstem Live-Lauf):**

```bash
docker compose -p ematchef-prod exec backend php bin/console app:media:retention --dry-run --env=prod
```

**Live-Lauf (z. B. monatlich):**

```bash
docker compose -p ematchef-prod exec backend php bin/console app:media:retention --env=prod
```

Optional mit expliziter Frist: `--years=10`

**Legacy-Kompression** (Fotos ohne `bytes`-Metadaten in der DB, einmalig nach Migration):

```bash
docker compose -p ematchef-prod exec backend php bin/console app:media:compress-legacy --dry-run --env=prod
docker compose -p ematchef-prod exec backend php bin/console app:media:compress-legacy --env=prod
```

Log: `backend/var/log/media_retention.log` (im Container, persistent über Volume `./backend`).

Einrichtung: `deploy/scheduled-jobs.sh cron` (siehe oben).

---

## Cron: Infoscreen-Freigabe-Erinnerungen

`app:display:expiry-reminders` erinnert Verantwortliche 14 und 3 Tage vor Ablauf der 90-Tage-Freigabe eines Anzeigegeräts (Inbox und E-Mail, keine Duplikate). Läuft täglich, Einrichtung mit `deploy/scheduled-jobs.sh cron` (siehe oben).

## Cron: Demo-Zeitleiste abspielen (nur Develop und lokale Demo)

`app:demo:advance` spielt erreichte Schritte der Demo-Zeitleisten ab, wenn die Demo-Uhr von selbst weiterläuft (Seed-Departments mit Zeitleiste; ein Seitenaufruf schreibt nie). Es gibt keinen internen Scheduler; jede Minute ausführen, nur in Umgebungen mit Demo-Daten (`DemoEnvironmentGuard` lehnt Staging und Production ab):

Auf Develop richtet `deploy/demo-develop.sh cron` den Eintrag ein (`/etc/cron.d/ematchef-demo-advance`, mit `flock` gegen überlappende Läufe). Wichtig ist `-p ematchef-develop`: ohne den Projektnamen nimmt Compose den Verzeichnisnamen und findet den Backend-Container nicht.

```cron
* * * * * root cd /opt/ematchef/develop && flock -n /run/ematchef-demo-advance.lock docker compose -p ematchef-develop exec -T backend php bin/console app:demo:advance --all --env=prod >> /var/log/ematchef-demo-advance.log 2>&1
```

Kein Eintrag in Staging und Production.

## Demo-Seeds auf Develop einspielen (`deploy/demo-develop.sh`)

Auf ematchef-api-dev als root:

```bash
cd /opt/ematchef/develop
bash deploy/demo-develop.sh all                       # app:demo:sync --all, app:demo:verify --all, Cron, Status
bash deploy/demo-develop.sh status                    # nur lesend
bash deploy/demo-develop.sh reset grossanlass-event   # ein Szenario auf den Seed zurücksetzen
```

`sync` ist additiv und idempotent (legt fehlende Seed-Daten und Demo-Konten an, überschreibt keine Zustände und keine Uhr). Zurücksetzen und Zurückspulen der Demo-Uhr wirken nur im jeweiligen Demo-Department und sind lokal und auf Develop ohne `EMATCHEF_DEMO_DESTRUCTIVE` erlaubt (`DemoEnvironmentGuard::scenarioResetDenial`); Wipe, Hard-Reset und Testkonten neu anlegen brauchen den Schalter weiterhin. Die Demo-Logins stehen in `backend/data/seeds/dev-demo/demo-accounts.json`.

## Cron: Sicherheitsprotokoll (IP/User-Agent nach 90 Tagen entfernen)

`log_system_security` ist das Sicherheitsprotokoll (bis Anfang 2027 `audit_event`, dessen alte Zeilen bleiben). Ereignisse werden **nie** nach Zeit gelöscht. Der Command leert nur `ip_address` und `user_agent` in beiden Tabellen, sobald die Ereignisse älter als 90 Tage sind (`SecurityActivityService::CONTEXT_RETENTION_DAYS`).

Derselbe Lauf löscht Sitzungen (`user_session`, «Aktive Zugriffe» im Profil), die seit 90 Tagen beendet oder ungenutzt sind, samt ihren Refresh-Tokens, sowie entkoppelte oder abgelaufene Lager-Geräte (`warehouse_device`) nach 90 Tagen (Entscheid PO, 2026-12-17). Ein `--dry-run` zählt nur die Sicherheitsereignisse.

```bash
docker compose -p ematchef-prod exec backend php bin/console app:security-activity:purge-context --dry-run --env=prod
docker compose -p ematchef-prod exec backend php bin/console app:security-activity:purge-context --env=prod
```

Einrichtung: `deploy/scheduled-jobs.sh cron` (siehe oben).

## Cron: Mail-Versandprotokoll (Einträge nach 180 Tagen löschen)

`log_system_mail` enthält keine Mailinhalte; Einträge älter als 180 Tage (`MailSendLogStore::RETENTION_DAYS`) löscht der Command.

```bash
docker compose -p ematchef-prod exec backend php bin/console app:mail-log:purge --dry-run --env=prod
```

Einrichtung: `deploy/scheduled-jobs.sh cron` (siehe oben).

## Client-IP und `TRUSTED_PROXIES`

Caddy (Host) → `127.0.0.1:8081` (Docker-Port-Mapping) → `backend-web` (nginx) → `backend` (PHP-FPM). nginx reicht `REMOTE_ADDR` und `X-Forwarded-For` unverändert weiter. Das Backend sieht als Absender das Docker-Gateway (private Adresse). Die Overrides `docker-compose.override.{prod,staging,develop}.example.yml` setzen deshalb `TRUSTED_PROXIES: "172.16.0.0/12"` (Docker-Standardpool für Bridge-Netze; lokal nachgewiesen: Compose-Netz `172.18.0.0/16`, Absender `172.18.0.1`; kein pauschales `private_ranges`, also weder 10.x noch 192.168.x noch Loopback); nur dann wird `X-Forwarded-For` ausgewertet (Caddy überschreibt unvertraute eingehende Werte, Symfony nimmt den rechtesten nicht vertrauten Eintrag). Das ist nur sicher, solange `:8081` an `127.0.0.1` gebunden bleibt. Das Compose-Netz hat im Repo kein festes Subnetz; das genaue Netz auf dem Server mit `docker network inspect ematchef-prod_default --format '{{json .IPAM.Config}}'` prüfen und `TRUSTED_PROXIES` auf dieses /16 einengen. Liegt das Netz ausserhalb von `172.16.0.0/12`, wird `X-Forwarded-For` ignoriert (sicher, aber das Protokoll zeigt dann die Gateway-IP). Nach dem Deploy prüfen: im Profil → Sicherheit → Protokoll zeigt ein neuer Login die eigene öffentliche IP, nicht `172.x`.
