# Migrationspfad zum Schema des Neuaufbaus

Issue #329. Gilt für die einmalige Umstellung von Dev, Staging und Prod auf die Basismigration `Version20261026120000`.

## Ausgangslage

- `backend/migrations/` enthält nur noch die Basismigration. Die 294 früheren Migrationen liegen in `backend/migrations-archive/` und sind nicht mehr in `migrations_paths`.
- Bestehende Datenbanken (Stand develop: 285 Migrationen, staging: 241, prod: 210) haben das alte Schema. Die Basismigration legt alle Tabellen neu an und scheitert dort.
- Das neue Schema ist nicht nur breiter, sondern inhaltlich anders: IDs nach Präfix-Register (`VARCHAR(25)`, alte IDs haben 12 Zeichen ohne Präfix), neue Rollenkürzel, zentrale Tabelle `public_code` mit 18-stelligen Codes und Prüfzeichen (alte Codes bis 64 Zeichen, ohne Prüfzeichen). Alte Daten bestehen `app:integrity:check` nicht, alte QR-Etiketten lösen nicht mehr auf.
- Der Entrypoint führt beim Start `doctrine:migrations:migrate` aus. Ein Merge nach develop deployt sofort auf Dev.

## Optionen

| Option | Vorgehen | Aufwand | Risiko |
| --- | --- | --- | --- |
| A: Neu aufbauen | Sicherung, Schema leeren, Basismigration, Startdaten (Demo-Seed oder Superadmin) | ca. 1 Tag für alle drei | Daten der Umgebung sind weg (nur noch in der Sicherung) |
| B: Daten übernehmen | Transfer-Skript: alte DB lesen, IDs neu vergeben und alle Fremdschlüssel umschlüsseln, Rollen abbilden, QR-Codes neu ausgeben | 4 bis 6 Tage je nach Umfang, plus Probeläufe auf Kopien | Fehler in der Umschlüsselung, gedruckte Etiketten müssen ersetzt werden |
| C: Basismigration als angewendet markieren | `doctrine:migrations:version --add` nach Schema-Abgleich | klein | Nicht machbar: IDs, Rollen und Codes passen nicht zum neuen Code |

**Empfehlung:** A für Dev und Staging (Demo-Seed). Für Prod A, sofern dort keine echten Daten liegen, die nicht neu erfasst werden können; sonst B nur für Prod.

**Entscheid PO (2026-12-06):** Option A für alle drei Umgebungen. Auf Prod liegen keine aktiven Daten; alles ist ersetzbar, auch die Benutzer.

## Schutz im Entrypoint

`backend/docker/check-schema-generation.php` läuft vor `migrate`. Findet es alte Einträge in `doctrine_migration_versions` ohne die Basismigration, bricht der Start mit `[schema-check] ABBRUCH` ab. Die Datenbank bleibt unverändert. Leere Datenbanken und Datenbanken mit der Basismigration starten normal.

Lokal betrifft das jede DB, die noch das alte Schema hat (z. B. die alte `mvdb`): Der Backend-Container startet dann nicht, statt sie anzufassen. Lokal auf eine DB mit neuem Schema zeigen (z. B. `mvdb_neu`) oder sie mit dem Skript umstellen.

## Erfahrungen vom Cutover auf Dev (2026-12-06)

- Auf dem Server fehlte `EMATCHEF_ENV_NAME: "develop"` in `docker-compose.override.yml`; ohne diese Variable sind die Demo-Befehle gesperrt. Das Skript prüft das jetzt vor dem Leeren. Für Staging `EMATCHEF_ENV_NAME: "staging"` vorher ergänzen.
- Der Symfony-Cache `var/cache/prod` stammte noch vom alten Code, weil CD am Schema-Check abgebrochen hatte. Das Skript baut ihn jetzt nach der Basismigration neu auf.
- Ergebnis Dev: Basismigration angewendet, vier Demo-Szenarien synchron, `app:integrity:check` «Integrität OK».

## Ablauf je Umgebung (Option A)

Skript: `deploy/neuaufbau-cutover.sh`, auf dem Server im Deploy-Verzeichnis.

1. Code mit der Basismigration liegt auf dem Server (Dev: Merge nach develop; Staging: Release-PR mit `/fast-forward`; Prod: Production-PR). Das CD-Deployment ist danach rot mit `[schema-check] ABBRUCH`; die alte DB ist unverändert.
2. Probelauf (nur Sicherung und Wiederherstellungsprobe):
   `COMPOSE_PROJECT=ematchef-develop bash deploy/neuaufbau-cutover.sh --dry-run`
3. Umstellung:
   - Dev und Staging: `COMPOSE_PROJECT=ematchef-develop bash deploy/neuaufbau-cutover.sh --seed demo` (Staging: `ematchef-staging`)
   - Prod: `COMPOSE_PROJECT=ematchef-prod bash deploy/neuaufbau-cutover.sh --seed superadmin --email <adresse>`
   Das Skript sichert die DB mit `pg_dump` nach `~/ematchef-backups/`, spielt die Sicherung zur Probe in eine Hilfs-DB ein und vergleicht Tabellen und Migrationen, fragt dann nach dem Projektnamen, leert das Schema, startet das Backend (Basismigration), spielt die Startdaten ein und prüft mit `doctrine:migrations:status` und `app:integrity:check`.
4. CD-Workflow erneut starten, damit Cache und Frontend sauber laufen.
5. Sichtprüfung: Anmeldung, je Demo-Szenario eine Seite (Dev/Staging) bzw. Anmeldung Superadmin (Prod).

Danach enthält `doctrine_migration_versions` genau die Basismigration; spätere Migrationen kommen normal dazu.

Für Prod zusätzlich vorher: Probelauf auf einer Kopie (Dump von Prod in eine lokale DB einspielen, Skript mit `COMPOSE_PROJECT` der lokalen Umgebung laufen lassen) und die Sicherung vom Server herunterladen.

## Zurück auf den alten Stand

1. Code der Umgebung auf den Stand vor dem Neuaufbau zurücksetzen (Revert des Merges bzw. Branch auf den alten Commit).
2. Backend stoppen, Schema leeren: `DROP SCHEMA public CASCADE; CREATE SCHEMA public AUTHORIZATION mvuser;`
3. Sicherung einspielen: `docker compose -p <projekt> exec -T db pg_restore -U mvuser -d mvdb --no-owner --exit-on-error < <dump>`
4. Backend starten; `migrate` findet nichts Neues.
