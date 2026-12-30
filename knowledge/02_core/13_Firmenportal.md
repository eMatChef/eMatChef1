# 13 Firmenportal

Firmen (Lieferanten, Reparaturbetriebe) arbeiten mit eigenem Firmenkonto in eMatChef. Stand Code 2026-12-18. Fachdetails: `docs/supplier/supplier-portal.md` (Modell, Phasen), `docs/supplier/reparaturen-firmen.md` (Reparaturen, Entscheide PO 14.12.2026), `docs/supplier/plan.md` (Pakete 0–15).

## Verantwortung und Grenzen

- `ENTSCHIEDEN` (`docs/supplier/supplier-portal.md`) Das Firmenportal ist die Linie «Supplier B2B». Es ist getrennt vom Department-Bestand und von der J+S-Liste. Die Firma schreibt nie direkt in den Bestand eines Departments; der Materialwart importiert bewusst.
- `ENTSCHIEDEN` (Entscheid PO, 14.12.2026) Offene Wahl: Vereine und Firmen wählen frei, mit wem sie arbeiten; keine Exklusivität, bevorzugte Partner sind Favoriten.

## Konto, Rollen, Zugriff

- `IMPLEMENTIERT` Firma: `Entity/SupplierCompany.php` mit Status `pending`/`active`/`suspended` und Capabilities `catalog`, `delivery`, `templates`, `repairs`, `operator`.
- `IMPLEMENTIERT` Mitarbeitende sind normale Benutzer mit `Entity/SupplierMembership.php` (Rolle `admin` oder `member`); bei aktiver Mitgliedschaft erhalten sie `ROLE_SUPPLIER`. Ein Benutzer kann zugleich in Departments und in mehreren Firmen sein. Weitere Mitarbeitende fügt der Firmen-`admin` über Team oder Join-Code hinzu.
- `IMPLEMENTIERT` Zugriff auf `/api/supplier-companies/{companyId}/…` prüft `Security/Voter/SupplierCompanyVoter.php`; Frontend unter `/supplier/:companyId` (`frontend/src/views/supplier/`: Dashboard, Profil, Team, Katalog, Vorlagen, Lieferungen, Reparaturen, Reparaturvorlagen).
- `IMPLEMENTIERT` (Entscheid PO, 14.12.2026, PR #463) Firmen legen der Superadmin oder Org-/Suborg-Admins an (`Controller/SupplierCompanyAdminController.php`, `/api/admin/supplier-companies`; Frontend `views/SupplierCompaniesAdminView.vue` unter Verwaltung → Firmen). Keine Selbstregistrierung. Die Firma ist sofort aktiv und plattformweit sichtbar; Org-/Suborg-Admins bearbeiten und sperren nur Firmen ihrer Organisation, entsperren nur der Superadmin.

## Funktionen

| Bereich | Stand | Beleg |
| --- | --- | --- |
| Katalog, Material-Vorlagen, globale Freigabe | `IMPLEMENTIERT` | `SupplierCatalogItemController`, `SupplierMaterialTemplateController`, `SupplierGlobalReviewController` (`/api/admin/supplier-global-review`) |
| Lieferungen/Übergaben mit Seriennummern, Import durch den MW | `IMPLEMENTIERT` | `SupplierDeliveryController`, `DepartmentSupplierDeliveryController` (`/api/departments/{id}/supplier-deliveries/{deliveryId}/import`) |
| Shop für `mw`/`dc` (Katalog, Vorlagen, Übergaben, Merkliste) auf `shop.ematchef.ch`, nur angemeldet (Entscheid PO, 2026-12-30); kein Menüpunkt in der App. Bei mehreren berechtigten Departments Auswahl; sie gilt im ganzen Shop, auch für den Warenkorb, und ändert das gemerkte Department der App nicht | `IMPLEMENTIERT` | `ShopHomeView`, `components/supplier/SupplierShopPanel.vue`, `DepartmentSupplierShopController` (`/api/departments/{id}/supplier-shop`) |
| Hinweis an das Department, dass eine Übergabe wartet | fehlt: weder Nachricht noch E-Mail; offene Übergaben zeigt nur der Reiter im Shop | – |
| Reparaturen: Werkstatt-Ticket an Firma, Datenminimierung | `IMPLEMENTIERT` | `SupplierRepairController`, `Service/Supplier/SupplierRepairTicketService` (Firma sieht Material, Schaden, Fotos, Kontakt; keine Aktivität, keine Teilnehmenden) |
| Nur aktive Firmen mit `repairs` erhalten Aufträge | `IMPLEMENTIERT` (PR #441) | `DepartmentSupplierShopController` `/repair-companies`, `WorkshopController` |
| Firmen-API für Firmen mit eigenem Tool, Zugriffsschlüssel je Firma ([docs/supplier/firmen-api.md](../../docs/supplier/firmen-api.md)) | `IMPLEMENTIERT` (#433) | `PublicSupplierApiController`, `SupplierApiKeyService` |
| Favoriten Verein ↔ Firma, je Richtung, ohne Bestätigung | `IMPLEMENTIERT` (PR #442) | `Entity/SupplierFavorite.php`, `/repair-companies/{companyId}/favorite`, `SupplierCompanyController` `/{id}/favorite-departments` |
| Konditionen je Favorit der Firma (Rabatt in % auf Reparaturpreise, Standard-Kostendach als Vorschlag); Katalog und Vorlagen mit Sichtbarkeit `departments` nur für Favoriten | `IMPLEMENTIERT` (#432) | `SupplierFavoriteService`, `SupplierShopService`, `SupplierRepairTemplateService` |
| Eigene Reparaturvorlagen der Firma (Zeltblatt kopieren und bearbeiten) | `IMPLEMENTIERT` (PR #444) | `SupplierRepairTemplateController`, `repair_template.owner_supplier_company_id` |
| Operator (eigener Vermietungsbetrieb mit verknüpftem Department) | Capability und `linked_department_id` vorhanden (Paket 7); Vermietungsbetrieb als Ablauf nicht umgesetzt | `docs/supplier/plan.md` |

## Geplant

- `GEPLANT` (`docs/supplier/reparaturen-firmen.md`) Sammelauftrag über mehrere Tickets mit Kostendach; Bilder und Diagramm-Markierungen eigener Vorlagen im Portal bearbeiten; Übernahme in die Buchhaltung des Vereins.

## Invarianten

- Die Firma sieht nur, was ihr zugewiesen ist; Department-Daten verlassen das Department nur über die dafür gebauten Endpunkte (Lieferung, Reparaturauftrag).
- Firmenrollen (`admin`/`member`) sind keine Department-Rollen und keine Adminrollen ([01](./01_Benutzer-Rollen-und-Zugriffspruefung.md#rollenkatalog-zielbild-entscheid-po-2026-10-25)).
