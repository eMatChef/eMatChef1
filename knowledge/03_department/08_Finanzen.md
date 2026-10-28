# 08 Finanzen

Buchhaltung, Kostenstellen, Budget, Abschreibung, Aktivitätsrechnungen. Gilt, wie es ist; kein Vergleich mit dem Grossanlass (Entscheid PO, 2026-10-27, [README](./README.md)). Aus Controllern, Seiten und Entities zusammengestellt, nicht im Detail geprüft.

## Zielbild

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Das Department bleibt, wie es ist.

## Fachlicher Ablauf

1. **Kostenstellen** werden angelegt (auch per Bootstrap) und mit Regeln versehen.
2. **Buchungen** werden erfasst, mit Belegen, nach Jahr geführt und exportiert.
3. **Budget** je Zeile und Jahr; Vergleich mit den Ist-Werten.
4. **Abschreibung:** Vorschläge für Material.
5. **Auswertung:** Übersicht, Kosten pro Gruppe, Materialkosten, erwartete Kosten, Aktivitätsrechnung, Beschaffungs-Nachverfolgung.

## Fachliche Regeln

- `IMPLEMENTIERT` Ansehen `dep-mw`, `dep-dc`, `dep-l1` bis `dep-l3`; Verwalten nur `dep-mw` und `dep-dc` (`accounting.view`, `accounting.manage`).
- `IMPLEMENTIERT` Controller `Accounting*` (Booking, BookingReceipt, Budget, CostCenter, CostCenterRule, Amortization, Overview, GroupCosts, MaterialCosts, ExpectedCosts, ActivityInvoice, AcquisitionFollowUp), Entities `AccountingBooking`, `AccountingBudgetLine`, `AccountingCostCenter`, `AccountingCostCenterRule`, `AccountingAcquisitionFollowUp`.

## Ist

- `IMPLEMENTIERT` Frontend `views/accounting/` mit Übersicht, Buchungen, Budget, Kostenstellen, Gruppenkosten, Materialkosten, Abschreibung.

## Tests

Nicht in diesem Durchgang ausgeführt.

## Offen

- Keine fachlichen Fragen offen.
