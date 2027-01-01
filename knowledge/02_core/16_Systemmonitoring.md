# 16 Systemmonitoring

Zustand von Servern, API, Datenbank, Jobs und Backups für Superadmins. Issue #623, Stand 2026-12-31.

## Verantwortung und Grenzen

- `IMPLEMENTIERT` Das Modul zeigt nur an. Messen, Alarmieren und Aufbewahren übernimmt der Monitoring-Server mit Prometheus, Alertmanager und Grafana (Issue #622). Alarme kommen darum auch, wenn eMatChef nicht läuft.
- `IMPLEMENTIERT` Das [Sicherheits-Monitoring](../01_architecture/07_Sicherheit-und-Berechtigungen.md#sicherheits-monitoring) bleibt eigenständig: Es zeigt Angriffe, nicht den Betrieb.

## Ablauf

1. Der Browser wählt Reiter, Umgebung und Zeitraum. Er schickt nie eine Prometheus-Abfrage.
2. `SystemMonitoringService` übersetzt die Auswahl mit dem festen `MetricCatalog` in PromQL und fragt alles gleichzeitig ab (`PrometheusClient`, Zeitlimit 4 Sekunden ohne Antwort).
3. Nur die im Katalog genannten Labels gehen an den Browser. Werte, die nach IP-Adresse, Port, Pfad oder E-Mail-Adresse aussehen, erscheinen als «Unbenannt».
4. Antworten werden 25 Sekunden zwischengespeichert, bei mehr als 24 Stunden Zeitraum 5 Minuten. Fehler werden nie gespeichert.

## API, Services, Frontend

| Teil | Ort |
| --- | --- |
| API | `GET /api/admin/system-monitoring` (Umgebungen), `GET /api/admin/system-monitoring/{tab}` mit `environment`, `range` (`1h`, `24h`, `7d`, `30d`, `90d`, `1y`, `custom` mit `from`, `to`) und `compare` |
| Backend | `Controller/SystemMonitoringAdminController.php`, `Service/SystemMonitoring/` |
| Frontend | `views/settings/SystemMonitoringView.vue`, `components/systemMonitoring/`, `api/systemMonitoring.ts`, Texte `systemMonitoring.*` |
| Konfiguration | `SYSTEM_MONITORING_PROMETHEUS_URL` (Repo-Root-`.env` des Servers, private Adresse, nie ins Repository). Leer = «noch nicht eingerichtet» |

## Einstieg für Superadmins

- `IMPLEMENTIERT` Eigener Eintrag «Systemmonitoring» in der Hauptnavigation (`SidebarNavigation.vue`), sichtbar mit dem Recht `system_monitoring.view`. Der Eintrag in der Verwaltung bleibt.
- `IMPLEMENTIERT` Kachel auf dem Dashboard ohne Department (`components/dashboard/SystemMonitoringDashboardPanel.vue`): Gesamtzustand, offene Warnungen, nicht erreichbare Dienste, Serverfehler, Antwortzeit, RAM, Speicherplatz, letztes externes Backup, fehlgeschlagene Jobs, aktive und registrierte Benutzer. Sie nutzt den Reiter Übersicht, bevorzugt `prod` und lädt jede Minute neu.

## Reiter

| Reiter | Inhalt | Quelle |
| --- | --- | --- |
| Übersicht | Gesamtzustand, offene Warnungen, Kennzahlen, Dienste, Benutzer und Departments | Prometheus, Datenbank |
| Server | CPU, RAM, Speicherplatz, Last, Netzwerk, Laufzeit, Container mit Neustarts | Node Exporter, cAdvisor |
| API | Anfragen, Antwortzeit p50/p95/p99, Statuscodes, PHP-Prozesse, langsamste, meistgenutzte und fehlerhafte Endpunkte | Symfony, PHP-FPM |
| Datenbank | Grösse, Wachstum, Verbindungen, Sperren, Deadlocks, längste Transaktion, grösste Tabellen | PostgreSQL Exporter |
| Nutzung | Logins, aktive Benutzer und Departments, Artikel, Chargen, Codes, Summen je Department | eigene Datenbank |
| Jobs | Geplante Jobs, E-Mail-Versand nach Art | Textdatei des Node Exporters, `log_system_mail` |
| Backups | Letzter Erfolg, Grösse, Dauer, Anzahl, letzte Wiederherstellungsprobe je Ablage «Lokal» oder «Extern» | Textdatei des Node Exporters |
| Warnungen | Offene und vergangene Meldungen mit Beginn, Ende und Dauer | `ALERTS` in Prometheus |

- `IMPLEMENTIERT` **Aktiver Benutzer:** Person mit mindestens einer nicht widerrufenen Sitzung, deren `last_seen_at` höchstens 10 Minuten zurückliegt. Gezählt wird nur die Anzahl.
- `IMPLEMENTIERT` Zahlen aus der eigenen Datenbank gelten immer für die Umgebung, in der man angemeldet ist, unabhängig vom Filter. Die Anzeige sagt das.
- `IMPLEMENTIERT` Der Vergleich mit der Vorwoche geht bis zu einem Zeitraum von 7 Tagen.
- `IMPLEMENTIERT` Staging läuft auf dem Server von Dev. Dessen Serverwerte stehen nur unter der Umgebung `dev`.

## Grenzwerte der Anzeige

Sie stehen im `MetricCatalog` und entsprechen den Alarmregeln in `deploy/monitoring/prometheus/rules/alerts.yml` (Issue #622). Wer eine Seite ändert, ändert die andere mit.

| Messwert | Warnung | Kritisch |
| --- | --- | --- |
| CPU | 75 % | 90 % |
| RAM | 80 % | 95 % |
| Speicherplatz | 75 % | 90 % |
| Antwortzeit p95, ab 20 Anfragen in 5 Minuten | 500 ms | 2 s |
| Serverfehler (5xx), ab 100 Anfragen in 5 Minuten | 1 % | 5 % |
| Datenbankverbindungen, PHP-Prozesse | 75 % | 90 % |
| Alter des letzten externen Backups | 26 h | 48 h |
| Letzter Lauf eines Backups oder Jobs fehlgeschlagen | sofort | – |

## Invarianten und Sicherheit

- `IMPLEMENTIERT` Rechte `system_monitoring.view` und `system_monitoring.manage` nur für Superadmins, nicht vergebbar ([01](./01_Benutzer-Rollen-und-Zugriffspruefung.md#globale-verwaltung)). `/api/admin/` verlangt zusätzlich 2FA. `manage` hat noch keine Funktion.
- `IMPLEMENTIERT` Keine IP-Adressen, Pfade, Zugangsdaten, Namen von Backup-Zielen, SQL-Texte oder Personen in der Antwort. Fehlertexte von Prometheus stehen nur im Log.
- `IMPLEMENTIERT` Verbindliche Labels sind `environment`, `service` und `instance` (sprechender Name). Department-, Benutzer- und Material-IDs sind als Labels verboten.

## Fehlerfälle und Tests

- `IMPLEMENTIERT` Prometheus fehlt oder antwortet nicht: `available: false`, die Seite zeigt «Keine Messwerte» und keine alten Zahlen. Lehnt Prometheus eine einzelne Abfrage ab, bleibt nur dieses Feld leer.
- Tests: `tests/Service/SystemMonitoring/`, `tests/Service/Admin/SystemMonitoringCapabilityTest.php`, `tests/Integration/SystemUsageStatisticsIntegrationTest.php`, `SystemMonitoringDashboardPanel.spec.ts`, `metricFormat.spec.ts`, `metricChart.spec.ts`.

## Geplant und offen

- `GEPLANT` Grenzwerte und Wartungsfenster in der Oberfläche bearbeiten, mit Step-up und Protokoll (nicht Teil von #623).
- `GEPLANT` PDF, Druck, Importe und Bilder im Reiter Jobs. Sie laufen heute in der Anfrage und haben keine Warteschlange, die man messen könnte.
- `GEPLANT` Langsame Abfragen. `pg_stat_statements` ist vorerst ausgeschaltet.
- `GEPLANT` Speicherbedarf der Dateien je Department. Die Uploads liegen in mehreren Ordnerstrukturen, eine Summe je Department gibt es noch nicht.
