# 10 Abschluss

Was am Ende eines Jahres oder einer Aktivität geschieht. Gilt, wie es ist; kein Vergleich mit dem Grossanlass (Entscheid PO, 2026-10-27, [README](./README.md)). Aus Controllern, Seiten und Entities zusammengestellt, nicht im Detail geprüft.

## Zielbild

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Das Department bleibt, wie es ist.

## Fachlicher Ablauf

- Eine Aktivität endet mit dem Einlagern und dem Status `completed` ([04](./04_Aktivitaeten.md)).
- Buchungen werden nach Jahr geführt und lassen sich exportieren (`AccountingBookingController`: `/years`, `/export`).

## Fachliche Regeln

- `UNKLAR` Ein Archiv des ganzen Departments, einen Jahresabschluss oder einen Leitungswechsel-Ablauf habe ich im Code nicht gefunden (nicht belegt, nicht ausgeschlossen).
- `IMPLEMENTIERT` Zurücksetzen von Datenbank oder Aktivitäten (`reset-db`, `reset-activities`) für Entwicklung und Demo, kein Abschluss.

## Ist

- Siehe oben; nicht ermittelt, ob weitere Abschlussfunktionen bestehen.

## Tests

Nicht in diesem Durchgang ausgeführt.

## Offen

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-30) Das Department braucht kein Archiv, keinen Jahresabschluss und keinen Export des gesamten Bestands; es bleibt, wie es ist.
