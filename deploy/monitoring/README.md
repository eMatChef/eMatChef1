# Monitoring: Messwerte, Alarme und Grafana

Prometheus fragt alle 30 Sekunden jeden Server ab, Alertmanager verschickt Alarme und Entwarnungen per E-Mail, Grafana zeigt die Kurven. Alles läuft getrennt von der App: Steht eMatChef, kommt der Alarm trotzdem. Steht das Monitoring, bleibt das Lebenszeichen aus und ein externer Dienst meldet sich.

```text
Prod, Dev/Staging, Weblate                     Monitoring (heute auf dem Weblate-Server)
  agent.sh: Node Exporter, cAdvisor,   privates Netz   monitoring.sh: Prometheus ── Alertmanager ── E-Mail
  PostgreSQL Exporter, API, PHP-FPM  ◄───────────────                    │                └── Lebenszeichen (Better Stack)
                                                                      Grafana (HTTPS, GitHub-Login)
```

| Datei | Inhalt |
| --- | --- |
| `agent.sh`, `agent/` | Messpunkte auf jedem überwachten Server |
| `monitoring.sh`, `docker-compose.yml` | zentraler Teil |
| `prometheus/rules/` | verdichtete Werte und Alarmregeln, Test in `prometheus/rules.test.yml` |
| `prometheus/targets.available/` | was je Umgebung abgefragt wird |
| `/etc/ematchef/*.env` | Einstellungen und Zugangsdaten, nur auf dem Server |

IP-Adressen, E-Mail-Adressen und Zugangsdaten stehen nie in diesem Repository, es ist öffentlich.

## Einrichten

Alles als root. Reihenfolge: privates Netz, Agents, dann der zentrale Teil.

### 1. Privates Netz (Hetzner-Konsole)

Unter «Netzwerke» ein privates Netz anlegen (falls noch keines besteht) und alle Server damit verbinden. Jeder bekommt eine Adresse wie `10.0.0.x`. Auf dem Server prüfen: `ip -4 addr`. Bestehende Verbindungen ändern sich dadurch nicht.

Ist auf einem Server `ufw` aktiv (`ufw status`), Port 9100 für das private Netz öffnen, auf dem Monitoring-Server zusätzlich für Docker:

```bash
ufw allow from 10.0.0.0/8 to any port 9100 proto tcp
ufw allow from 172.16.0.0/12 to any port 9100 proto tcp   # nur Monitoring-Server
```

### 2. Dateien holen (auf jedem Server, auch für Updates)

```bash
mkdir -p /opt/ematchef/betrieb /etc/ematchef
cd "$(mktemp -d)" && git clone --depth 1 --branch develop https://github.com/eMatChef/eMatChef1.git .
cp -a deploy/monitoring deploy/scheduled-jobs.sh /opt/ematchef/betrieb/
```

Einstellungen in `/etc/ematchef` und die Messdaten (Docker-Volumes) bleiben bei Updates erhalten.

### 3. Agent je Server

| Name | Server | `AGENT_PROFILES` | `AGENT_PORT` | `AGENT_APP_NETWORK` | `AGENT_DB_HOST` / `AGENT_DB_NAME` |
| --- | --- | --- | --- | --- | --- |
| `prod` | Prod | `host,db` | 9180 | `ematchef-prod_default` | `db` / `mvdb` |
| `develop` | Dev/Staging | `host,db` | 9180 | `ematchef-develop_default` | `db` / `mvdb` |
| `staging` | Dev/Staging | `db` | 9181 | `ematchef-staging_default` | `db` / `mvdb` |
| `weblate` | Weblate | `host,db` | 9180 | `weblate_default` | `database` / `weblate` |

Beispiel Prod:

```bash
cd /opt/ematchef/betrieb/monitoring
install -m 600 agent/agent.env.example /etc/ematchef/agent-prod.env
nano /etc/ematchef/agent-prod.env             # private Adresse eintragen
./agent.sh db-user prod ematchef-prod-db-1    # Leserecht pg_monitor, keine Tabelleninhalte
./agent.sh up prod
./agent.sh status prod                        # überall «OK»
```

`api` und `php-fpm` antworten erst, wenn der App-Stand mit den Messwerten auf diesem Server läuft (neues Backend-Image mit APCu). Eine öffentliche Adresse lehnt das Skript ab.

