# 08 Datenhaltung

## Datenbank

- `IMPLEMENTIERT` PostgreSQL 16 (`docker-compose.yml`: Image `postgres:16-alpine`, DB `mvdb`, User `mvuser`; `backend/config/packages/doctrine.yaml`: `server_version: '16'`). Zeitzone UTC (`TZ`/`PGTZ` im Compose, `date.timezone = UTC` im Backend-Image). Kein Host-Port; Zugriff über Adminer (Port 8082) oder Override `docker-compose.override.local-ports.example.yml`.
- `IMPLEMENTIERT` Verbindung über `DATABASE_URL` (Env). Produktive Zugangsdaten liegen ausserhalb des Repos.
- `IMPLEMENTIERT` Persistenz-Volume `postgres_data`; Datei-Uploads separat auf dem Backend-Dateisystem (siehe unten).

## Doctrine ORM

- `IMPLEMENTIERT` Doctrine ORM 2 mit PHP-Attribute-Mapping, `auto_mapping` auf `backend/src/Entity/` (`App\Entity`), Naming-Strategie `underscore_number_aware`; Proxy-Klassen in `prod` vorab erzeugt (`doctrine.yaml`).
- `IMPLEMENTIERT` Spalten- und Tabellennamen teils explizit (`#[ORM\Table(name: …)]`, `#[ORM\Column(name: …)]`); Tabelle `"group"` ist gequotet (`Entity/Group.php`).
- `IMPLEMENTIERT` Repositories: 24 Klassen in `backend/src/Repository/`; die meisten Zugriffe laufen über `EntityManager::getRepository(...)` mit `findOneBy`/`QueryBuilder` im Controller oder Service. Direktes SQL (`executeQuery`/`executeStatement`/`createNativeQuery`) kommt in rund 30 Dateien vor; `ENTSCHIEDEN` (`AGENTS.md`): kein neues direktes SQL, wenn Doctrine/Repository genügt.
- `IMPLEMENTIERT` Primärschlüssel sind überwiegend anwendungsseitig erzeugte 12-Zeichen-Strings (`Util/IdGenerator.php`, `EventListener/IdGeneratorSubscriber.php`, `GeneratedValue(strategy: 'NONE')`), keine UUID-/Auto-Increment-Standardstrategie. Fremdschlüssel werden oft doppelt abgebildet: Skalarspalte (`department_id`) **und** Relation (`ManyToOne`) in derselben Entity (`Entity/Activity.php`, `Entity/Group.php`, `Entity/Membership.php`); Abfragen filtern typischerweise auf die Skalarspalte.
- `IMPLEMENTIERT` Löschverhalten: z. B. `Activity.department` mit `onDelete: 'CASCADE'`, `Department.memberships` mit `cascade: persist/remove` und `orphanRemoval`. Weitere Fälle nicht einzeln geprüft.
- `IMPLEMENTIERT` Typische Spalten: `created_at`/`updated_at` (`datetime`), JSON-Spalten für flexible Konfigurationen (`Organisation.allowed_languages`, `Profile.admin_capabilities`, `Activity.invited_departments`).

## Datenzuordnung (Mandant)

Spalte `department_id` an fachlichen Tabellen, `organisation_id` am Department; keine Mandantenfilter auf Doctrine-Ebene. Details und Prüfmechanismen: [04](./04_Mandantenstruktur.md). Adressen haben Scope `department` / `supplier` / `global` (`Entity/Address.php`).

## Migrationen

