# Reparaturen mit Firmen: Favoriten, Vorlagen, Aufträge

> Konzept, Stand 14.12.2026 (Entscheide PO). Baut auf [supplier-portal.md](./supplier-portal.md) und [workshop/plan.md](../workshop/plan.md) auf.
> Markierungen: `ENTSCHIEDEN` (bindend), `GEPLANT`, `IMPLEMENTIERT`.

## 1. Ziel

Vereine (Departments) geben Material, vor allem Zelte, einfach bei einer Reparaturfirma in Auftrag. Die Firma pflegt
ihre Reparaturangebote und Preise selbst in eMatChef und bearbeitet die Aufträge im Firmenportal. Der Verein muss sein
Material nicht ein zweites Mal erfassen: Es ist schon im eMatChef-Bestand.

Vorbild für den Ablauf ist das neue Reparatur-Tool von Zelthangar/Spatz (`zelthangar-test.ch`, Screenshots vom
14.12.): Zelt wählen, beschädigte Teile markieren, Positionen mit Preis zählen oder «Rundumcheck» mit Kostendach,
mehrere Zelte zu einem Auftrag bündeln, Lieferdetails angeben, Fortschritt verfolgen.

## 2. Was es schon gibt (develop)

| Baustein | Stand |
|---|---|
| Firmenkonto `SupplierCompany`, Login über normalen User + `SupplierMembership`, Join-Code, Portal «Meine Firma» | `IMPLEMENTIERT` |
| Capability `repairs`, Firmen-Reparaturansicht, Fotos | `IMPLEMENTIERT` |
| Werkstatt-Ticket an Firma zuweisen (`assigned_to_supplier_company_id`), «an Lieferant senden» | `IMPLEMENTIERT` |
| Datenminimierung: Firma sieht Material, Schaden, Fotos, Kontakt; keine Aktivität/Teilnehmende (`SupplierRepairTicketService`) | `IMPLEMENTIERT` |
| Zeltblatt-Struktur `repair_template` (Teile, Positionen, Diagramm-Marker), nur Superadmin | `IMPLEMENTIERT` |
| Preise je Firma `supplier_repair_template` und je Department `department_repair_template` (nur Preise, keine eigene Struktur) | `IMPLEMENTIERT` |
| Material ↔ Vorlage über `material_item.repair_template_key` | `IMPLEMENTIERT` |
| Eigene Vorlagen der Firma (`repair_template.owner_supplier_company_id`, Hersteller), Kopie aus Plattform-Vorlage, Teile/Positionen im Portal bearbeiten | `IMPLEMENTIERT` (#430) |
| Reparaturauftrag mit mehreren Tickets, Kostendach, Freigabe bei Überschreitung, Rechnung als PDF (`repair_order`) | `IMPLEMENTIERT` (#431) |
| Firmen-API mit Zugriffsschlüssel je Firma ([firmen-api.md](./firmen-api.md)) | `IMPLEMENTIERT` (#433) |
| Tarif der Firma gegenüber der Plattform (`billing_tier`, `contract_until`, Notiz), nur Superadmin | `IMPLEMENTIERT` (#434) |

Lücken: Bilder und Diagramm-Markierungen eigener Vorlagen noch nicht im Portal editierbar.

## 3. Entscheide (PO, 14.12.2026)

- `ENTSCHIEDEN` **Offene Wahl.** Vereine und Firmen wählen frei, mit wem sie zusammenarbeiten. Es gibt keine
  Exklusivität und keine Vorauswahl durch die Plattform. Bevorzugte Firmen bzw. Vereine werden als Favoriten markiert (4.1).
- `ENTSCHIEDEN` **Nur aktive Firmen** (`status = active`, Capability `repairs`) können Aufträge erhalten.
- `ENTSCHIEDEN` **Die Firma pflegt ihr Angebot selbst:** Zeltmodelle bzw. Vorlagen mit Teilen, Reparaturpositionen,
  Diagramm-Markierungen, Bildern, Grundgebühren, Diensten (waschen, imprägnieren) und Preisen.
- `ENTSCHIEDEN` **Firmen anlegen dürfen auch Org- und Suborg-Admins** (`org`, `sub`), nicht nur der Plattform-Admin.
  Das ändert die bisherige Regel in [supplier-portal.md](./supplier-portal.md) («nur Support/Plattform-Admin»; dort nachgeführt). Eine
  Selbstregistrierung von Firmen gibt es weiterhin nicht. Die Firma ist danach plattformweit sichtbar und gehört nicht
  der anlegenden Organisation; `created_by` und die anlegende Organisation werden festgehalten. Die Firma ist sofort
  aktiv (`status = active`); der Superadmin kann sie jederzeit sperren (Entscheid PO, 14.12.2026). Bearbeiten und
  sperren dürfen Org-/Suborg-Admins nur Firmen, die ihre Organisation angelegt hat; alle anderen bleiben beim Superadmin
  (Entscheid PO, 14.12.2026).

## 4. Modell

### 4.0 Grundablauf: Defekt melden → Werkstatt → intern oder Firma

- `ENTSCHIEDEN` (PO, 14.12.2026) Jede Reparatur beginnt mit einer **Defektmeldung in der App** (Schadensmeldung,
  `DamageReportWizard`, auch per QR ohne Login). Daraus entsteht ein **Werkstatt-Ticket**, das der MW in der Werkstatt
  sieht. Dort entscheidet er in der Triage:
  - **selbst reparieren** (`internal_repair`, eigenes Zeltblatt mit Department-Preisen), oder
  - **Firma beauftragen** (`external_repair` / `external_cleaning`): Firma wählen (Favoriten oben, andere aktive Firmen
    darunter), Positionen im Zeltblatt der Firma wählen oder Rundumcheck, Ticket in einen Reparaturauftrag (4.3) legen.
  - (bestehend) abschreiben oder nur prüfen.
- Die Firma erhält nie eine Meldung direkt vom Verein am Werkstatt-Ticket vorbei. Weg zur Firma ist immer: Meldung →
  Ticket → Entscheid MW → Auftrag.
- `IMPLEMENTIERT` Meldung, Ticket, Triage und die Strategien gibt es schon (`WorkshopTicket::STRATEGY_*`). Neu sind nur
  die Firmenauswahl mit Favoriten, das Zeltblatt der Firma und der Sammelauftrag.

### 4.1 Favoriten statt Partnerschaftsvertrag `IMPLEMENTIERT`

`ENTSCHIEDEN` (PO, 14.12.2026): «Partner» sind **Favoriten**, keine gegenseitig bestätigte Partnerschaft. Jede Seite
markiert für sich, ohne Anfrage und ohne Annahme durch die andere Seite.

Neue Entity `supplier_favorite` (eine Zeile je Richtung):

| Feld | Bedeutung |
|---|---|
| `department_id` | Verein. `ENTSCHIEDEN` (PO, 14.12.2026, F1): Favoriten gelten pro Department |
| `supplier_company_id` | Firma |
| `owner_side` | `department` (Verein hat die Firma als Favorit) oder `supplier` (Firma hat den Verein als Favorit) |
| `created_by`, `created_at` | Nachvollziehbarkeit |
| `discount_percent`, `default_cost_cap` | Konditionen der Firma (nur `owner_side = supplier`), leer = keine |

Regeln:
- Verein (`mw`/`dc`): Firma als Favorit markieren oder entfernen. Favoriten stehen im Werkstatt-Dialog «Firma beauftragen»
  oben, alle anderen aktiven Firmen darunter.
- Firma (`admin`): Vereine als Favoriten markieren. Damit kann sie Konditionen (Rabatt in %, Standard-Kostendach) für
  ihre Favoriten hinterlegen und Katalog/Vorlagen mit Sichtbarkeit `departments` für sie freigeben.
- Die andere Seite sieht nicht, dass sie Favorit ist, ausser über die Wirkung (z. B. Rabatt im Preis).
- `ENTSCHIEDEN` (PO, 14.12.2026, F2): Ein Verein darf jeder aktiven Firma einen Auftrag geben, Favorit oder nicht; die
  Firma nimmt an oder lehnt ab. Die Firma kann in ihrem Profil «nur Aufträge von meinen Favoriten» einstellen.

Umsetzung (`IMPLEMENTIERT`, #429):
- Tabelle `supplier_favorite`, Schlüssel (`department_id`, `supplier_company_id`, `owner_side`), FKs mit `ON DELETE CASCADE`,
  `created_by` mit `SET NULL`; Feld `supplier_company.only_favorite_orders` (Standard `false`). Logik in `SupplierFavoriteService`.
- Verein (Recht `supplier_shop.use`, d. h. `mw`/`dc`): `PUT`/`DELETE /api/departments/{id}/supplier-shop/repair-companies/{firma}/favorite`.
  Markieren nur bei aktiven Firmen mit `repairs`. `GET …/repair-companies` liefert `is_favorite`, Favoriten zuerst, dann nach Name.
- Firma (Firmen-Admin): `GET /api/supplier-companies/{id}/favorite-departments`, `PUT`/`DELETE …/favorite-departments/{department}`,
  `PATCH /api/supplier-companies/{id}` mit `only_favorite_orders`. UI: «Meine Firma» → Abschnitt «Favoriten-Vereine».
- «Nur Favoriten»: Firmen, die das Department nicht als Favorit haben, fehlen in `…/repair-companies` (ausgeblendet statt
  ausgegraut, damit der Verein nicht erfährt, wer ihn ablehnt) und die Zuweisung (`PATCH /api/workshop/{id}`, `POST …/triage`)
  antwortet 422 `supplier_only_favorites`. Bereits zugewiesene Tickets bleiben unberührt.

Konditionen und Sichtbarkeit (`IMPLEMENTIERT`, #432):
- `PUT …/favorite-departments/{department}` nimmt `discount_percent` (0–100) und `default_cost_cap` (CHF) an; fehlende Felder
  bleiben, leer löscht. Entfernen des Favoriten löscht auch die Konditionen. UI: «Meine Firma» → «Favoriten-Vereine».
- Der Rabatt gilt auf Positionspreise, Pauschale und Dienste der Reparaturvorlagen. Der Verein erhält in
  `GET …/supplier-shop/repair-templates` direkt die reduzierten Preise, ohne Hinweis auf den Rabatt; die Firma rechnet im
  Ticket mit denselben Preisen (`GET …/repair-templates?department_id=`). Katalogpreise bleiben unverändert.
- Das Standard-Kostendach steht als `default_cost_cap` in `GET …/repair-companies` und wird im Auftragsformular
  vorgeschlagen. Der Verein kann es ändern oder leeren; massgebend ist das Kostendach des Auftrags.
- Sichtbarkeit `departments` («Favoriten-Vereine»): Katalog-Artikel und Vorlagen sind im Shop nur für Favoriten der Firma
  sichtbar und importierbar. Vorher sahen sie alle Departments.

### 4.2 Reparaturangebot der Firma

`IMPLEMENTIERT` (#430):

- `repair_template.owner_supplier_company_id` (NULL = Plattform-Vorlage) und `repair_template.manufacturer`.
- Firmenportal «Reparatur-Vorlagen»: eigene Vorlage anlegen (Name, Hersteller), Teile und Positionen bearbeiten,
  Preise je Position, Pauschale und Dienste wie bisher in `supplier_repair_template` (gleicher `template_key`).
- Plattform-Vorlage (oder eigene) als eigene Vorlage kopieren: neue Zeile mit eigenem Schlüssel, Struktur und Diagramm
  kopiert, vorhandene Preise der Firma zur Quelle übernommen. Die Plattform-Vorlage bleibt unverändert.
- API: `POST /api/supplier-companies/{id}/repair-templates` (anlegen), `POST …/{key}/copy`, `PATCH …/{key}` nimmt für
  eigene Vorlagen zusätzlich `name`, `manufacturer`, `structure_json`, `diagram_json` an (Plattform-Vorlagen: 403).
  Preise entfernter Positionen werden gelöscht, neue Positionen erhalten einen leeren Preis. Löschen deaktiviert die
  eigene Struktur (Material kann darauf verweisen). Fremde Vorlagen anderer Firmen sind weder kopier- noch änderbar.
- `GET /api/repair-templates` liefert zusätzlich `manufacturer`, `owner_supplier_company_id`, `owner_supplier_company_name`;
  Import im Firmenportal und in den Werkstatt-Einstellungen bietet nur Plattform-Vorlagen an.

`GEPLANT` (Rest aus dem Konzept):

- Bild je Teil, Diagramm mit farbigen Markierungen im Portal zeichnen, Grundgebühr je Teil, Menge je Position.
  Bilder über das zentrale Media-Modul, nicht über den Upload-Prototyp der Werkstatt.
- Rundumcheck mit Kostendach (Kostendach gehört zum Reparaturauftrag, 4.3; Pauschale gibt es schon als `flat_rate_chf`).
- Preise: Listenpreis der Firma; Favoriten-Konditionen der Firma (4.1) werden darauf angewendet. Der Verein sieht den Preis vor
  dem Erteilen. `department_repair_template` bleibt für die eigene Werkstatt des Vereins.

`ENTSCHIEDEN` (PO, 14.12.2026, F3): Eine Firma darf Vorlagen für fremde Marken anlegen (z. B. Spatz-Zelte bei
Zelthangar). Hersteller ist ein Feld der Vorlage, nicht die Firma.

### 4.3 Reparaturauftrag `IMPLEMENTIERT` (#431)

Neue Entity `repair_order` bündelt mehrere Werkstatt-Tickets eines Departments an eine Firma:

- Kopf: Department, Firma, Kontakt (MW), Lieferart (Versand / Abgabe), Rücksendeadresse, Kostendach gesamt, Bemerkung.
- Zeilen: bestehende `WorkshopTicket` mit Material, Vorlage, gewählten Positionen bzw. Rundumcheck, Preis.
- Status: `draft` → `submitted` (erteilt) → `received` → `in_progress` → `quote_needed` (Kostendach überschritten,
  Verein muss freigeben) → `shipped` → `completed`; `cancelled`.
- Der Verein wählt im Bestand die betroffenen Materialien (Produktcode = Seriennummer/Charge aus eMatChef), markiert
  Schäden im Zeltblatt (`RepairSheetEditor`) und erteilt den Auftrag. Die Firma bearbeitet ihn im Portal, kann Positionen
  ergänzen (bis Kostendach) und meldet Abschluss mit Schlussbetrag.
- `ENTSCHIEDEN` (PO, 14.12.2026, F7): Die Firma repariert bis zum Kostendach ohne Rückfrage. Nur wenn es überschritten
  wird, geht der Auftrag in `quote_needed` und wartet auf die Freigabe des MW.
- Rückmeldung landet in der Reparaturhistorie des Materials beim Verein.
- Bei einer Kombo kann der Verein nur einzelne Unterartikel einsenden; die Firma sieht beim Ticket «Nur diese Teile» mit
  Name, Seriennummer und Menge ([Werkstatt](../workshop/README.md)).

Umsetzung (#431):
- Tabelle `repair_order` (Department, Firma, Kontakt = Ersteller, Lieferart `shipping`/`dropoff`, Rücksendeadresse,
  `cost_cap`, Bemerkung, `estimated_total`, `final_amount`, Rechnung als PDF); `workshop_ticket.repair_order_id` (SET NULL).
  Logik in `RepairOrderService`, Übergänge je Seite in `RepairOrder`.
- In einen Auftrag kommen nur externe Tickets (`external_repair`, `external_cleaning`) des Departments, die noch nicht
  gesendet sind und in keinem anderen Auftrag stecken. Erteilen sendet jedes Ticket über den bestehenden Weg
  «an Lieferant senden»; die Firma bearbeitet und schliesst jedes Ticket wie bisher unter «Reparaturen» ab.
- Verein (Recht `workshop.manage`): `GET`/`POST /api/departments/{id}/repair-orders`, `PATCH …/{auftrag}` (nur Entwurf),
  `POST …/{auftrag}/transition` mit `submitted`, `cancelled` (Entwurf, erteilt), `in_progress` (Freigabe: Schätzung wird
  neues Kostendach), `completed` (Material zurückerhalten). UI: Werkstatt → «Reparaturaufträge».
- Firma (Capability `repairs`): `GET /api/supplier-companies/{id}/repair-orders` (ohne Entwürfe), `PATCH …/{auftrag}` mit
  `estimated_total` (über dem Kostendach → `quote_needed`, darunter zurück zu `in_progress`) und `final_amount`,
  `POST …/{auftrag}/transition` mit `received`, `in_progress`, `shipped` (nur mit Schlussbetrag und wenn alle Tickets
  abgeschlossen sind), `POST …/{auftrag}/invoice` (PDF, Feld `invoice`). UI: Firmenportal → «Reparaturaufträge».
- Rechnung unter `/media/{department}/documents/repair-order/{auftrag}/…`; sehen dürfen sie die Werkstatt des Vereins und
  Mitglieder der beauftragten Firma.
- Stornieren löst die Tickets vom Auftrag; bereits gesendete Tickets bleiben der Firma zugewiesen und werden in der
  Werkstatt weiterbearbeitet.

### 4.4 Datentrennung

- `ENTSCHIEDEN` (bestehend, Supplier-Portal) Minimalprinzip: Firma sieht nur, was zum Auftrag gehört (Material,
  Seriennummer, Schaden, Fotos, Kontakt, Lieferadresse) und die eigene Reparaturhistorie dieses Materials.
- Kein Zugriff der Firma auf Bestand, Aktivitäten, Mitglieder oder Finanzen des Vereins, auch nicht als Favorit.
- Der Verein sieht von der Firma nur das öffentliche Profil, das Angebot und seine eigenen Aufträge.

### 4.5 Kosten

- Zwischen Verein und Firma: Die Firma stellt ihre Reparatur selbst in Rechnung. eMatChef zeigt Beträge, rechnet aber
  nicht ab. `ENTSCHIEDEN` (PO, 14.12.2026, F4): Die Firma lädt ihre Rechnung als PDF am Auftrag hoch; eMatChef zeigt Betrag und
  Datei. Übernahme in die Buchhaltung des Vereins ist später (`GEPLANT`).
- Zwischen Firma und Plattform (Hostingmodell «Betrieb und Kosten»): Vereine gratis, Firmen mit Kostenbeitrag. Neu an
  `SupplierCompany`: `billing_tier` (z. B. `nonprofit`, `contribution`), `contract_until`, Notiz; nur Superadmin.
  Abrechnung von Hand. `ENTSCHIEDEN` (PO, 14.12.2026, F5): Betrag wird zuerst direkt mit den Firmen vereinbart (Pilot
  Zelthangar); gebaut werden jetzt nur diese Felder. Ein Abrechnungsmodell im System erst nach den ersten Erfahrungen.
- `IMPLEMENTIERT` (#434): `supplier_company.billing_tier` (`nonprofit` | `contribution`, leer = nicht festgelegt),
  `contract_until` (Datum), `billing_note`. Setzen per `PATCH /api/admin/supplier-companies/{id}` und Ausgabe in der
  Firmenverwaltung nur für den Superadmin; Org-/Suborg-Admins sehen und ändern die Felder nicht.

### 4.6 Firmen mit eigenem Tool

Hat eine Firma bereits ein eigenes Bestell-Tool (wie `zelthangar-test.ch`), gibt es zwei Wege:
1. Die Firma nutzt das eMatChef-Portal für Aufträge aus eMatChef (Angebot einmal pflegen).
2. Schnittstelle: eMatChef übergibt den Auftrag an das Tool der Firma und erhält Status zurück.

`ENTSCHIEDEN` (PO, 14.12.2026, F6): **Portal und API.** Firmen arbeiten im eMatChef-Firmenportal (Weg 1). Zusätzlich gibt
es eine allgemeine, dokumentierte Firmen-API (Weg 2) für Firmen mit eigenem Tool: Aufträge abholen, Status und Beträge
zurückmelden, Vorlagen und Preise pflegen. Die API ist nicht auf ein bestimmtes Tool zugeschnitten.
`IMPLEMENTIERT` (#433): [firmen-api.md](./firmen-api.md).

Hinweis: «Onlinemattool»/OMC ist das alte Tool von Zelthangar (`omc3.zelthangar.ch`); daher stammt die OMC-orientierte
Zeltblatt-Struktur in `repair_template`. Ein Import aus OMC ist ein eigenes, separates Thema und nicht Teil dieses Konzepts.

## 5. Entscheide zu den offenen Fragen

| # | Frage | Entscheid |
|---|---|---|
| F1 | Ebene der Favoriten | `ENTSCHIEDEN`: Department |
| F2 | Auftrag an Firma, die kein Favorit ist? | `ENTSCHIEDEN`: ja; Firma kann «nur Favoriten» einstellen |
| F3 | Vorlagen für Fremdmarken? | `ENTSCHIEDEN`: ja |
| F4 | Rechnung der Firma in eMatChef? | `ENTSCHIEDEN`: PDF am Auftrag; Buchhaltung später |
| F5 | Modell Kostenbeitrag Firmen | `ENTSCHIEDEN`: erst vereinbaren; nur Tarif-/Vertragsfelder bauen |
| F6 | Einbindung Firmen mit eigenem Tool | `ENTSCHIEDEN`: Portal und allgemeine Firmen-API; OMC separat |
| F7 | Kostenvoranschlag-Freigabe | `ENTSCHIEDEN`: nur bei Überschreitung des Kostendachs |

## 6. Umsetzung (Issues, Reihenfolge)

1. **docs: Konzept Reparaturen mit Firmen** – dieses Dokument; Entscheide in `knowledge/03_department/09_Zusammenarbeit.md`.
1b. **feat: Org- und Suborg-Admins legen Firmen an** – `SupplierCompanyAdminController::create` für `org`/`sub` öffnen, `created_by` und anlegende Organisation speichern, Bearbeiten/Sperren nur für selbst angelegte Firmen, UI in der Org-Verwaltung; `supplier-portal.md` nachführen.
2. **fix: Reparatur nur an aktive Firmen zuweisen** – `WorkshopController`, `WorkshopSendToSupplierService`, `SupplierShopService::listRepairCompanies` (bereits aktiv gefiltert); Test.
3. **feat: Favoriten Verein ↔ Firma** – Entity, Migration, API (markieren, entfernen), Favoriten oben im Werkstatt-Dialog, Favoritenliste im Firmenportal, Einstellung «nur Favoriten».
4. **feat: Firmen pflegen eigene Reparaturvorlagen** – Besitzer an `repair_template`, Editor im Portal (Teile, Positionen, Diagramm, Bilder, Preise, Rundumcheck), Kopie aus Plattform-Vorlage.
5. **feat: Reparaturauftrag mit mehreren Zelten** – `repair_order`, Kostendach, Lieferdetails, Statusverlauf, Freigabe bei Überschreitung.
6. **feat: Favoriten-Konditionen und Sichtbarkeit `departments`** – Rabatt/Kostendach je Favorit; Katalog und Vorlagen für Favoriten sichtbar.
7. **feat: Firmen-API** – dokumentierte API für Aufträge, Status, Beträge, Vorlagen und Preise (Token je Firma).
8. **feat: Tarif der Firma (Kostenbeitrag)** – Felder `billing_tier`, `contract_until`, Notiz für Superadmin; Abrechnung von Hand.
9. **docs: Hilfe Firmenportal, Favoriten und Reparaturaufträge** auf docs.ematchef.ch.
10. **Pilot Zelthangar** – echte Firma anlegen, Vorlagen (z. B. Phoenix 8er) im Portal erfassen. OMC-Import separat. Demo-Seed: siehe Abschnitt 7.

## 7. Demo-Seed `IMPLEMENTIERT`

`ENTSCHIEDEN` (PO, 14.12.2026): Der ganze Ablauf ist im Demo-Seed sichtbar, mit Material aus der Demo-Abteilung.
Grundlage sind `DemoDepartmentInventorySeedService` (Material, Chargen mit Seriennummern, Werkstatt-Tickets) und
`DemoSupplierSeedService` («Demo Lieferant», `supplier@demo.ematchef.ch`, Capability `repairs`). Im Seed wird eine
fiktive Firma verwendet, keine echte Marke; der Pilot mit Zelthangar ist davon getrennt.

- Demo-Zelte der Abteilung sind mit einer Reparaturvorlage verknüpft (`material_item.repair_template_key`).
  Das Spatz-Zelt zeigt auf die Plattform-Vorlage `spatz`, das Gruppenzelt auf die eigene Vorlage von «Demo Lieferant».
- «Demo Lieferant» hat eine eigene Reparaturvorlage mit Preisen, Pauschale und Diensten (4.2).
- `IMPLEMENTIERT` Favoriten: Demo-Abteilung hat «Demo Lieferant» als Favorit und umgekehrt (4.1, `DemoDepartmentInventorySeedService`).
- Werkstatt-Beispiele aus Defektmeldungen: ein Ticket intern repariert, eines in Triage, zwei extern in einem
  Reparaturauftrag an «Demo Lieferant» (einer in Arbeit, einer mit ausstehender Offerte). Der Auftrag wartet auf Freigabe:
  Schätzung CHF 170 über dem Kostendach CHF 150.
- Jedes Umsetzungs-Issue (Favoriten, Vorlagen, Auftrag) ergänzt den Seed um seinen Teil; Doku in `docs/demo/scenarios/DEPARTMENT.md`.