### 4. Zentraler Teil

1. **Postfach für Alarme:** ein eigenes Postfach anlegen, getrennt vom Mailversand der App. Port 587 mit STARTTLS.
2. **Lebenszeichen:** bei Better Stack unter «Heartbeats» einen neuen anlegen, erwartet alle 5 Minuten, Nachfrist 5 Minuten, Meldung per E-Mail.
3. **DNS:** `monitor.ematchef.ch` auf den Monitoring-Server zeigen lassen.
4. **GitHub-Login:** GitHub → Settings → Developer settings → OAuth Apps → New. Callback: `https://monitor.ematchef.ch/login/github`. Der zweite Faktor kommt von GitHub: Alle Konten in `GRAFANA_ADMIN_LOGINS` müssen dort die Zwei-Faktor-Anmeldung eingeschaltet haben.
5. **Einstellungen und Start:**

```bash
cd /opt/ematchef/betrieb/monitoring
install -m 600 monitoring.env.example /etc/ematchef/monitoring.env
nano /etc/ematchef/monitoring.env
./monitoring.sh up
./monitoring.sh status       # nach 2 Minuten überall «up»
```

`MONITORING_TARGETS` nennt nur Umgebungen, deren Agent schon läuft. Weitere später ergänzen und `./monitoring.sh up` wiederholen.

6. **HTTPS für Grafana.** Auf dem Weblate-Server in `docker-compose.override.yml` von Weblate ergänzen (Vorlage: `deploy/weblate/docker-compose.override.example.yml`), danach `docker compose up -d https-portal`:

```yaml
services:
  https-portal:
    environment:
      DOMAINS: "translate.ematchef.ch -> http://weblate:8080, monitor.ematchef.ch -> http://grafana:3000"
      # Namen erst bei der Anfrage auflösen: Weblate bleibt erreichbar, auch wenn Grafana nicht läuft.
      DYNAMIC_UPSTREAM: "true"
      RESOLVER: "127.0.0.11 ipv6=off valid=30s"
    networks: [default, monitoring]
networks:
  monitoring:
    external: true
    name: ematchef-monitoring_default
```

Auf einem Server mit Caddy genügt `monitor.ematchef.ch { reverse_proxy 127.0.0.1:3000 }`.

### 5. Abnahme

```bash
./monitoring.sh test-alert   # Alarm nach 1 Minute, Entwarnung nach etwa 6 Minuten, an beide Adressen
```

Danach auf Staging die App stoppen (`docker compose -p ematchef-staging stop backend backend-web`), 7 Minuten warten, Alarm prüfen, wieder starten und die Entwarnung abwarten. Zum Schluss `docker compose -p ematchef-monitoring stop alertmanager`: Nach gut 10 Minuten muss sich der externe Dienst melden. Mit `./monitoring.sh up` wieder starten.

Den Superadmin-Bereich «Systemmonitoring» schaltet die Umgebungsvariable `SYSTEM_MONITORING_PROMETHEUS_URL=http://<private Adresse des Monitoring-Servers>:9090` in der `.env` der App ein.

## Alarme

| Alarm | Warnung | Kritisch | Mindestdauer |
| --- | --- | --- | --- |
| `HostCpuHigh` | 75 % | 90 % | 10 min |
| `HostMemoryHigh` | 80 % | 95 % | 5 min |
| `HostSwapHigh` | 80 % | – | 15 min |
| `HostDiskHigh` | 75 % | 90 % | 15 min |
| `ApiLatencyHigh` (p95, ab 20 Anfragen in 5 min) | 500 ms | 2 s | 5 min |
| `ApiErrorRateHigh` (5xx, ab 100 Anfragen in 5 min) | 1 % | 5 % | 5 min |
| `PhpFpmSaturated` | 75 % | 90 % | 5 min |
| `PostgresConnectionsHigh` | 75 % | 90 % | 5 min |
| `TargetDown`, `PostgresDown`, `WebProbeFailed` | – | sofort sichtbar | 5 min |
| `BackupTooOld` (externes Ziel) | 26 h | 48 h | – |
| `BackupMissing` (nur Prod), `BackupFailed`, `RestoreTestOverdue` (40 Tage) | ja | – | 1 h / – / – |
| `JobFailed`, `JobOverdue` | ja | – | – |
| `CertificateExpiring` | 7 Tage | – | 1 h |