- `IMPLEMENTIERT` (Neuaufbau Task 4, 2026-10-26) Doctrine Migrations: `backend/migrations/` enthält nur die Basismigration `Version20261026120000.php` (Namespace `DoctrineMigrations`, `doctrine_migrations.yaml`). Sie bildet das Schema der Entities ab (IDs `VARCHAR(25)`) und ergänzt, was das Mapping nicht beschreibt: Tabelle `display_deleted_id` (Roh-SQL im Display-Code), zwei Eindeutigkeitsindizes über `lower(name)`, 18 CHECK-Constraints und die Referenzdaten (Druckgeräte, Etikettenmedien, Reparaturvorlagen, Seiten `faq`/`landing`) mit IDs im neuen Format. Die 294 früheren Migrationen liegen unverändert in `backend/migrations-archive/` (nicht in `migrations_paths`). Die Funktion `get_materials_available_for_period` und die Tabelle `activity_pack_group_intent` (kein Aufrufer, keine Entity) entfallen. Indizes, die nur in Migrationen standen (u. a. 16 Teil-Unique-Indizes), sind als Attribute in die Entities übernommen. Prüfung: `tests/Integration/SchemaMatchesMappingTest.php` (bekannte Abweichung: die beiden `lower(name)`-Indizes).
- `IMPLEMENTIERT` Migrationen laufen automatisch beim Backend-Start (`backend/docker-entrypoint.sh`: `doctrine:migrations:migrate --no-interaction`) und in der CI gegen eine Test-DB (`.github/workflows/ci.yml`).
- `ENTSCHIEDEN` (Entscheid PO, 2026-12-06, Issue #329) Dev, Staging und Prod werden neu aufgebaut, keine Datenübernahme. Der Entrypoint bricht bei einer DB mit altem Schema ab (`docker/check-schema-generation.php`); Umstellung mit `deploy/neuaufbau-cutover.sh`, Ablauf in `docs/MIGRATIONSPFAD-NEUAUFBAU.md`.
- `IMPLEMENTIERT` Die Basismigration ist nicht umkehrbar (`down()` wirft); frühere Stände gibt es nur im Archiv.
- `ENTSCHIEDEN` (`AGENTS.md`): Schemaänderung = Entity anpassen → neue Migration → Produktivdaten bedenken → Tests; bestehende, möglicherweise angewandte Migrationen nie ändern; keine destruktive Datenänderung ohne Auftrag.
- `IMPLEMENTIERT` (Stand 2026-10-27) Mapping und Basismigration stimmen überein bis auf zwei Eindeutigkeitsindizes über `lower(name)` (`uniq_ga_skill_dept_name`, `uniq_ga_ext_source_name`; Ausdrucksindizes kennt Doctrine nicht), deshalb meldet `doctrine:schema:validate` diese zwei Abweichungen. Fremdschlüssel auf Spalten ohne Beziehung in der Entity (33, z. B. im Grossanlass) trägt `EventListener/MigrationForeignKeySchemaListener` ins Soll-Schema ein; neue Fremdschlüssel dieser Art gehören in die Migration und in diese Liste. Vier doppelte Fremdschlüssel auf `created_by_user_id`/`updated_by_user_id` (schon aus dem Mapping vorhanden) sind aus der Basismigration entfernt. Prüfung: `tests/Integration/SchemaMatchesMappingTest.php`.
- `IMPLEMENTIERT` Bestandsprüfung nach Neuaufbau und Seeds: `php bin/console app:integrity:check` (nur lesend: Rollen je Department-Typ, höchstens eine Adminrolle je Profil, IDs nach Register, QR-Prüfzeichen, keine GA-Code-Spalten).
- `UNKLAR` Der in `Service/PrimaryDepartmentService.php` genannte Unique-Index `uniq_membership_one_primary_per_user` ist weder in `backend/migrations/` noch im Archiv `backend/migrations-archive/` auffindbar.

## Dateien und weitere Speicher

| Speicher | Ort | Beleg |
| --- | --- | --- |
| Uploads (Fotos, Dokumente, Belege) | `backend/var/uploads/{departmentId}/{photos\|documents}/…` | `Service/Media/MediaStorageService.php`; Zugriff über `/media` und `MediaFileAccessService` |
| Aufbewahrung/Kompression | Commands `MediaRetentionCommand`, `MediaCompressLegacyCommand` | `backend/src/Command/` |
| JWT-Schlüssel | `backend/config/jwt/*.pem` (gitignoriert, beim Start erzeugt) | `docker-entrypoint.sh` |
| Einstellungen/Integrationen | DB-gestützte Stores (`IntegrationSettingsStore`, `MailOutboundSettingsStore`, `MediaSettingsStore`) | `Service/Integration/`, `Service/Mail/`, `Service/Media/` |
| Cache (OAuth-State-Replay u. a.) | Symfony-Cache (Standardkonfiguration; `framework.yaml` setzt keine eigene Cache-Konfiguration) | `Service/Auth/OAuthStateReplayGuard.php` (`UNKLAR`, Adapter nicht geprüft) |
| Demo-Zustand | `DemoSeedRecord`, Seeds unter `backend/data/seeds/` | `Entity/DemoSeedRecord.php` |

- `IMPLEMENTIERT` DB-Backup vor jedem Deployment: `deploy/prod-update.sh` schreibt vor dem Backend-Neustart (Migrationen) einen `pg_dump -Fc` nach `~/ematchef-backups/<COMPOSE_PROJECT_NAME>-<UTC-Zeitstempel>-<Commit>.dump` auf dem jeweiligen Server, prüft ihn mit `pg_restore --list` und bricht das Deployment bei Fehler ab. Aufbewahrung: letzte 10 automatische Dumps pro Umgebung (`EMATCHEF_BACKUP_KEEP`). Wiederherstellung: `deploy/SERVER-UPDATE.md`, Abschnitt «DB-Backup vor jedem Deployment».
- `IMPLEMENTIERT` (Issue #597) Tägliches Backup als Skript `deploy/backup.sh`: Datenbank, `.env`, Compose-Override, JWT-Schlüssel, `var/app` und `var/uploads`, auf dem Server mit restic verschlüsselt, an ein oder mehrere frei konfigurierbare Ziele; Aufbewahrung 14 Tage, 8 Wochen, 12 Monate; Meldung über einen Heartbeat, wenn es länger als 26 Stunden ausbleibt; monatliche Rückspielprobe in einen Wegwerf-Container. Ablauf und Wiederherstellung: `deploy/BACKUP.md`.
- `GEPLANT` Einrichtung auf Prod: Hetzner-Server-Backup und als zweiter Ort Hostpoint (nur nach schriftlicher Zusage), sonst eine Hetzner Storage Box. Offen ist auch die Wiederherstellungsprobe auf einem leeren Server.
- `IMPLEMENTIERT` (Issue #597) Geplante Jobs (Sicherheitsprotokoll, Mail-Protokoll, Medien-Aufbewahrung, Infoscreen-Erinnerungen) richtet `deploy/scheduled-jobs.sh cron` ein. `GEPLANT`: Einrichtung auf Prod.
- Audit-Daten: Löschung nur über `DepartmentResetService`; IP/User-Agent der Sicherheitsereignisse werden per `app:security-activity:purge-context` nach 90 Tagen geleert (Beleg: `Command/PurgeSecurityActivityContextCommand.php`, `docs/authentication-security.md`).

## Tests mit Datenbank

- `IMPLEMENTIERT` PHPUnit (`backend/phpunit.xml.dist`, `backend/tests/`, 164 Testdateien) inkl. Integrationstests (`tests/Integration`); CI migriert eine PostgreSQL-Test-DB vor dem Lauf.
- `IMPLEMENTIERT` Seeds/Demo: `Command/Demo*`, `Service/Demo/`, `Service/Bootstrap/`. `ENTSCHIEDEN`: keine DB-Resets oder Seed-Änderungen ohne Auftrag.
