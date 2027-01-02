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
- `IMPLEMENTIERT` Archivieren (in der UI «Deaktivieren»), Wiederherstellen, Löschen und Zusammenführen mit diesen Rechten (`DepartmentLifecycleController`, Logik in `DepartmentLifecycleService`). Beim Zusammenführen gilt die Prüfung für Quelle und Ziel; Org- und Suborgchef führen damit nur innerhalb des eigenen Baums zusammen, der Superadmin beliebig (Entscheid PO, 2026-12-20, Vorschlag übernommen).

### Archivieren

- `IMPLEMENTIERT` `archived_at`, `archived_by_user_id`, `archive_reason` am Department. Archivierte Departments nehmen keine Beitritte an (`DepartmentJoinFlowService`). Daten bleiben vollständig, Wiederherstellen ist jederzeit möglich.
- `IMPLEMENTIERT` Anzeige «löschbar ab» (`archived_at` + 12 Monate, `delete-check` liefert `deletable_from`). Wiederherstellen setzt die Frist zurück.

### Löschen

- `ENTSCHIEDEN` (Entscheid PO, 2026-12-18) Löschen erst, wenn das Department seit mindestens 12 Monaten archiviert ist.
- `ENTSCHIEDEN` (Entscheid PO, 2026-12-20, Vorschläge übernommen) Ein Admin löscht von Hand, kein automatisches Löschen. Die Frist gilt auch für den Superadmin (für Demo gibt es das Zurücksetzen). Mitgliedschaften blockieren nicht, sie werden mitgelöscht; die Benutzerkonten bleiben.
- `IMPLEMENTIERT` Blocker: nicht archiviert, Frist nicht abgelaufen (`archive_period`), Unter-Departments, Lieferungen. Bestätigung mit dem Namen. Mitgliedschaften und alles weitere am Department (Material, Aktivitäten, Gruppen, ...) fallen per `ON DELETE CASCADE` weg. Audit `department_deleted` mit Zählern. Audit-Einträge haben keinen Fremdschlüssel und bleiben erhalten.

### Zusammenführen

- `ENTSCHIEDEN` (Entscheid PO, 2026-12-18) Ein Department (Quelle) kann mit einem anderen (Ziel) zusammengeführt werden.
- `IMPLEMENTIERT` Voraussetzungen: Benutzer darf beide administrieren; keines ist ein Grossanlass; Ziel ist nicht archiviert und liegt nicht unterhalb der Quelle; die Quelle hat keine Zeilen mit zusammengesetzten Fremdschlüsseln (Grossanlass-Personalplanung, Helfende).
- `IMPLEMENTIERT` Vorschau `GET /api/departments/{id}/merge-check?target=…` (Zähler, Konflikte, Blocker), dann `POST /api/departments/{id}/merge` mit `target_id` und `confirm_name` (Name des Ziels), in einer Transaktion.
- `IMPLEMENTIERT` Was wechselt, bestimmt der DB-Katalog: jede einspaltige Fremdschlüsselspalte auf `department(id)` und jede weitere Spalte `*department_id` (z. B. `public_code`, `print_layout`, `department_calendar_period`). Damit wechseln Mitglieder, Unter-Departments, Material mit IDs und QR-Codes, Kategorien, Lager, Fahrzeuge, Vorlagen, Aktivitäten mit Verlauf, Buchungen, Kostenstellen, Budget, Beitrittsanfragen, Nachrichten, Lieferungen, MiData-Zuordnung und Teilnahme an Grossanlässen. Neue Tabellen sind automatisch dabei.
- `ENTSCHIEDEN` (Entscheid PO, 2026-12-20, Vorschläge übernommen) Bei Doppelten gewinnt das Ziel. Mitglied in beiden: die Mitgliedschaft (Rolle) im Ziel bleibt; war die Quelle primär, wird das Ziel primär. Chef derselben Rolle in beiden: der Chef des Ziels bleibt, der der Quelle wird normales Mitglied. Die MiData-Zuordnung geht zum Ziel mit.
- `IMPLEMENTIERT` Umsetzung «Ziel gewinnt» generisch über die eindeutigen Indizes: Zeilen der Quelle, die nach dem Wechsel einen Index verletzen würden (z. B. Einstellung mit gleichem Schlüssel, Mitgliedschaft derselben Person), fallen weg. Ausnahmen vorher: Chef-Markierung (s. oben) und Gestelle mit gleichem Namen am selben Lagerort (bekommen den Namen der Quelle als Zusatz).
- `IMPLEMENTIERT` Danach ist die Quelle leer, archiviert, mit `department.merged_into_id` auf das Ziel und dem Grund «Zusammengeführt in …»; löschbar nach der normalen Frist.
- `IMPLEMENTIERT` Alte Audit-Einträge und das Mail-Protokoll (`log_system_mail`) bleiben bei der Quelle; der Verlauf des Departments (`log_dep_member`) wechselt wie der übrige Verlauf zum Ziel. Neu `department.merged` bei Quelle und Ziel mit Zählern und Konflikten.

### Zurücksetzen

- `IMPLEMENTIERT` Zurücksetzen von Datenbank oder Aktivitäten (`reset-db`, `reset-activities`) für Entwicklung und Demo, kein Abschluss.

## Ist

- Wie oben unter `IMPLEMENTIERT`. UI: Department bearbeiten → Abschnitt «Deaktivieren, zusammenführen und löschen» (`DepartmentModal.vue`).

## Tests

- `tests/Integration/DepartmentLifecycleIntegrationTest.php`: Frist, Löschen mit Mitgliedern, Zusammenführen (keine Fremdschlüsselspalte zeigt danach auf die Quelle, Konflikte).
- `tests/Service/Admin/AdminDepartmentScopeAuthorizationTest.php`: Rechte für Deaktivieren, Löschen und Zusammenführen.

## Offen

- Optional später: Hinweis an Superadmin bzw. Orgchef, wenn ein Department löschbar wird.
- Der frühere Entscheid «Das Department braucht kein Archiv» (2026-10-30) ist durch die Entscheide vom 2026-12-07 und 2026-12-18 ersetzt.
