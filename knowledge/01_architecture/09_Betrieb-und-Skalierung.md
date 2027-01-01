# 09 Betrieb und Skalierung

Laufzeit, Überwachung und Ausbaustufen. Einrichtung und Alarmgrenzen im Detail: `deploy/monitoring/README.md`. Serverfakten (Adressen, Grössen, Zugänge) stehen nicht in diesem öffentlichen Repository.

## Laufzeitmodell

- `IMPLEMENTIERT` Ein Anwendungsserver je Umgebung (Dev und Staging teilen sich einen): Caddy → `backend-web` (nginx) → `backend` (PHP-FPM) → PostgreSQL 16, siehe [02](./02_Systemarchitektur.md).
- `IMPLEMENTIERT` Zustand, der an einem Backend-Container hängt: Symfony-Cache, Rate-Limits, Zähler des Monitorings (APCu). Uploads, `var/app` und JWT-Schlüssel liegen auf dem Server. Mehrere API-Instanzen brauchen dafür zuerst gemeinsame Ablagen.

## Überwachung (Issue #622)

- `IMPLEMENTIERT` Konfiguration unter `deploy/monitoring/`: Prometheus, Alertmanager, Grafana und Prüfung von aussen als zentraler Teil; Node Exporter, cAdvisor und PostgreSQL Exporter je Server. Feste Versionen und RAM-Grenzen.
- `GEPLANT` Einrichtung auf den Servern und Abnahme (Testalarm, Entwarnung, Alarm bei gestoppter App, Ausfall des Monitorings).
- `GEPLANT` Das Monitoring startet auf dem Weblate-Server, nie auf Prod, sonst fiele es mit Prod zusammen aus; der Umzug auf einen eigenen Server braucht keine Änderung an der Konfiguration.
- `IMPLEMENTIERT` Messpunkte hören nur auf der privaten Adresse; `agent.sh` und `monitoring.sh` lehnen öffentliche Adressen ab. Die Backend-Messwerte liegen auf dem eigenen Port 8091 von `backend-web`, nie unter `api.ematchef.ch` (`docker/nginx/backend.conf`).
- `IMPLEMENTIERT` API-Messwerte: `EventSubscriber/ApiMetricsSubscriber` zählt jede Antwort nach dem Senden, `Service/Monitoring/ApiMetricsStore` hält Anzahl und Dauer je Route in APCu, `backend/docker/metrics/api.php` gibt sie aus. Ohne APCu wird nicht gezählt, die Anfrage läuft normal. Test: `tests/Service/Monitoring/ApiMetricsStoreTest.php`.
- `IMPLEMENTIERT` Labels sind nur `environment`, `service`, `instance` und technische Namen (Route, Container, Job). Benutzer-, Department- und Material-IDs sind verboten: Personenbezug und zu viele Messreihen.
- `IMPLEMENTIERT` Alarme per E-Mail über ein eigenes Postfach, mit Mindestdauer, begrenzter Wiederholung, Entwarnung und Weitergabe an eine zweite Person nach 30 Minuten. Regeln mit Tests: `deploy/monitoring/prometheus/rules/`, geprüft in `.github/workflows/monitoring.yml`.
- `IMPLEMENTIERT` Ein Lebenszeichen geht an einen externen Dienst. Es bleibt aus, wenn Prometheus, Alertmanager oder der Mailversand ausfällt.
- `IMPLEMENTIERT` Aufbewahrung zum Start 90 Tage, höchstens 10 GB. `GEPLANT` 13 Monate für den Vergleich mit dem Vorjahr, sobald der tatsächliche Bedarf bekannt ist.
- `GEPLANT` Anzeige im Superadmin (Issue #623), nur lesend über Prometheus.

## Mengengerüst (Planungsziel, nicht gemessen)

| Grösse | Ziel |
| --- | --- |
| Departments / Benutzer | 1'200 / 24'000 |
| Artikel | 360'000 |
| gleichzeitig aktiv | 1'000 vor der breiten Einführung, 2'500 als Spitze |
| Antwortzeit | p95 unter 500 ms, unter 1 % Serverfehler |

## Ausbaustufen

`GEPLANT`, erst bei messbarem Bedarf. Die Auslöser liest man aus dem Monitoring ab.

| Stufe | Massnahme | Auslöser |
| --- | --- | --- |
| 1 | ein Anwendungsserver, Backup, Monitoring, Lasttests bis 1'000 | vor der breiten Einführung |
| 2 | Datenbank auf eigenen Server | CPU oder RAM an Spitzentagen wiederholt im Warnbereich |
| 2 | Worker für Mail, PDF, Bilder, Druck | solche Anfragen dauern über 2 s oder gehen bei Fehlern verloren |
| 2 | Verbindungspooler | Datenbankverbindungen dauerhaft über 75 % |
| 2 | S3-kompatibler Speicher | Uploads füllen den Datenträger, oder Stufe 3 steht an |
| 3 | mehrere API-Instanzen mit Load Balancer | ein grösserer Server reicht laut Lasttest nicht, oder Deployments müssen ohne Unterbruch gehen |
| 4 | Replikation und Failover | ein Ausfall von einer Stunde ist nicht mehr tragbar |

Lasttests laufen in einer eigenen, befristeten Umgebung, nie auf Prod ohne ausdrückliche Freigabe.
