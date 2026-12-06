# 09 Zusammenarbeit

Lieferfirmen, Lieferanten-Shop, Lieferungen, Nutzung von Material. Gilt, wie es ist; kein Vergleich mit dem Grossanlass (Entscheid PO, 2026-10-27, [README](./README.md)). Aus Controllern, Seiten und Entities zusammengestellt, nicht im Detail geprüft.

## Zielbild

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Das Department bleibt, wie es ist. Ausleihe zwischen Departments (Offenstellen, Anfragen) ist eine spätere Erweiterung ([02_core/07](../02_core/07_Material-Bestand-und-Chargen.md)).

## Fachlicher Ablauf

1. **Lieferant finden:** Das Department sucht im Lieferanten-Shop Firmen, Kataloge, Reparaturfirmen, Vorlagen.
2. **Übernehmen:** Katalog und Vorlagen werden importiert; Lieferungen (Entwurf, eingereicht, importiert, storniert) werden eingebucht.
3. **Lieferfirma:** Eine Lieferfirma hat ein eigenes Portal mit Profil, Team, Katalog, Lieferungen, Vorlagen, Reparaturen und Reparaturvorlagen.

## Fachliche Regeln

- `IMPLEMENTIERT` Shop und Lieferungen für `dep-mw` und `dep-dc` (`supplier_shop.use`, `supplier_deliveries.view`).
- `IMPLEMENTIERT` Lieferfirmen mit eigenen Rollen (`SupplierMembership`), globale Prüfung (`AdminSupplierGlobalReview`); `docs/supplier/supplier-portal.md`.
- `IMPLEMENTIERT` Materialnutzung je Department (`DepartmentMaterialUsageController`).

## Ist

- `IMPLEMENTIERT` Backend: `DepartmentSupplierShopController`, `DepartmentSupplierDeliveryController`, `Supplier*Controller`, `SupplierCompany`, `SupplierCatalogItem`, `SupplierDelivery`.
- `IMPLEMENTIERT` Frontend: `SupplierShopView`, `views/supplier/`.
- `GEPLANT` Ausleihe zwischen Departments (Offenstellen im Department, Suche und Anfrage): im Code nicht vorhanden ([02_core/07](../02_core/07_Material-Bestand-und-Chargen.md)).

## Tests

Nicht in diesem Durchgang ausgeführt.

## Offen

- Keine fachlichen Fragen offen.