- **Wiederholung:** Warnungen täglich, kritische Alarme alle 4 Stunden. Alles, was eine Umgebung betrifft, kommt in einer Mail. Entwarnung folgt automatisch.
- **Eskalation:** Was nach 30 Minuten noch kritisch ist, geht an `ALERT_TO_RESERVE`. Dev und Staging sind davon ausgenommen und werden nur täglich wiederholt.
- **Wartung:** In Grafana unter «Alerting → Silences» (Alertmanager wählen) mit `environment=prod` für die Dauer stummschalten.
- **Lebenszeichen:** Es bleibt auch aus, wenn der Mailversand scheitert.
- **Grenze:** Bricht PHP eine Anfrage hart ab (fataler Fehler, Zeitlimit), fehlt sie in den Statuscodes. `WebProbeFailed` und die Prozessauslastung decken solche Ausfälle ab.

## Messwerte

Namen und Labels sind die Schnittstelle zum Superadmin-Modul. Umbenennen nur zusammen mit dem Backend.

| Label | Werte |
| --- | --- |
| `environment` | `prod`, `dev`, `staging`, `weblate`, `monitoring` |
| `service` | `node`, `containers`, `postgres`, `api`, `php-fpm`, `backup`, `jobs`, `web`, `prometheus`, `alertmanager` |
| `instance` | sprechender Name (`prod-app`, `dev-app`, `weblate`), bei `web` der Hostname |

Staging läuft auf dem Server von Dev: Serverwerte stehen dort nur unter `dev`, die Container von Staging unter `staging`.

- **API:** `ematchef_http_requests_total{route,method,status}` und `ematchef_http_request_duration_seconds_{bucket,sum,count}{route,method}`. `route` ist der Symfony-Routenname, `none` ohne Treffer. Benutzer-, Department- und Material-IDs sind als Labels verboten. `/api/health` und CORS-Vorabfragen zählen nicht. Die Zähler liegen in APCu und beginnen beim Neustart des Backends bei 0, Prometheus gleicht das aus.
- **PHP-FPM:** `phpfpm_*` und `ematchef_php_fpm_max_children`.
- **Backup:** `ematchef_backup_*{target,location}`, geschrieben von `deploy/backup.sh`.
- **Jobs:** `ematchef_job_{last_run_timestamp_seconds,last_success_timestamp_seconds,duration_seconds,last_exit_code}{job_name}`, geschrieben von `deploy/scheduled-jobs.sh`.
- **Container:** Labels `project` und `container` aus Compose. PostgreSQL und Server mit den Originalnamen der Exporter.
- **Verdichtet** (`prometheus/rules/recording.yml`): `ematchef:*`, Anteile von 0 bis 1. Für lange Zeiträume immer diese verwenden.

Die Backend-Messwerte liegen auf Port 8091 von `backend-web`. Kein Compose-File veröffentlicht ihn, unter `api.ematchef.ch` gibt es sie nicht.

## Speicher und Umzug

Gerechnet mit rund 10'000 Messreihen alle 30 Sekunden und 2 bis 3,7 Byte je Messwert (gemessen an erzeugten Daten):

| Aufbewahrung | Bedarf |
| --- | --- |
| 90 Tage (Start) | 5 bis 10 GB |
| 13 Monate | 23 bis 42 GB |

`MONITORING_RETENTION_SIZE` begrenzt den Bedarf in jedem Fall, dann verschwinden die ältesten Werte früher. Nach ein paar Wochen den echten Wert ablesen und erst dann verlängern (13 Monate = `400d`):

```bash
docker system df -v | grep ematchef-monitoring_prometheus_data
```

RAM-Grenzen: zentraler Teil zusammen 608 MB, Agent 216 MB je Server.

**Umzug auf einen eigenen Server:** Dateien holen, `/etc/ematchef/monitoring.env` kopieren und `MONITORING_PRIVATE_IP` anpassen, Agent mit Profil `host` einrichten, Ziel `monitoring` ergänzen, `./monitoring.sh up`, DNS umstellen, `SYSTEM_MONITORING_PROMETHEUS_URL` anpassen. Der Verlauf liegt im Volume `ematchef-monitoring_prometheus_data` und lässt sich bei gestopptem Prometheus kopieren.
