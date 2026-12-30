# 09 Zusammenarbeit

Lieferfirmen, Lieferanten-Shop, Lieferungen, Nutzung von Material. Gilt, wie es ist; kein Vergleich mit dem Grossanlass (Entscheid PO, 2026-10-27, [README](./README.md)). Aus Controllern, Seiten und Entities zusammengestellt, nicht im Detail geprüft.

## Zielbild

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Das Department bleibt, wie es ist. Ausleihe zwischen Departments (Offenstellen, Anfragen) ist eine spätere Erweiterung ([02_core/07](../02_core/07_Material-Bestand-und-Chargen.md)).
- `ENTSCHIEDEN` (Entscheid PO, 2026-12-14) Reparaturen mit Firmen: offene Wahl; Vereine (pro Department) und Firmen markieren sich gegenseitig unabhängig als Favoriten, ohne Anfrage/Annahme; Aufträge an jede aktive Firma möglich (Firma kann «nur Favoriten» einstellen); Firmen pflegen eigene Reparaturvorlagen und Preise, auch für fremde Marken; der Weg zur Firma führt immer über Defektmeldung → Werkstatt-Ticket → Entscheid MW → Auftrag; Freigabe durch den MW nur bei Überschreitung des Kostendachs; Rechnung der Firma als PDF am Auftrag; Firmenportal plus allgemeine Firmen-API. Firmen anlegen dürfen auch Org- und Suborg-Admins (Firma sofort aktiv, Superadmin kann sperren; Org/Suborg bearbeiten nur selbst angelegte Firmen); keine Selbstregistrierung. Details: [docs/supplier/reparaturen-firmen.md](../../docs/supplier/reparaturen-firmen.md).

## Fachlicher Ablauf

1. **Lieferant finden:** Das Department sucht auf `shop.ematchef.ch` (angemeldet) Firmen, Kataloge, Reparaturfirmen, Vorlagen.
2. **Übernehmen:** Katalog und Vorlagen werden importiert; Lieferungen (Entwurf, eingereicht, importiert, storniert) werden eingebucht.
3. **Lieferfirma:** Eine Lieferfirma hat ein eigenes Portal mit Profil, Team, Katalog, Lieferungen, Vorlagen, Reparaturen und Reparaturvorlagen.

## Fachliche Regeln

- `IMPLEMENTIERT` Shop und Lieferungen für `dep-mw` und `dep-dc` (`supplier_shop.use`, `supplier_deliveries.view`).
- `IMPLEMENTIERT` Lieferfirmen mit eigenen Rollen (`SupplierMembership`), globale Prüfung (`AdminSupplierGlobalReview`); `docs/supplier/supplier-portal.md`.
- `IMPLEMENTIERT` Materialnutzung je Department (`DepartmentMaterialUsageController`).

## Ist

- `IMPLEMENTIERT` Backend: `DepartmentSupplierShopController`, `DepartmentSupplierDeliveryController`, `Supplier*Controller`, `SupplierCompany`, `SupplierCatalogItem`, `SupplierDelivery`.
- `IMPLEMENTIERT` Frontend: `ShopHomeView` mit `SupplierShopPanel` (Shop-Host), `views/supplier/`.
- `GEPLANT` Ausleihe zwischen Departments (Offenstellen im Department, Suche und Anfrage): im Code nicht vorhanden ([02_core/07](../02_core/07_Material-Bestand-und-Chargen.md)).
- `GEPLANT` Favoriten Department ↔ Firma, Firmen-eigene Reparaturvorlagen, Reparaturauftrag mit mehreren Tickets und Kostendach, Firmen-API ([docs/supplier/reparaturen-firmen.md](../../docs/supplier/reparaturen-firmen.md)).

## Tests

Nicht in diesem Durchgang ausgeführt.

## Offen

- Keine fachlichen Fragen offen.
