# 06 Einrichtung

Einstellungen, Module, Zeit, Kategorien, Lagerorte, Adressen, fixe Daten, Infoscreens, Druck, öffentliche Materialseite. Gilt, wie es ist; kein Vergleich mit dem Grossanlass (Entscheid PO, 2026-10-27, [README](./README.md)). Aus Controllern, Seiten und Entities zusammengestellt, nicht im Detail geprüft.

## Zielbild

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Das Department bleibt, wie es ist. Adressen und Karte: [02_core/04](../02_core/04_Karte-und-Adressen.md); Lagerorte: [03](./03_Material-aufbauen.md).

## Fachlicher Ablauf

1. Ein `dep-mw` oder `dep-dc` richtet das Department über die Einstellungen ein: Module, Zeit, Kategorien, Mein Department (Beitritts-Code, fixe Daten, Lagerorte, Rechnungsadresse, Infoscreens, öffentliche Materialseite), Druck, Add-ons.
2. Danach pflegt er Benutzer, Gruppen, Benutzerkarten, Vorlagen und Import.

## Fachliche Regeln

- `IMPLEMENTIERT` Einstellungen als Schlüssel-Wert je Department (`DepartmentSetting`, `DepartmentSettingController`, Gruppen per Präfix).
- `IMPLEMENTIERT` Fixe Daten und Kalenderperioden (`DepartmentCalendarPeriod`, `docs/setting/fixe-daten.md`).
- `IMPLEMENTIERT` Kategorien (`CategoryController`), Adressen (`AddressController`), Druckeinstellungen (`DepartmentPrintSettingsController`, `DepartmentPrintLayoutController`), Infoscreens (`DepartmentDisplay*Controller`, [04/09](../04_grossanlass/09_Infoscreen-und-Displays.md)).
- `IMPLEMENTIERT` Rechte: Adressen, Kalender, Infoscreens und Druckkatalog `dep-mw` und `dep-dc` ([02](./02_Mitglieder-und-Rollen.md)).

## Ist

- `IMPLEMENTIERT` Frontend: `SettingsView` mit den Reitern `module`, `zeit`, `categories`, `my-department/join-code`, `fixed-dates`, `display-screens`, `storage-locations`, `billing-address`, `public-material-page`, `print`, `user-karten`, `addons`, `users`, `groups`, `storage`, `media`, `templates`, `material-import`, `supplier-deliveries`.

## Tests

Nicht in diesem Durchgang ausgeführt.

## Offen

- Keine fachlichen Fragen offen.
