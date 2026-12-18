# 10 Abschluss

Was am Ende eines Jahres, einer Aktivität oder eines ganzen Departments geschieht. Grossanlässe haben einen eigenen Abschluss ([04_grossanlass](../04_grossanlass/)) und sind hier ausgenommen.

## Zielbild

- `ENTSCHIEDEN` (Entscheid PO, 2026-12-18) Ein Department hat einen Lebenszyklus: aktiv → archiviert → gelöscht oder zusammengeführt. Zurücksetzen (Daten leeren) gibt es nur für Demo, nicht in Produktion.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Kein Jahresabschluss und kein Export des gesamten Bestands.

## Fachlicher Ablauf

- Eine Aktivität endet mit dem Einlagern und dem Status `completed` ([04](./04_Aktivitaeten.md)).
- Buchungen werden nach Jahr geführt und lassen sich exportieren (`AccountingBookingController`: `/years`, `/export`).
- Ein Department, das nicht mehr gebraucht wird, wird archiviert. Nach mindestens 12 Monaten im Archiv kann es gelöscht werden. Alternativ wird es mit einem anderen Department zusammengeführt.

## Fachliche Regeln

### Rechte

- `ENTSCHIEDEN` (Entscheid PO, 2026-12-18) Archivieren, Wiederherstellen, Löschen und Zusammenführen dürfen der Superadmin überall sowie Orgchef und Suborgchef im eigenen Department-Baum (`departments.edit` und `AdminCapabilityChecker::canAdministerDepartment`).
- `IMPLEMENTIERT` Archivieren und Wiederherstellen mit diesen Rechten (`DepartmentLifecycleController`, Entscheid PO 2026-12-07/15).
- `GEPLANT` Löschen auch für Org- und Suborgchef; heute nur Superadmin.

### Archivieren

- `IMPLEMENTIERT` `archived_at`, `archived_by_user_id`, `archive_reason` am Department. Archivierte Departments nehmen keine Beitritte an (`DepartmentJoinFlowService`). Daten bleiben vollständig, Wiederherstellen ist jederzeit möglich.
- `GEPLANT` Anzeige «löschbar ab» (`archived_at` + 12 Monate). Wiederherstellen setzt die Frist zurück.

### Löschen

- `ENTSCHIEDEN` (Entscheid PO, 2026-12-18) Löschen erst, wenn das Department seit mindestens 12 Monaten archiviert ist.
- `IMPLEMENTIERT` Löschen nur archiviert, ohne Mitgliedschaften, Unter-Departments und Lieferungen; Bestätigung mit dem Namen; der Rest am Department (Material, Aktivitäten, Gruppen, ...) fällt per `ON DELETE CASCADE` weg. Audit `department_deleted` mit Zählern. Audit-Einträge haben keinen Fremdschlüssel und bleiben erhalten.
- `GEPLANT` Frist von 12 Monaten als zusätzlicher Blocker.
- `UNKLAR` Löscht ein Admin von Hand oder das System automatisch nach Ablauf der Frist? (Vorschlag: von Hand.)
- `UNKLAR` Gilt die Frist auch für den Superadmin? (Vorschlag: ja.)
- `UNKLAR` Blockieren Mitgliedschaften das Löschen weiter, oder werden sie mitgelöscht (Benutzerkonten bleiben)? (Vorschlag: mitlöschen.)

### Zusammenführen

- `ENTSCHIEDEN` (Entscheid PO, 2026-12-18) Ein Department (Quelle) kann mit einem anderen (Ziel) zusammengeführt werden.
- `GEPLANT` Voraussetzungen: Benutzer darf beide administrieren; keines ist ein Grossanlass; Ziel ist nicht archiviert und liegt nicht unterhalb der Quelle.
- `GEPLANT` Vorschau (`merge-check`: Zähler, Konflikte, Blocker), dann Ausführung in einer Transaktion mit Bestätigung über den Zielnamen.
- `GEPLANT` Alle Daten mit Bezug auf die Quelle wechseln zum Ziel: Mitglieder, Unter-Departments, Material mit IDs und QR-Codes, Kategorien, Lager, Fahrzeuge, Vorlagen, Aktivitäten mit Verlauf, Buchungen, Kostenstellen, Budget, Beitrittsanfragen, Nachrichten, Lieferungen, Teilnahme an Grossanlässen. Bei Doppelten (Einstellungen, Reparatur- und Druckvorlagen, Kostenstellen-Regeln, GA-Teilnahme) gewinnt das Ziel; doppelte Gestellnamen bekommen den Namen der Quelle als Zusatz.
- `GEPLANT` Danach ist die Quelle leer, archiviert, mit `merged_into_id` auf das Ziel und dem Grund «Zusammengeführt in …»; löschbar nach der normalen Frist.
- `GEPLANT` Alte Audit-Einträge bleiben bei der Quelle; neu `department_merged` bei Quelle und Ziel.
- `UNKLAR` Dürfen Org- und Suborgchef nur innerhalb des eigenen Baums zusammenführen? (Vorschlag: ja; Superadmin beliebig.)
- `UNKLAR` Geht die MiData-Zuordnung der Quelle zum Ziel mit? (Vorschlag: ja.)
- `UNKLAR` Chef-Konflikt je Rolle: bleibt der Chef des Ziels und wird der Chef der Quelle normales Mitglied? (Vorschlag: ja.)

### Zurücksetzen

- `IMPLEMENTIERT` Zurücksetzen von Datenbank oder Aktivitäten (`reset-db`, `reset-activities`) für Entwicklung und Demo, kein Abschluss.

## Ist

- Archivieren, Wiederherstellen und Löschen wie oben unter `IMPLEMENTIERT`; Zusammenführen fehlt.

## Tests

Nicht in diesem Durchgang ausgeführt.

## Offen

- Die `UNKLAR`-Punkte oben (Rückmeldung PO ausstehend).
- Der frühere Entscheid «Das Department braucht kein Archiv» (2026-10-30) ist durch die Entscheide vom 2026-12-07 und 2026-12-18 ersetzt.
