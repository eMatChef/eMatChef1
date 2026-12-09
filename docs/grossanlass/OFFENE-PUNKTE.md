# Grossanlass: offene Punkte und bekannte Abweichungen

Stand: 07.12.2026. Nur dokumentiert, nicht behoben. Der Arbeitsvorrat des Grossanlasses steht in [knowledge/04_grossanlass/12](../../knowledge/04_grossanlass/12_Umsetzungsstand-und-Plan.md).

## Nicht getestet

- **Zeitfenster-Ring bei einem Bauauftrag.** Der Ring im Gantt (`Einsätze planen`) soll den zentralen Auftragsdialog direkt auf «Grunddaten» öffnen (`openWindowFromBelegung`). In der Demo gibt es Ringe nur an Bereichen (Unterressorts); diese öffnen den Bereichsdialog. Für einen Browser-Test fehlt ein Bauauftrag mit sichtbarem Zeitfenster-Ring.

## Schema

- `doctrine:schema:validate` (Stand 09.12.2026, frische Datenbank mit allen Migrationen): Mapping und Datenbank grün. Die Ausdrucksindizes `uniq_ga_skill_dept_name` und `uniq_ga_ext_source_name` über `(department_id, lower(name))` blendet `App\Doctrine\KnownExpressionIndexSchemaManagerFactory` bei der Introspektion aus; sie bleiben in der Datenbank, `schema:update` und `migrations:diff` wollen sie nicht mehr löschen. Die Tabelle `display_deleted_id` (nur per SQL gepflegt) ist über `schema_filter` ausgenommen. Neue Ausdrucksindizes gehören in die Migration und in die Liste der Factory; `SchemaMatchesMappingTest` prüft beides.
- Die früheren Abweichungen zwischen `mvdb` und einer frischen Datenbank (Migrationen vom Oktober) sind mit dem Neuaufbau (neues Ausgangsschema, `mvdb_neu`) hinfällig.
