# Grossanlass: offene Punkte und bekannte Abweichungen

Stand: 07.12.2026. Nur dokumentiert, nicht behoben. Der Arbeitsvorrat des Grossanlasses steht in [knowledge/04_grossanlass/12](../../knowledge/04_grossanlass/12_Umsetzungsstand-und-Plan.md).

## Nicht getestet

- **Zeitfenster-Ring bei einem Bauauftrag.** Der Ring im Gantt (`Einsätze planen`) soll den zentralen Auftragsdialog direkt auf «Grunddaten» öffnen (`openWindowFromBelegung`). In der Demo gibt es Ringe nur an Bereichen (Unterressorts); diese öffnen den Bereichsdialog. Für einen Browser-Test fehlt ein Bauauftrag mit sichtbarem Zeitfenster-Ring.

## Schema

- `doctrine:schema:validate` (geprüft 07.12.2026 auf dem lokalen Stack, `mvdb_neu`): Mapping in Ordnung. Die Datenbank weicht nur in zwei Indizes ab, die eine Migration anlegt und das Mapping nicht kennt (`uniq_ga_skill_dept_name`, `uniq_ga_ext_source_name`); `schema:update` würde sie löschen. Der frühere Fehler zum doppelten Index auf `activity_grossanlass_round_form` tritt nicht mehr auf.
- Die früheren Abweichungen zwischen `mvdb` und einer frischen Datenbank (Migrationen vom Oktober) sind mit dem Neuaufbau (neues Ausgangsschema, `mvdb_neu`) hinfällig.
