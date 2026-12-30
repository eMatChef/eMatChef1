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
| Shop für `mw`/`dc` (Katalog, Vorlagen, Übergaben, Anfragen) auf `shop.ematchef.ch`, nur angemeldet (Entscheid PO, 2026-12-30); kein Menüpunkt in der App. Bei mehreren berechtigten Departments ist das Primärdepartment vorgewählt (Entscheid PO, 2026-12-30), ausser ein Link aus der App nennt eines oder im laufenden Besuch ist ein anderes gewählt; ohne Bestellrecht im Primärdepartment wählt man selbst. Die Auswahl gilt im ganzen Shop, auch für den Warenkorb, und ändert das gemerkte Department der App nicht | `IMPLEMENTIERT` | `ShopHomeView`, `components/supplier/SupplierShopPanel.vue`, `DepartmentSupplierShopController` (`/api/departments/{id}/supplier-shop`) |
| Bestellanfragen aus dem Shop-Warenkorb, siehe [unten](#bestellanfragen) | `IMPLEMENTIERT` (#594) | `SupplierOrderController`, `Service/Supplier/SupplierOrderService.php` |
| Hinweis an das Department, dass eine Übergabe wartet | fehlt: weder Nachricht noch E-Mail; offene Übergaben zeigt nur der Reiter im Shop | – |
| Reparaturen: Werkstatt-Ticket an Firma, Datenminimierung | `IMPLEMENTIERT` | `SupplierRepairController`, `Service/Supplier/SupplierRepairTicketService` (Firma sieht Material, Schaden, Fotos, Kontakt; keine Aktivität, keine Teilnehmenden) |
| Nur aktive Firmen mit `repairs` erhalten Aufträge | `IMPLEMENTIERT` (PR #441) | `DepartmentSupplierShopController` `/repair-companies`, `WorkshopController` |
| Firmen-API für Firmen mit eigenem Tool, Zugriffsschlüssel je Firma ([docs/supplier/firmen-api.md](../../docs/supplier/firmen-api.md)) | `IMPLEMENTIERT` (#433) | `PublicSupplierApiController`, `SupplierApiKeyService` |
| Favoriten Verein ↔ Firma, je Richtung, ohne Bestätigung | `IMPLEMENTIERT` (PR #442) | `Entity/SupplierFavorite.php`, `/repair-companies/{companyId}/favorite`, `SupplierCompanyController` `/{id}/favorite-departments` |
| Konditionen je Favorit der Firma (Rabatt in % auf Reparaturpreise, Standard-Kostendach als Vorschlag); Katalog und Vorlagen mit Sichtbarkeit `departments` nur für Favoriten | `IMPLEMENTIERT` (#432) | `SupplierFavoriteService`, `SupplierShopService`, `SupplierRepairTemplateService` |
| Eigene Reparaturvorlagen der Firma (Zeltblatt kopieren und bearbeiten) | `IMPLEMENTIERT` (PR #444) | `SupplierRepairTemplateController`, `repair_template.owner_supplier_company_id` |
| Operator (eigener Vermietungsbetrieb mit verknüpftem Department) | Capability und `linked_department_id` vorhanden (Paket 7); Vermietungsbetrieb als Ablauf nicht umgesetzt | `docs/supplier/plan.md` |

## Bestellanfragen

`IMPLEMENTIERT` (2026-12-30, Entscheid PO, #594, Migration `Version20261230180000`, Tabelle `supplier_order`): Der Checkout im Shop ([02](./02_Public-Codes-und-QR.md#ein-warenkorb-und-ein-checkout-für-den-ganzen-shop)) schickt je Firma eine Anfrage. Die Firma bestätigt Preis und Lieferung, bezahlt wird direkt bei ihr.

- **Momentaufnahme:** Artikel, Menge, Preis, Kontakt, Adresse und Bemerkung sind kopiert; spätere Änderungen am Katalog wirken nicht. Die Nummer `BA-<Jahr>-<Zufall>` kommt aus der ID. Beträge nur in Franken: Ein Artikel in anderer Währung gilt als «Preis auf Anfrage».
- **Stand:** `requested` → `confirmed`, `offered` oder `declined`. Bestätigt die Firma zu den angefragten Preisen, ist die Bestellung verbindlich. Ändert sie einen Preis, nennt sie den Preis zu «Preis auf Anfrage» oder verlangt sie Lieferkosten, wird daraus ein Angebot (`offered`), das das Department annehmen muss. Bis zur Bestätigung kann das Department stornieren (`cancelled`) und die Firma ablehnen.
- **Preis:** `ENTSCHIEDEN` (PO, 2026-12-30) Die Firma darf den Preis genau einmal anpassen, bei ihrer Antwort; verbindlich wird er erst, wenn das Department annimmt. Ein gesendetes Angebot ist fest, die Firma kann es nur noch zurückziehen (gilt als abgelehnt). Auch in der Übergabe gilt der vereinbarte Stückpreis, egal was die Firma schickt; nicht bestellte Artikel brauchen eine eigene Übergabe.
- **Lieferung:** Mit der Bestätigung entsteht eine Übergabe (`SupplierDelivery`) mit der Nummer der Anfrage als Referenz, als Entwurf: Die Firma ergänzt Seriennummern und übermittelt sie, das Department übernimmt sie wie bisher ins Material. Hat die Firma den Bereich `delivery` nicht, ist die Übergabe sofort übermittelt.
- **Rechte:** Department `supplier_shop.use`, Firma Zugriff mit Bereich `catalog`; beide sehen nur eigene Anfragen (`/api/departments/{id}/supplier-orders`, `/api/supplier-companies/{id}/orders`, Oberfläche «Bestellungen» im Shop und `SupplierOrdersView`).
- **Meldungen** (`SupplierOrderNotifier`, Vorlage `supplier_order.notification`): An die Firma bei neuer Anfrage, angenommenem Angebot und Storno, an ihre hinterlegte Adresse, sonst an ihre Personen. An die bestellende Person beim Absenden und bei jeder Antwort, dann auch als Nachricht in der App mit Knopf «Angebot ansehen» bzw. «Bestellung ansehen». Das Ziel folgt aus Art und Bestellung der Nachricht (`order` in `InboxMessageService::toUserMessageArray`), nie aus ihrem Text.
- **Nicht erreichbar:** Ohne Adresse mit E-Mail und ohne Person sagt der Warenkorb das vor dem Absenden, die Artikel werden nicht gesendet.
- **Ohne Bestellung:** «Schon gekauft» im Katalog übernimmt einen Artikel wie früher aus der Merkliste direkt ins Material.

Am 2026-12-30 ausgeführt, grün: `tests/Integration/SupplierOrderIntegrationTest.php`, `SupplierOrderAnswer.spec.ts`, `ShopCartView.spec.ts`.

## Geplant

- `GEPLANT` (`docs/supplier/reparaturen-firmen.md`) Sammelauftrag über mehrere Tickets mit Kostendach; Bilder und Diagramm-Markierungen eigener Vorlagen im Portal bearbeiten; Übernahme in die Buchhaltung des Vereins.

## Invarianten

- Die Firma sieht nur, was ihr zugewiesen ist; Department-Daten verlassen das Department nur über die dafür gebauten Endpunkte (Bestellanfrage, Lieferung, Reparaturauftrag).
- Firmenrollen (`admin`/`member`) sind keine Department-Rollen und keine Adminrollen ([01](./01_Benutzer-Rollen-und-Zugriffspruefung.md#rollenkatalog-zielbild-entscheid-po-2026-10-25)).
