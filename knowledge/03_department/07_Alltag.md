# 07 Alltag

Aufgaben (Inventar, Druck), Werkstatt, Nachrichten, Benachrichtigungen, Statistik, Suche. Gilt, wie es ist; kein Vergleich mit dem Grossanlass (Entscheid PO, 2026-10-27, [README](./README.md)). Aus Controllern, Seiten und Entities zusammengestellt, nicht im Detail geprüft.

## Zielbild

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Das Department bleibt, wie es ist.

## Fachlicher Ablauf

1. **Aufgaben:** Inventuren und Druckaufgaben (Etiketten) werden angelegt, bearbeitet und abgeschlossen (Status `open`, `in_progress`, `completed`, `cancelled`). Eine Inventur läuft in drei Schritten: Umfang wählen, Ort für Ort zählen (mit Scan), Abweichungen prüfen und abschliessen. Die Druckseite hat die Tabs Druckkorb, Layouts und «Meine Drucker»; ohne Drucker sieht, wer Drucker verwalten darf, nur «Meine Drucker» mit «Drucker anlegen». Beim Anlegen wählt man zuerst Etikettendrucker oder Tinten-/Laserdrucker; je Art gibt es einen Standard, dazu entstehen ein Startlayout und ein Testdruck. Gedruckt wird immer als PDF in Etikettengrösse über den Treiber, USB dient nur zum Erkennen des Modells. Im Druckdialog wählt man bei Etikettendruckern das Band samt Länge bei Endlosband, dazu einen Stil (Kiste, Regal/Gestell, Material gross, Material klein, Karte), der sich der Etikettengrösse anpasst und nach Art des Eintrags vorgewählt ist. Text, Zusatzzeile und Schrift gelten nur für diesen Druck. Nach dem Drucken aus dem Druckkorb fragt die App «Hat es geklappt?» und markiert erst bei Ja als gedruckt.
2. **Werkstatt:** Ein Ticket wird für ein defektes Teil angelegt, bekommt Phase und Status (`open`, `in_progress`, `waiting_parts`, `completed`, `cancelled`), kann einem Lieferanten zugeschickt werden; verwendete Teile lassen sich bestellen und empfangen.
3. **Nachrichten:** Das Postfach des Departments zeigt Nachrichten, gesendete Nachrichten und Statusmeldungen der Aktivitäten.
4. **Statistik und Suche:** Kennzahlen und eine globale Suche.

## Fachliche Regeln

- `IMPLEMENTIERT` Werkstatt-Ticket mit Triage, Phasenwechsel, Verlauf, öffentlichem Code für das Etikett, Statistik (`WorkshopController`, `WorkshopTicket`, `WorkshopTicketHistory`, Reparaturvorlagen `DepartmentRepairTemplateController`).
- `IMPLEMENTIERT` Bei einer Kombo können nur einzelne Unterartikel in die Reparatur gehen; die Kombo ist bis zur Rückkehr oder zum Ersatz «unvollständig» ([docs/workshop](../../docs/workshop/README.md)).
- `IMPLEMENTIERT` Rechte: Werkstatt, Inventar, Postfach `dep-mw` und `dep-dc` ([02](./02_Mitglieder-und-Rollen.md)).

## Ist

- `IMPLEMENTIERT` Frontend: `TasksShellView`, `TasksInventoryView`, `TasksInventoryCountView`, `TasksPrintView`, `TasksGeneralView`, `WorkshopView`, `NotificationsCenterView`, `StatisticsView`, `GlobalSearchView`, `ContactsView`.
- `IMPLEMENTIERT` Backend: `InventoryTaskController`, `MaterialCheckController`, `PrintTaskController`, `DepartmentInboxController`, `MembershipNotificationEmailController`.

## Tests

Nicht in diesem Durchgang ausgeführt.

## Offen

- Keine fachlichen Fragen offen.
