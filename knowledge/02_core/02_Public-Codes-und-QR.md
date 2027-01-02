# 02 Public Codes und QR

Öffentliche Kurzcodes für QR-Etiketten, ihre Erzeugung, Auflösung und Lebensdauer. Gedruckte Codes sind langlebige Adressen: Stabilität bestehender Kennungen und Routen hat Vorrang. ID-Verfahren allgemein: [03](./03_ID-Generator.md).

## Verantwortung und Grenzen

- `IMPLEMENTIERT` (Neuaufbau Task 7) Zentrales QR-System: Tabelle `public_code` (`Service/Public/PublicCodeService.php`) für alle Typen (Material, Charge, Aktivität, Werkstatt, Lagerort/Regal/Fach, GA-Ort, GA-Pack, GA-Benutzerkarte) und eine Auflösung für alle Kanäle: `GET /api/qr/{code}` (`Controller/QrResolveController.php`, `Service/Public/QrResolver.php`). Die früheren Wege (`/api/public/lookup/*`, `/api/storage-qr/lookup/*`, GA-Resolver, Frontend-Routen `/i/…`, `/open-from-qr`) entfallen.
- `IMPLEMENTIERT` (Neuaufbau Task 4) GA-Orte, GA-Packs und GA-Benutzerkarten tragen keine eigene Codespalte mehr; ihre Codes liegen in `public_code` (Typen `ga_place`, `ga_pack`, `ga_user_card`, `PublicCode::TYPE_GA_*`). Die GA-Services holen Codes über `PublicCodeService::ensureCode/codeFor/activeEntryForCode`. Die Benutzerkarte hat einen zusammengesetzten Schlüssel (Department + Benutzer): `entity_id` ist die Benutzer-ID, das Department gehört zur Suche. Die GA-Lookup-Routen bleiben bis Task 7 bestehen.
- `IMPLEMENTIERT` (Neuaufbau Task 4) Tabelle `public_code`: `public_code` 18 Zeichen; `status` (`active`, `revoked`, `inactive`) ersetzt `is_active`; `redirect_to_code` für die Weiterleitung einer überführten Charge; Teil-Unique `uq_public_code_active_per_entity` über (`entity_type`, `entity_id`, `department_id`) für aktive Einträge. `PublicCodeService::createEntry` erzeugt Codes nur noch mit `PublicCodeFormat::generate()`; `IdGenerator::generatePublicCode` entfällt. Demo-Codes: `DemoStableCodes::code()` (reproduzierbar, gültiges Format; Seeds geben sie über `PublicCodeService::assignStableCode` und räumen dabei den Code gelöschter Seed-Objekte frei). Lebenszyklus und Auflösung folgen in Task 7.
- `IMPLEMENTIERT` (Neuaufbau Task 2) Neues Code-Format: `Service/Public/PublicCodeFormat.php` (Erzeugung, Normalisierung, Prüfzeichen, fehlerhafter Block, Druckbild, Kandidaten bei einem falschen Zeichen) und `frontend/src/utils/publicCodeFormat.ts` (gleiche Prüflogik ohne Erzeugung). Prüfverfahren je Block: Σ (Position 1–9 × Zeichenwert) ≡ 0 mod 31; ergibt sich der Prüfwert 30, wird der Block neu gewürfelt (≈ 39,2 Bit Zufall je Block). Was als Code gilt, steht unter [Erkennung](#erkennung-und-produktbarcodes).
- `IMPLEMENTIERT` (2026-12-29) Etiketten auf Vorrat: Status `reserved` (Code ohne Ziel, `entity_type`/`entity_id` leer) und Tabelle `public_code_block` (Department, Bezeichnung, Anzahl, erstellt von/am, freigegeben am); siehe [Codes auf Vorrat](#codes-auf-vorrat).
- `IMPLEMENTIERT` Nicht Teil dieses Mechanismus: Infoscreen-Adresse `app…/display/{publicId}` (`department_display_screen.public_id`, PIN + Geräte-Cookie) und das Geräte-Pairing (`DisplayPairingRequest`); siehe Infoscreen-Engine (folgt).
- `IMPLEMENTIERT` `print_task_item.public_code` und `public_found_item_message.public_code` speichern nur eine Kopie des gescannten bzw. gedruckten Codes, keine eigenen Codes.

## Code-Typen und URLs

Gedruckte URL für alle Typen: `{APP_PUBLIC_QR_URL}/{CODE}` (18 Zeichen, ohne Bindestrich; Druckbild `XXXXXXXXX-XXXXXXXXX`). Der Typ steht nur in der Tabelle; auf dem Etikett steht er als Klartext neben dem QR.

| Typ (`entity_type`) | Objekt | Extern (ohne Anmeldung oder ohne Zugriff aufs Department) | Intern (Zugriff aufs Department) |
| --- | --- | --- | --- |
| `batch` | Charge (das Etikett von Material) | Name, Department, Kontaktformular | Verweise `batch_id`, `material_id` plus dieselben Angaben |
| `batch` im Grossanlass | GA-Charge (Material einer Zusage) | nur `event_name`, Artikelname, Kontaktformular | Verweise wie oben plus `commitment_id`; nur mit `ga.material.view`, sonst die externe Ansicht |
| `material` | Material allein (kein Etikett mehr) | wie Charge | `material_id` plus Angaben |
| `activity` | Aktivität | Kurzinfo, Department, Kontakt | `activity_id` plus Angaben |
| `workshop` | Werkstatt-Ticket | Kurzstatus, Kontakt | `workshop_ticket_id` plus Angaben |
| `storage_address`, `storage_rack`, `storage_slot` | Lagerort, Regal, Fach | nur «bitte anmelden» (`login_required`, keine Angaben) | `entity_id`, `name`, `label`, Ort/Regal |
| `ga_place` | GA-Ort | Name des Orts und des Anlasses | `place_id`, `name` |
| `ga_pack` | GA-Pack | «Material des Grossanlasses X, bitte anmelden» (`login_required`, nur Anlassname) | `pack_id`, `einsatz_id` |
| `ga_user_card` | GA-Benutzerkarte | «Ausweis des Grossanlasses X», ohne Personendaten (Feindefinition folgt) | `user_id` (Schlüssel: Department + Benutzer) |

- `IMPLEMENTIERT` Frontend: eine Route `/:code` (`views/public/QrResolveView.vue`, Muster `QR_CODE_ROUTE_PATTERN`) für alle Typen; sie zeigt je Typ die externe Seite (`PublicMaterialView`, `PublicActivityView`, `PublicWorkshopView` erhalten die aufgelöste Antwort als Prop) oder eine Infokarte, öffnet bei interner Ansicht die Seite des Objekts (Material, Aktivität, Werkstatt-Ticket) und zeigt bei Tippfehlern den fehlerhaften Block, Vorschläge (nur angemeldet) und ein Eingabefeld. Auf dem QR-Host bleibt `/{CODE}` dort (`applyQrHostRedirects`); der Pfad ist ohne Anmeldung erreichbar (`isPublicAnonymousPath`).
- `IMPLEMENTIERT` Basis-URL für gedruckte Codes: Env `APP_PUBLIC_QR_URL` (`PublicCodeService::buildQrUrl`), im Frontend `VITE_QR_PUBLIC_HOST` (`utils/publicQrUrl.ts`).

## Ablauf

### GA-Charge

- `IMPLEMENTIERT` (2027-01-01, #382) Kein eigener Typ: Der Code hängt an der `MaterialBatch` der Zusage (`GrossanlassStockService::sync` → `ensureBatchPublicCode`). Migration `Version20270101170000` gibt bestehenden Chargen einen Code. Zusagen aus der Zeit vor #508 haben noch keine `MaterialBatch` (keine Datenübernahme, [07](./07_Material-Bestand-und-Chargen.md)); sie erhalten Charge und Code mit der nächsten Änderung oder Buchung, bis dahin zeigt das Panel `ZS-…`. Wird die Charge mit der Zusage gelöscht, wird der Code `inactive`. Fahrzeuge haben keine Charge und keinen Code.
- `IMPLEMENTIERT` Externe Ansicht als Positivliste (`QrResolver::externalView`): Seriennummer, Beschreibung, Hersteller, Modell und IDs gehen im Grossanlass nicht hinaus. Dasselbe gilt für `material`-Codes eines Grossanlasses. Normale Department-Chargen sind unverändert.
- `IMPLEMENTIERT` Intern öffnet der Scan `/{departmentId}/ga/material/items/{commitment_id}?tab=stock` (`gaChargePath`), nicht die Materialseite des Departments.

### Erzeugung

1. Ein Code entsteht bei Bedarf über `ensure…PublicCode()` (Material, Charge, Aktivität, Werkstatt, Lager) — z. B. beim Anlegen, Import oder QR-Druck.
2. `ensure…` ist idempotent: existiert ein aktiver Code für dieselbe Entity, wird er zurückgegeben (`findActivePublicCodeForEntity`). Ein Code wird nie neu gewürfelt, solange der alte aktiv ist.
3. Neuer Eintrag: ID mit Präfix `pc` (`generate12UniqueWithPrefix`), Code über `IdGenerator::generateUniquePublicCode` (bis 20 Versuche mit DB-Prüfung), `is_public`/`is_active` gesetzt, `version` 1.
4. Charge ohne Seriennummer bei serialisiertem Material erhält keinen Batch-Code (Kommentar an `ensureBatchPublicCode`).
5. GA-Codes entstehen beim Anlegen von Ort, Pack und Benutzerkarte über `GrossanlassIdGenerator::unique(…, 'publicCode')` (bis 10 Versuche).

### Codes auf Vorrat

`IMPLEMENTIERT` (2026-12-29, Migration `Version20261229210000`), nur normale Departments, noch kein Grossanlass:

1. Der Superadmin reserviert einen Block mit 1 bis 1000 Codes für ein Department und gibt ihn später frei (`Service/Public/PublicCodeBlockService.php`, `GET|POST /api/admin/public-code-blocks`, `POST …/{id}/release`; Oberfläche `views/PublicCodeBlocksAdminView.vue`, Verwaltung → Etikettencodes). Die Codes sind zufällig, kein Nummernbereich; `block_id` und `reserved_at` stehen am Code.
2. Das Department sieht mit `material.manage` seine Blöcke mit Anzahl frei, zugeordnet und gesperrt (`GET /api/departments/{id}/public-code-blocks`). «Frei» zählt auch Codes nicht freigegebener Blöcke; ob zuordenbar, sagt `released_at`.
3. Zuordnen zu einer Charge mit `material.manage` (`POST …/public-code-blocks/assign`): Zeilensperren auf Charge und Code; bei gleichzeitigen Versuchen gewinnt einer, der andere erhält 409. Fremde und unbekannte Codes: 404 mit gleichem Text. Nicht freigegeben: 409. Der Code wird `active` mit `assigned_at` und `assigned_by_user_id`.
4. Hat die Charge schon einen Code: 409, ausser mit `replace_existing: true`. Dann wird der alte Code `inactive` und leitet mit `redirect_to_code` auf den neuen weiter; schon aufgeklebte Etiketten funktionieren weiter.
5. DB-Checks: `reserved` nie mit Ziel, `active` immer mit Ziel. Protokoll in `log_dep_material`: `code_block.reserved`, `code_block.released`, `batch.qr_assigned`.

`IMPLEMENTIERT` (2026-12-29) Etikett scannen und Material erfassen:

- **Anlegen:** `POST /api/materials` und `POST /api/materials/{id}/batches` nehmen `public_code` an, bei Seriennummern je Einheit (`serial_numbers[].public_code`, `serial_entries[].public_code`). Der Code wird gebunden, bevor `ensureBatchPublicCode()` einen neuen erzeugen würde. Beide Routen laufen ganz in einer Transaktion (`MaterialController::allOrNothing`): Bei jeder Fehlerantwort bleibt weder Material noch ein verbrauchtes Etikett zurück. Ohne `public_code` entsteht der Code wie bisher automatisch.
- **Felder:** «Etikett scannen» (`components/material/LabelScanField.vue`; Kamera, Hand-Scanner oder Eingabe) steht im Material-Wizard und im Dialog für neue Chargen, solange das Department freie Etiketten aus freigegebenen Blöcken hat. Es darf leer bleiben.
- **Lebensmittel** nutzen den Barcode der Packung (EAN mit Scan-Knopf) und nie ein Etikett; das Backend lehnt die Zuordnung mit 400 ab (Entscheid PO, 2026-12-29).
- **Etikett zuerst:** Ein Scan in der Inventarübersicht, in der Kopfsuche oder unter `/{CODE}` öffnet mit `material.manage` den Wizard mit eingetragenem Code (`?new=1&label=…`). «Zu bestehendem Material hinzufügen» (`AssignLabelDialog.vue`) führt zu einer neuen oder einer bestehenden Charge; hat sie schon einen Code, fragt eMatChef «Neues Etikett verwenden?». Ohne Anmeldung führt «Anmelden» danach zum selben Code zurück, ohne das Recht erscheint nur der Hinweis.
- **In laufenden Abläufen** (Packen auch am Lager-Gerät, Rücknahme, Einlagern, Inventur) erscheint nur der Hinweis «noch keinem Material zugeordnet».

`IMPLEMENTIERT` (2026-12-29, Migration `Version20261229221500`) Blöcke drucken, nur Superadmin (Verwaltung → Etikettencodes):

- `POST /api/admin/public-code-blocks/{id}/print` liefert ein PDF in Etikettengrösse, eine Etikette pro Seite (`Service/Print/BlankLabelPdfService.php` auf dem zentralen `PdfRenderer`; 50 × 25 oder 76 × 25 mm). Aufdruck: QR 20 mm mit Fehlerkorrektur H und 2.5 mm Rand, Code als Klartext, eMatChef; kein Material, kein Department.
- Jeder Code wird einmal gedruckt: `public_code.printed_at` steht erst nach erfolgreicher Erzeugung, ein weiterer Druck nimmt nur die übrigen. Ein PDF enthält höchstens 250 Etiketten, grössere Blöcke entstehen in Teilen. «Nochmals drucken» (`reprint: true`) beginnt nach Rückfrage mit allen freien Codes von vorn. Protokoll: `code_block.printed`, `code_block.reprinted`.
- Fehldruck: `POST …/{id}/misprint` sperrt den Code (`revoked`) und legt im selben Block einen Ersatz an (`code_block.misprint`).
- Der Druck läuft am Druckkorb vorbei; dieser bleibt an Objekte gebunden. Direktdruck über eingerichtete Drucker folgt mit #568. Der Testdruck auf Polyester ist offen.

`IMPLEMENTIERT` (2026-12-29, Migration `Version20261229233000`) Etiketten im Shop kaufen (Entscheid PO, 2026-12-29; `Service/Label/LabelOrderService.php`, Tabellen `label_product`, `label_order`):

- **Department** (`supplier_shop.use`, also `mw` und `dc`; kein Grossanlass): Kachel «eMatChef Etiketten» auf der angemeldeten Startseite von `shop.ematchef.ch` (`components/supplier/LabelShopSection.vue`, `/api/departments/{id}/label-shop`). Produkt und Menge wählen, Preis und Versand sehen, bestellen; Vorrat frei, zugeordnet, gesperrt (nur freigegebene Blöcke).
- **Etikettenservice** (`/etikettenservice`, `views/LabelServiceView.vue`, `/api/label-service`): Superadmin und Personen mit der Profilrolle `ROLE_LABELSERVICE`, siehe [01](./01_Benutzer-Rollen-und-Zugriffspruefung.md). Produkte und Preise pflegen, annehmen, drucken, versenden, «bezahlt» von Hand. Sichtbar sind nur Department-Name, Lieferadresse, Produkt, Menge, Preis und die Codes des Auftrags. Neue Bestellungen zeigt eine Zahl am Menüpunkt.
- **Ausschalten** (`PUT /api/label-service/settings`, nur Superadmin; `IntegrationSettingsStore::isLabelServiceEnabled`, Datei `var/app/integration_settings.json`, ohne Eintrag eingeschaltet): Der Server nimmt keine neuen Bestellungen und Warenkorb-Positionen für Etiketten an (409, `LabelOrderService::assertEnabled`). Kaufhinweis, Bestellknöpfe und Kachel verschwinden; die Kachel bleibt, wenn das Department schon bestellt hat. Positionen im Warenkorb bleiben liegen und halten andere Anbieter nicht auf. Offene Bestellungen, gelieferte Etiketten und der eigene Druck sind nicht betroffen. Der Wechsel steht als `label_service.changed` im Protokoll.
- **Zuweisen** (2026-12-30, Entscheid PO, Migration `Version20261230200000`; `POST /api/label-service/orders/assign`): Superadmin und `ROLE_LABELSERVICE` geben angenommene Aufträge einer Person mit einer der beiden Freigaben zum Drucken, ändern oder nehmen das zurück. Wer nur `ROLE_LABELPRINTER` hat, sieht, druckt, markiert und versendet ausschliesslich Zugewiesenes, ohne Preise; ein fremder Auftrag ergibt 404. Die Zuweisung meldet sich per Mail und Nachricht. Das Department sieht im Verlauf nur «In Druck gegeben», nicht den Namen. Wird die Freigabe entzogen, sind offene Aufträge wieder ohne Zuweisung.
- **Preis:** `ENTSCHIEDEN` (PO, 2026-12-30) Für Etiketten gilt der Katalogpreis zum Zeitpunkt der Bestellung, ohne Angebot und Annahme. Er steht fest in der Bestellung; kein Endpunkt ändert ihn, neue Preise unter «Produkte» wirken nur auf neue Bestellungen.
- **Übersicht im Etikettenservice** (2026-12-30, Entscheid PO, Migration `Version20261230080000`): Reiter Neu, Zu drucken, Zu versenden, Versendet, Abgeschlossen mit Anzahl, dazu Produkte; der Reiter steht in der Adresse (`?tab=`). Aufträge sind nach Department gruppiert (Anzahl Aufträge, Summe der Etiketten; eine Gruppe mit einem Auftrag ist offen), 25 Departments je Seite. Je Auftrag eine Zeile, aufklappbar mit Adresse, Verlauf und weiteren Aktionen. Suche nach Department oder Bestellnummer; mit Suche zeigen die Zahlen die Treffer je Reiter.
- **Bestellnummer** `ET-2026-3YECH032`: Jahr und Ende der ID (`plo`, Jahresregel Entstehung), gebildet nur in `LabelOrder::getNumber()`. Die Suche findet sie mit und ohne `ET-2026-`.
- **Sammelaktionen** je Department (`POST /api/label-service/orders/accept|print|printed|ship`, Body `ids`): alle oder keine. Ein PDF enthält die Aufträge nacheinander, aber nur eine Etikettengrösse. Verschiedene Lieferadressen brauchen beim Versenden eine Bestätigung (`mixed_addresses`). Je bestellende Person entsteht eine einzige Mail und Nachricht mit allen Nummern.
- **Kopien pro Code** (Migration `Version20261230090000`, 1 bis 10, Standard 1): `quantity` zählt Etiketten und bestimmt den Preis, `copies` davon tragen denselben Code. Reserviert werden `quantity / copies` Codes. Im PDF liegen die Kopien hintereinander; ein Fehldruck sperrt den Code des ganzen Satzes. Oberfläche und Mails nennen immer beide Zahlen. Versendet oder erhalten, aber unbezahlt bleibt unter «Versendet» (Filter «nicht bezahlt»); «Abgeschlossen» ist erhalten und bezahlt oder storniert.
- **Meldungen** (`Service/Label/LabelOrderNotifier.php`): Mail an die bestellende Person bei bestellt, angenommen, versendet und storniert; bei einer neuen Bestellung an Personen mit der Freigabe, ohne solche an die Superadmins. Bei angenommen, versendet und storniert zusätzlich eine Nachricht in der App, mit Knopf zur Bestellung. Vorlage `label_order.notification` (`templates/emails/label_order.html`); Codes stehen nie in einer Mail. Gemeldet wird nach dem Speichern und nur bei einem echten Statuswechsel; ein Mailfehler steht im Versandprotokoll und hält die Bestellung nicht auf.
- **Ablauf:** `submitted` → `accepted` → `shipped` → `received`, oder `cancelled` aus `submitted`. Annehmen reserviert den Block genau einmal (Zeilensperre, zweiter Klick ändert nichts). Nach dem PDF bestätigt der Etikettenservice den gelungenen Druck mit «Als gedruckt markieren» (`printed_at`); ein Fehldruck danach hebt das wieder auf. «Nochmals drucken» geht nach Rückfrage bis zum Eingang, nach dem Versand mit den noch freien Codes. Versenden verlangt die Bestätigung und dass alle freien Codes gedruckt sind, und gibt den Block frei; vorher lehnt auch die Freigabe unter Verwaltung → Etikettencodes ab.
- **Festgehalten** in der Bestellung: Produktname, Grösse, Menge, Preis, Versand (Rappen) und Adresse. Bestellt wird im [Checkout](#ein-warenkorb-und-ein-checkout-für-den-ganzen-shop). Bezahlt wird ausserhalb der App.
- **Hinweis «Etiketten kaufen»** im Material-Wizard (`components/material/LabelBuyHint.vue`): ohne freie Etiketten, nur mit Shop-Recht und aktivem Angebot, nicht bei Lebensmitteln; öffnet den Shop in einem neuen Tab und lässt sich ausblenden (je Browser).
- **Protokoll** in `log_dep_material`: `label_order.submitted`, `.accepted`, `.printed`, `.shipped`, `.received`, `.cancelled`, `.paid`, `.unpaid`; den Zeitpunkt je Schritt sehen Department und Etikettenservice an der Bestellung (`components/supplier/LabelOrderHistory.vue`); die Freigabe steht im Audit der Benutzerverwaltung (`label_service`).
- **Codes einer Bestellung** (`LabelOverviewService::orderCodes`, `components/supplier/LabelOrderCodes.vue`): aufklappbar beim Department unter «Bestellungen» (`GET …/label-shop/orders/{id}/codes`, Recht `supplier_shop.use`, fremde Bestellung 404) und im Etikettenservice (`GET /api/label-service/orders/{id}/codes`). Je Code Stand (frei, zugeordnet, gesperrt), beim Fehldruck der Ersatz; 50 je Seite, Suche ab 20 Codes. Das Department sieht dazu das Material mit Link, heutiger Menge (nicht bei Einzelstücken und Kisten) und Lagerplatz. Freie Codes führen ab dem Versand in den Wizard oder zu «Bestehendem Material zuordnen» (`?new=1&label=…&assign=1`). Der Etikettenservice sieht Namen nur bei beschrifteten Etiketten (sie stehen auf dem Etikett), nie bei Etiketten auf Vorrat; die Suche findet sie dort auch nicht. Vor dem Annehmen gibt es bei Etiketten auf Vorrat keine Codes.

`IMPLEMENTIERT` (2026-12-30, Entscheid PO, #590, Migration `Version20261230110000`) Beschriftete Etiketten für bestehende Objekte (`Service/Label/LabelItemService.php`, Tabelle `label_item`; Oberfläche `components/labels/`):

- **Objekte:** aktive Chargen und Einzelstücke, Lagerorte, Regale und Fächer. Eine Kiste, die zu einer physischen Kombo gehört, trägt deren Namen. Virtuelle Kombos haben kein Etikett. Es entstehen weder Material noch Bestand; das Objekt behält seinen Code, ein fehlender wird mit der Bestellung angelegt.
- **Vorlagen** (Schlüssel, Version und Grösse in `LabelItemService::TEMPLATES`, Aussehen in `frontend/src/print/labelTemplates.ts`): Klein 50 × 25, Werkzeug 60 × 30, Standard 76 × 25, Kiste 100 × 50, Grossbeschriftung 100 × 100, Inhaltsliste 100 × 150. Sie nutzen die Stile des eigenen Druckers (`print/labelStyles.ts`). Ein Produkt mit `template` ist beschriftet, eines ohne ist vorgedruckt; die Grösse folgt aus der Vorlage.
- **Auswahl** im Shop («Mit Namen», Filter Lagerort, Regal, Kategorie, Art, Herkunft) oder über «Etiketten bestellen» am Material und in den Lagerorten. Vorschlag je Art: Kiste 2 × Kiste, Gerät 1 × Werkzeug, Material 1 × Klein, Lagerort 1 × Standard; änderbar für alle einer Art oder einzeln. Verschiedene Formate für dasselbe Objekt sind eigene Positionen, 1 bis 20 Etiketten je Position.
- **Warenkorb** je Department auf dem Server (`label_item` ohne `order_id`), mit heutigen Texten und Preisen; er ist Teil des [gemeinsamen Warenkorbs](#ein-warenkorb-und-ein-checkout-für-den-ganzen-shop). Höchstens 2000 Etiketten je Bestellung. Preis: Stückpreis der höchsten erreichten Menge je Produkt, Versand einmal (der höchste).
- **Weg zum Warenkorb** aus der App: Link in der Meldung nach dem Erstellen und Knopf «Etiketten-Warenkorb (n)» bei der Materialliste (`components/labels/LabelCartButton.vue`), nur mit Inhalt und Shop-Recht.
- **Bestellung** friert Vorlage mit Version, Texte, Anzahl, Code und Preis ein. Danach gilt der Ablauf oben, ohne Block: Der Etikettenservice bekommt nur Texte, Codes und Anzahl (`POST /api/label-service/orders/labels`). Der Browser zeichnet daraus ein PDF je Grösse, gleiche Etiketten hintereinander.
- **Herkunft** (`public_code.label_origin`): `none`, `self`, `ordered`, `delivered`; leer = unbekannt (Bestand vor der Migration). «Selbst gedruckt» entsteht erst, wenn der Druckkorb als gedruckt bestätigt ist; bei offener Bestellung bleibt «Bestellt», und das selbst gedruckte klebt bis zur Lieferung. «Geliefert» entsteht mit dem Eingang oder beim Zuordnen eines Vorratsetiketts. Eine Stornierung stellt den früheren Wert wieder her, oder «Selbst gedruckt», wenn inzwischen selbst gedruckt wurde. Von Hand lässt sich nur «Unbekannt» auf «Selbst gedruckt» oder «Kein Etikett» setzen (Auswahl «Mit Namen», auch für mehrere), alles andere folgt aus den Vorgängen (409).
- **Barcode-Zeichen** (`components/labels/LabelBadge.vue`) in der Materialliste und am QR im Bestand: blau = selbst gedruckt, grün = vom Etikettenservice, keines ohne bekanntes Etikett. Es zählt, was heute klebt: Bis zum Eingang einer Bestellung gilt `label_item.previous_origin` der ältesten offenen Bestellung. Bei mehreren Chargen grün nur, wenn nichts selbst Gedrucktes dabei ist; der Hinweistext nennt die Aufteilung. Die Liste liefert `labels` gebündelt (`materialLabels`), das Material je Charge `sticker` (`batchLabels`).
- **QR-Dialog im Bestand** (`PublicQrActionModal` mit `BatchLabelPanel`): Code im Druckbild, Etikett mit Datum soweit bekannt als reine Anzeige, «Etiketten für diesen Artikel bestellen» (eigenes Fenster `BatchLabelOrder`: Vorschau, Vorlage, Anzahl, Preis; Warenkorb des Departments, gleicher Code; darunter die neueste nicht stornierte Bestellung mit Datum, Anzahl und Stand) und «Selbst drucken». Bestellen nur mit `supplier_shop.use`.
- **«Welches Etikett?»** im Material-Wizard (`components/material/LabelWishField.vue`): vorgedrucktes scannen, Druckkorb, Etiketten-Warenkorb, beides mit demselben Code («Selbst drucken und später bestellen», #594) oder keines. Die letzte Wahl je Art bleibt im Browser, Lebensmittel beginnen mit «Kein Etikett». Das Material wird zuerst gespeichert; ein Fehler beim Etikett wird nur gemeldet.
- Rechte: `supplier_shop.use` für Auswahl, Herkunft, Warenkorb und Bestellung.
- `NICHT GEBAUT`: Kopien im eigenen Druckkorb (#581), ZPL, Direktdruck, RFID.

`IMPLEMENTIERT` (2026-12-29) Lager-Geräte: Ein freies Etikett auf der Startseite öffnet dort den Material-Wizard; siehe [12](./12_Geraete-und-Scannen.md#lager-geräte-devicesematchefch).

### Auflösung (zentral)

`GET /api/qr/{code}` (öffentlich erreichbar; ist ein Benutzer angemeldet, gilt er):

1. Ratenbegrenzung (gleitendes Fenster) → sonst 429 mit `Retry-After`: ohne Anmeldung 60 Abfragen pro Minute je IP-Adresse (`framework.rate_limiter.qr_resolve`, abgenommen 2026-12-09), angemeldet 300 pro Minute je Person (`qr_resolve_user`, #637), weil sich ein Lager eine IP-Adresse teilt. Ein ungültiges Token lehnt schon die Firewall mit 401 ab.
2. Normalisieren (`PublicCodeFormat::normalize`, siehe [Erkennung](#erkennung-und-produktbarcodes)) und Prüfzeichen prüfen → bei Fehler `state: invalid` (422) mit `faulty_block`; angemeldete Benutzer erhalten `suggestions`: bestehende, aktive Codes mit einem falschen Zeichen, **nur aus Departments, in denen der Benutzer Mitglied ist** (ohne Anmeldung kein Vorschlag).
3. Eintrag suchen → unbekannt: `state: unknown` (404).
4. Weiterleitung (`redirect_to_code`, höchstens 5 Schritte; Schleife = «nicht mehr aktiv») → die Antwort nennt den neuen Code und `redirected_from`.
5. Lebenszyklus: `revoked` oder abgelaufen → «Dieser Code ist nicht mehr gültig.» (410); `inactive` oder Ziel gelöscht → «Dieser Code ist nicht mehr aktiv.» (410). Nie wird ein anderes Objekt gezeigt.
   `reserved` → `state: reserved` (200), «noch keinem Material zugeordnet». `department` steht nur dabei, wenn der Block freigegeben ist und der Benutzer dort `material.manage` hat; alle anderen erhalten dieselbe neutrale Antwort. Zählt keinen Scan. Scan-Abläufe siehe [Codes auf Vorrat](#codes-auf-vorrat).
6. Ansicht: Zugriff aufs Department (`DepartmentAccessGuard::canAccess`, also Mitglied oder zuständige Verwaltung) → `view: internal`; sonst je Typ `external` oder `login_required` (Tabelle oben).
7. Scan zählen (`scan_count`, `last_scanned_at`) bei jeder erfolgreichen Auflösung.

Antwort: `{state, code, message?, type?, view?, department?, data?, redirected_from?, faulty_block?, suggestions?}`. Scan-Abläufe im Department (Pack-Session, Einlagern, Geräte-Hub, GA-Helfer-Scan) lösen über `composables/qrScanTarget.ts` auf: Codes fremder Departments oder ohne Zugriff zählen wie «nicht gefunden».

### Erkennung und Produktbarcodes

`IMPLEMENTIERT` (#637, 2027-01-01) Ein Code 128 mit dem rohen Code öffnet dasselbe Objekt wie der QR-Code. Die Regeln stehen gleich in `PublicCodeFormat.php` und `publicCodeFormat.ts` (gemeinsame Testvektoren):

- **Als Code gilt** nur: der genaue Code mit oder ohne Bindestrich (Leerzeichen und Gross-/Kleinschreibung egal); derselbe mit höchstens drei Zeichen Scanner-Vorspann (z. B. AIM-Kennung `]C1`), dann nur mit stimmenden Prüfzeichen; eine Adresse auf einem eMatChef-Host (`ematchef.ch`, `ematchef.test`, `localhost` und Subdomains) mit dem Code am Ende des Pfads, auch mit verdrehtem Tastaturlayout und mit Abfrage oder Anker. Ein neuer Host muss in beiden Dateien ergänzt werden.
- **Alles andere** (EAN, UPC, GTIN, Versandcodes, fremde Adressen) sucht `GET /api/materials/lookup-by-code` im eigenen Department nach EAN und Barcode-Kennung. 18 Zeichen mit falschem Prüfzeichen und reine Ziffernfolgen gehen ebenfalls zuerst dorthin; erst ohne Treffer kommt der Prüfzeichenhinweis (`resolveScanInput`).
- **EAN statt Etikett:** Verbrauchsmaterial findet man über den aufgedruckten Barcode. UPC-A (12 Stellen) und EAN-13 mit führender 0 sind derselbe Aufdruck, die Suche findet beide Schreibweisen und überliest eine AIM-Kennung. Tragen mehrere aktive Chargen desselben Artikels den Code, nennt der 409 zusätzlich `material`; Kopfsuche, Materialliste und Inventur öffnen dann den Artikel ohne Charge. Bei verschiedenen Artikeln bleibt er mehrdeutig. Von Hand eingetippt finden ihn Kopfsuche und Materialliste (`barcodes` je Artikel in `GET /api/materials`). `GEPLANT` (#642): Auswahl der Charge beim Packen und bei der Rücknahme, EAN auf dem Lager-Gerät.
- **Nie verwechselt:** EAN- und Barcode-Felder lehnen einen eMatChef-Code ab (Hinweis im Formular, 400 beim Speichern; unveränderte Altwerte stören nicht). «Etikett scannen» und «Fehldruck» nehmen keinen Produktbarcode an.
- **Kamera:** 1920 Bildpunkte Breite als Wunsch, mit Rückfall. Kopplungs- und Beitritts-QR lesen weiterhin nur QR.

### Lebenszyklus

- `IMPLEMENTIERT` Beschädigtes Etikett: gleicher Code wird neu gedruckt (kein Eingriff in die Tabelle).
- `IMPLEMENTIERT` Etikett verloren oder missbraucht: `PublicCodeService::revokeAndReissue()` setzt den alten Code auf `revoked` (`revoked_at`) und legt für das Objekt einen neuen Code an. Eine Oberfläche dafür gibt es noch nicht.
- `IMPLEMENTIERT` Objekt gelöscht oder ausgemustert: `retireCodesForEntity()` setzt auf `inactive`; der Code bleibt reserviert und wird nie neu vergeben. Aufrufer heute: Löschen von Lagerorten; bei anderen Typen genügt, dass die Auflösung ein fehlendes Ziel als «nicht mehr aktiv» zeigt.
- `IMPLEMENTIERT` Charge in andere Charge überführt: `redirectBatchCode(from, to)` setzt den alten Code auf `inactive` mit `redirect_to_code` auf den Code der neuen Charge. Aufrufer: noch keiner (die frühere Funktion `reassignBatchPublicCode` hatte auch keinen).
- `IMPLEMENTIERT` Scan-Zählung: `scan_count`, `last_scanned_at`.
- `GEPLANT` Status `reserved` für vorgedruckte Etiketten ohne Ziel; der Scan öffnet für Berechtigte den Material-Wizard: [15](./15_Etikettenservice-und-RFID.md).

## Ein Warenkorb und ein Checkout für den ganzen Shop

`IMPLEMENTIERT` (2026-12-30, Entscheid PO, #594, Migration `Version20261230150000`; `Service/Shop/ShopCartService.php`, Oberfläche `views/public/ShopCartView.vue` und `composables/useShopCart.ts`): Das Symbol mit der Anzahl Positionen steht im Kopf jeder Shop-Seite, der Warenkorb unter `/shop/cart` ist nach Anbieter gruppiert. Er ersetzt den Bestelldialog der Etiketten und das Reservierungsformular.

- **Wo er liegt:** Mit `supplier_shop.use` in einem Department auf dem Server, gemeinsam für das Department: vorgedruckte Etiketten, Weiterverkauf und Artikel der Lieferanten in `shop_cart_item`, Etiketten mit Namen als `label_item` ohne `order_id` (sie werden zu Positionen der Bestellung). Sonst im Browser, dort nur Weiterverkauf, höchstens 15 Positionen und ohne Kontaktdaten. Steht nach der Anmeldung das Department fest (vorgewählt ist das Primärdepartment, siehe [13](./13_Firmenportal.md#funktionen)), wandert der Inhalt dorthin.
- **Nichts ist reserviert**, solange es im Warenkorb liegt; das steht auf der Seite. Preise und Mengen rechnet der Server bei jeder Anzeige und beim Absenden neu. Was es nicht mehr oder nicht in der gewünschten Menge gibt, bleibt mit Hinweis liegen, zählt nicht zum Total und wird nicht gesendet.
- **Checkout** (`POST /api/departments/{id}/shop-cart/checkout`, ohne Department `POST /api/ga-shop/checkout` bzw. `/api/public/ga-shop/checkout`): Adresse und Kontakt einmal; Name, E-Mail und Telefon nur mit Weiterverkauf oder Lieferanten, dort auch eine freiwillige Bemerkung. Der Client schickt je Anbieter das angezeigte Total mit. Je Anbieter entsteht ein eigener Vorgang, alle Positionen oder keine: Etiketten als `LabelOrder`, je Anlass eine Gruppe Reservierungen ([04_grossanlass/10](../04_grossanlass/10_Rueckbau-und-Weiterverkauf.md)), je Firma eine Bestellanfrage. Scheitert einer, gehen die anderen durch; seine Positionen bleiben mit Meldung im Warenkorb. Falsche Kontaktangaben halten alles auf.
- **Nicht doppelt:** Der Browser vergibt je Absenden einen Schlüssel (`checkout_key` an Bestellung, Reservierung und Anfrage). Doppelter Klick oder erneutes Senden nach einem Unterbruch liefert dieselben Vorgänge; nach einer klaren Antwort gilt ein neuer Schlüssel.
- **Seite «Bestellungen»** (`/shop/orders`, `views/public/ShopOrdersView.vue`, `composables/useShopOrders.ts`; Symbol im Kopf neben dem Warenkorb, nur mit `supplier_shop.use`): Etikettenbestellungen und Bestellanfragen des gewählten Departments, neueste zuerst, mit Filter nach Stand und Art und Suche nach Nummer. Die nächste Aktion steht direkt dabei (Angebot annehmen, Eingang bestätigen, Lieferung übernehmen, stornieren); die Zahl am Symbol zählt nur Bestellungen, bei denen das Department am Zug ist. Eine bestätigte Anfrage bleibt offen, bis die Lieferung im Material ist. Mails, Nachrichten, Checkout und QR-Dialog führen hierher (`?department=&order=`).
- **Reservationen im Weiterverkauf** fehlen dort: Gespeichert sind nur Kontaktangaben der Käuferin oder des Käufers, weder Konto noch Department. Zugeordnet wird nichts über die Mailadresse.
- **Etiketten bleiben mehrere Bestellungen:** Je vorgedruckte Position eine (eigener Code-Block und PDF, Fehldruck je Block), alle mit Namen zusammen eine (kein Block, anderes PDF). Der Etikettenservice zeigt sie unter demselben Department und versendet sie zusammen. Der Versand fällt je Checkout einmal an (der höchste) und steht bei der ersten Bestellung; wird sie storniert, trägt ihn eine andere desselben Checkouts.
- **Bezahlt** wird ausserhalb: Etiketten auf Rechnung, Weiterverkauf beim Anlass, Lieferanten bei der Firma. Keine Online-Zahlung.
- **Ratenbegrenzung** der öffentlichen Reservierung unverändert (20 je Minute und IP-Adresse): Im Checkout zählt jede Position.
- **Lieferanten** (`ENTSCHIEDEN` PO, 2026-12-30: Bestellanfrage an die Firma): Artikel liegen als `shop_cart_item` der Art `article` nur im Warenkorb eines Departments, die frühere Merkliste wandert beim ersten Öffnen hinein. Je Firma (`supplier:` und Firmen-ID in `expected` und `results`) entsteht eine Anfrage, siehe [13](./13_Firmenportal.md#bestellanfragen). Ein Artikel ohne Preis zählt nicht zum Total.

Am 2026-12-30 ausgeführt, grün: `tests/Integration/ShopCheckoutIntegrationTest.php` (ein Anbieter scheitert, erneutes Senden, fehlende Menge, Warenkorb des Browsers, Ratenbegrenzung), `LabelOrderIntegrationTest::testOneCheckoutPaysShippingOnce`, `ShopCartView.spec.ts`.

## Shop für den Weiterverkauf (shop.ematchef.ch)

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Der Weiterverkauf läuft auf einer **eigenen Subdomain** `shop.ematchef.ch`, nicht auf `qr.ematchef.ch`. `qr.` bleibt reiner Auflöser (Code rein, Seite oder Weiterleitung raus). Der Shop ist Teil derselben Codebasis, die Seiten werden nach Host getrennt.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) `qr.ematchef.ch/{CODE}` leitet **nicht** in den Shop weiter. Der QR auf dem Material zeigt wie bisher die **QR-Aktion** der externen Ansicht: «Das Material gehört X, Kontakt zum `mw`». Der Shop ist ein eigener Ort für Käufer und wird über seine Adresse erreicht.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Der Code in der Shop-Adresse ist ein normaler **Public Code** (neuer Typ `offer`); er wird intern auf die richtige interne ID aufgelöst. Ein Angebot kann mehrere Chargen umfassen und hat darum einen eigenen Code. Scannt jemand diesen Code bei `qr.ematchef.ch/{CODE}`, erscheint dieselbe QR-Aktion (gehört X, Kontakt zum `mw`).
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Adressschema: `shop.ematchef.ch/{shop-name}/{angebotsname}-{public-code}`, z. B. `shop.ematchef.ch/pff27/holzlatten-<CODE>`. Massgebend für die Auflösung im Shop ist **allein ein Public Code** (welcher, siehe oben). `{shop-name}` (der in der Datenbank am Anlass gespeicherte Anzeigename des Shops, frei wählbar und änderbar) und `{angebotsname}` sind reine Anzeige; stimmen sie nicht, leitet der Server auf die richtige Adresse weiter. Alte Namen bleiben als Weiterleitung gültig. Trennzeichen im Namen: Bindestrich (bestätigt).
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Der Shop ist **öffentlich**. Jeder Anlass bestimmt selbst ein **Zeitfenster**, bis wann seine Angebote offen stehen. Nach Ablauf zeigt die Angebotsseite «Das Angebotsfenster ist geschlossen» (Entscheid PO, 2026-10-27). Ob einzelne Angebote ein anderes Ende haben dürfen, ist offen.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Der Auflöser kennt den Anmeldestand (`GET /api/qr/{code}`); Angebote mit eingeschränkter Sichtbarkeit (nur eMatChef-Abteilungen) prüft der Server bei jeder Anfrage, nicht anhand der URL, und antwortet ohne Berechtigung wie bei «gibt es nicht».
- `IMPLEMENTIERT` (Stand 2026-10-30, ungeprüft durch PO) Typ `offer` im Register: `PublicCode::TYPE_OFFER`, Zuordnung zur Tabelle `department_grossanlass_offer`, Auflösung im `QrResolver`. Externe Ansicht: Anlassname, Zustand `open` mit Angebotstitel und Preis CHF oder Zustand `closed` ausserhalb des Angebotsfensters (Angebotsstatus `closed`, `available_until`, Shop-Fenster am Anlass), ohne Personen- und Kontaktdaten; Entwurf oder nicht öffentliche Angebote verhalten sich wie «nicht mehr aktiv». Interne Ansicht: `offer_id` und `department_id`. Das Ausstellen des Codes am Angebot (`ensureCode`) und der Druck-Typ bleiben beim Shop (Chat B).
- `IMPLEMENTIERT` (2026-10-30) Shop-Routen im Frontend (`/shop/{shop-name}/{angebotsname}-{code}`, Auflösung allein über den Code, Weiterleitung auf die aktuelle Adresse; deshalb keine Weiterleitungstabelle für alte Namen) und Druck des Angebots-QR über den Druckkorb. `GEPLANT`: Domain und Zertifikat. Fachliches zum Verkauf: `04_grossanlass/10` (folgt). Wie der Shop den Anmeldestand erhält, ist bei der Umsetzungsplanung zu klären (technisch, nicht fachlich).

## Verwendung im Department

Etiketten für Material/Charge, Aktivitäts- und Werkstatt-QR, Lager-QR (Druckkorb, PDF über `StorageQrService` und `/api/storage-qr/pdf|queue-print`), Fundmeldungen über die öffentliche Seite (`PublicFoundItemContactService`), Import-Pfade (`MaterialImportService`, `SupplierImportService`, `SupplierTemplateImportService`), Material-QR-Export (`MaterialQrExportCollector`).

## Erweiterung im Grossanlass

- `IMPLEMENTIERT` Wiederverwendet: Aktivitäts-Code des GA (`GrossanlassDepartmentCreateService`, `GrossanlassPlanungService`); zentraler Lookup-Controller und Frontend-Routing.
- `IMPLEMENTIERT` Eigenständig: GA-Orte (`/i/ga`, Alias `/i/p` für bereits gedruckte Schilder), Packs (`/i/k`), Benutzerkarten (`/i/c`); Ort-Scan-Seite (`views/public/PublicGrossanlassPlaceView.vue`), Pack-Seite (`PublicGrossanlassPackView.vue`).
- `IMPLEMENTIERT` Infoscreens zeigen Codes an: Department-Display den Aktivitäts-Code (`DepartmentDisplayDataService`), GA-Live-Daten Pack-Codes (`DisplayLiveDataService`).

## Invarianten

Ab dem neuen QR-Format (Neuaufbau). Die früheren Invarianten «keine Änderung an bestehenden QR-Formaten oder Routen» und «Alias `/i/p/` muss erhalten bleiben» sind durch den Entscheid PO vom 2026-10-25 überholt (nur Test- und Demo-Etiketten gedruckt, Format wird neu festgelegt; siehe [Entscheidungen](#entscheidungen-und-geplantes)). Sie gelten für das heutige Format bis zum Neuaufbau.

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-25) Gedruckte Codes des neuen Formats bleiben dauerhaft gültig; Codes werden nie neu vergeben (Lebenszyklus).
- Ein aktiver Code einer Entity wird nie unbemerkt ersetzt; neue Codes nur bei Widerruf oder wenn beim Zuordnen eines vorgedruckten Etiketts das Ersetzen ausdrücklich verlangt wird (der alte Code leitet weiter).
- Codes sind global eindeutig in der zentralen Tabelle (auch GA-Orte, -Packs, -Benutzerkarten).
- In QR-URLs stehen nur öffentliche Codes, nie interne IDs.
- Interne Typen (Lagerort, Regal, Fach) zeigen ohne Anmeldung nur «bitte anmelden»; interne Daten nur angemeldet und mit Recht im eigenen Department.

## Fehlerfälle

| Fall | Ergebnis |
| --- | --- |
| Eingabe ohne erkennbaren Code | 422, `state: invalid` |
| Prüfzeichen falsch | 422, `state: invalid`, `faulty_block` (1 oder 2); Vorschläge nur angemeldet und nur aus eigenen Departments |
| Code gültig, aber nicht vergeben | 404, `state: unknown` |
| Code auf Vorrat, noch ohne Ziel | 200, `state: reserved` |
| Code widerrufen oder abgelaufen | 410, «nicht mehr gültig» |
| Code ausser Betrieb oder Ziel gelöscht | 410, «nicht mehr aktiv» |
| Zu viele Abfragen | 429, `Retry-After` |
| Lager-/Pack-Code ohne Anmeldung | 200, `view: login_required`, keine Objektangaben |

## Tests

Am 2026-10-26 ausgeführt, grün: `tests/Service/Public/PublicCodeFormatTest.php` und `frontend/src/utils/publicCodeFormat.spec.ts` (gleiche Testvektoren inkl. URL mit US-Layout; alle Einzelfehler und Nachbarvertauschungen für 200 bzw. 50 Stichproben-Codes erkannt, fehlerhafter Block korrekt).

Am 2026-10-27 ausgeführt, grün: `tests/Integration/QrResolverIntegrationTest.php` (Format, Prüfzeichen, Vorschläge nur aus eigenen Departments, unbekannt, widerrufen, nicht mehr aktiv, Weiterleitung inkl. Schleife, extern/intern je Typ, Lager nur «bitte anmelden», GA-Ort/-Pack/-Karte ohne Personendaten, Scan-Zählung), `tests/Controller/QrResolveControllerTest.php` (Statuscodes, Ratenbegrenzung je IP, `Retry-After`), `tests/Service/Print/MaterialQrPdfServiceTest.php` (Stufe H, Code im Druckbild, Typ als Klartext, ein QR je Etikett), `tests/Wiring/ControllersAreRegisteredTest.php`; Frontend `utils/scanParser.spec.ts`, `utils/qrRoute.spec.ts`, `composables/qrScanTarget.spec.ts`. Zusätzlich von Hand gegen die Entwicklungsdatenbank `mvdb_neu`: anonym, angemeldet, Tippfehler mit Vorschlag.

Am 2026-12-29 ausgeführt, grün: `tests/Integration/PublicCodeBlockIntegrationTest.php` (100 verschiedene Codes, fremdes Department, nicht freigegeben, 409, Zeilensperre über zweite Verbindung, Ersetzen mit Weiterleitung, DB-Checks), `tests/Integration/QrResolverIntegrationTest.php` (reservierte Codes je Sicht), `frontend/src/views/public/QrResolveView.spec.ts` (Hinweis mit und ohne Anmeldung).

Am 2026-12-30 ausgeführt, grün: `LabelServiceView.spec.ts`, `tests/Integration/LabelOrderIntegrationTest.php` (Reiter, Suche, Seiten, Mails genau einmal, Mailfehler; Ablauf vom Shop bis zum freien Vorrat, doppeltes Annehmen, fremdes Department, Person ohne Freigabe, geänderter Preis), `LabelBuyHint.spec.ts`.

Am 2026-12-29 ausgeführt, grün: `tests/Integration/MaterialLabelScanIntegrationTest.php` (12 Seriennummern verbrauchen 12 von 100 Etiketten, kein zweiter Code, bei Fehlern bleibt alles frei), `LabelScanField.spec.ts`, `useScanShowMaterial.spec.ts`, `QrResolveView.spec.ts`. Material-Wizard und Zuordnen-Dialog sind nicht automatisch getestet.

Am 2027-01-01 ausgeführt, grün (#637): `PublicCodeFormatTest`, `QrResolveControllerTest` (Limit je Person), `MaterialLabelScanIntegrationTest` (EAN und eMatChef-Code treffen dieselbe Charge, UPC-A/EAN-13, mehrere Chargen, eMatChef-Code im EAN-Feld), `publicCodeFormat.spec.ts`, `useScanResolve.spec.ts`, `useMaterialJourneyScan.spec.ts`, `LabelScanField.spec.ts`, `BarcodeScannerPanel.spec.ts`. Von Hand mit Hand-Scanner, Handgerät, iPhone und Android noch zu prüfen.

Lücken: Das Frontend-Rendering von `QrResolveView` ist ausser für reservierte Codes nicht automatisch getestet; die Ratenbegrenzung läuft ohne `symfony/lock` (`lock_factory: null`), bei Gleichzeitigkeit sind wenige Abfragen mehr möglich; keine Oberfläche für «Code widerrufen und neu vergeben» und kein Aufrufer für die Weiterleitung überführter Chargen.

## Entscheidungen und Geplantes

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-25) Stand 2026-10-25 sind nur Test- und Demo-Etiketten gedruckt; es gibt keine echten Etiketten im Einsatz. Das QR-Format wird beim Neuaufbau neu und einheitlich festgelegt; Demo-Codes entstehen reproduzierbar aus den Seeds neu. Die Regel «gedruckte Codes bleiben gültig» gilt ab dem neuen Format.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-25) Code-Format für alle QR-Typen gleich: 18 Zeichen aus dem Alphabet `0123456789ABCDEFGHJKMNPQRSTVWX` (30 Zeichen: Crockford-Base32 ohne `I`, `L`, `O`, `U`, zusätzlich ohne `Y` und `Z` gegen Vertauschung bei falschem Tastaturlayout), ≈ 88 Bit Zufall; gedruckt in Grossbuchstaben, Eingabe unabhängig von Gross-/Kleinschreibung.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-25) Variante «nur der Code»: gedruckte URL `https://qr.ematchef.ch/{CODE}` für alle Typen; Objekttyp nur in der zentralen Tabelle; eine zentrale Auflösung für alle Kanäle (Handykamera, App-Scanner, `devices.`-Hub, Handeingabe), Vorschlag `GET /api/qr/{code}`; externe bzw. interne Ansicht je nach Anmeldung und Recht; Aktionen je nach Kontext (Pack-Session, Fahrauftrag, Einlagern). Auch GA-Orte, Packs und Benutzerkarten liegen in der zentralen Tabelle. Material-Etiketten tragen einen Code (Charge); der Typ wird als Klartext neben den QR gedruckt.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-25) Handscanner (Pistole, Tastatur-Wedge) werden auf Schweizer Tastaturlayout eingestellt.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-25) Die externe Ansicht der GA-Benutzerkarte wird in der GA-Feindefinition festgelegt.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-25) Externe Ansicht (ohne Anmeldung) je Typ:

| Typ | Extern |
| --- | --- |
| Material / Charge | Name, Department, Kontaktformular |
| GA-Charge (Entscheid PO, 2026-12-27, #382) | Artikelname, Grossanlass, Kontaktformular; nie Lieferant, Preis, Belege, Mengen |
| Aktivität | Kurzinfo, Department, Kontakt |
| Werkstatt-Ticket | Kurzstatus, Kontakt |
| Lagerort, Regal, Fach | nur «bitte anmelden» |
| GA-Ort | Name des Orts und des Anlasses, ohne Aufgaben oder Material |
| GA-Pack | nur «Material des Grossanlasses X, bitte anmelden» |
| GA-Benutzerkarte | folgt in der GA-Feindefinition |

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-25) Die öffentliche Auflösung erhält eine Ratenbegrenzung je IP-Adresse (Vorschlag 60 Abfragen pro Minute; Wert in der Umsetzung festlegen). Angemeldet gilt seit #637 ein Limit je Person, siehe [Auflösung](#auflösung-zentral).
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-25) Code mit Prüfzeichen: 18 Zeichen = zwei Blöcke à 9 Zeichen, je 8 Zufallszeichen + 1 Prüfzeichen (≈ 78,5 Bit Zufall). Druckbild mit Bindestrich zwischen den Blöcken (`XXXXXXXXX-XXXXXXXXX`), in der URL ohne Bindestrich. Scanner und Handeingabe prüfen die Prüfzeichen und lehnen ungültige Codes ab; der fehlerhafte Block wird erkannt.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-25) Korrekturvorschlag («Meinten Sie …?») bei einem einzelnen falschen Zeichen nur unter existierenden Codes, die zu einem Department des angemeldeten Benutzers gehören; ohne Anmeldung kein Vorschlag.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-25) Alle QR-Etiketten werden mit Fehlerkorrekturstufe H (bis ca. 30 % Beschädigung) gedruckt. Ist: `Service/Print/MaterialQrPdfService.php` verwendet Stufe M (ca. 15 %).
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-25) Lebenszyklus eines Codes:

| Fall | Verhalten |
| --- | --- |
| Etikett beschädigt, Nachdruck | gleicher Code wird neu gedruckt |
| Etikett verloren oder missbraucht | Code widerrufen, neuer Code für das Objekt; alter Code zeigt «nicht mehr gültig», nie ein anderes Objekt |
| Objekt gelöscht oder ausgemustert | Code bleibt reserviert, wird nie neu vergeben, zeigt «nicht mehr aktiv» |
| Charge in andere Charge überführt | alter Code leitet auf die neue Charge weiter |
| Scan-Zählung | Anzahl und letzter Scan je Code (wie heute) |
- Hinweis zur Umsetzung: Das Prüfverfahren je Block (gewichtete Summe modulo einer Primzahl über dem 30-Zeichen-Alphabet) wird so gewählt, dass jeder Einzelfehler und jede Vertauschung benachbarter Zeichen erkannt wird; Nachweis per Test über alle Einzelfehler.
- Hinweis zur Umsetzung: Bei falschem Tastaturlayout verändern sich auch `:` und `/` der URL; der Parser soll deshalb den 18-stelligen Code am Ende der Eingabe erkennen, unabhängig vom Rest der URL.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-25) QR ist ein zentrales Kernsystem: möglichst einheitlich unter `qr.ematchef.ch`, fachlich nach Objekttypen getrennt, mit interner und externer Scanansicht. Neue Kennungen dürfen länger werden; bestehende gedruckte Codes bleiben gültig. Zielbild, Umsetzung offen (eigenes Architekturthema).

- `ENTSCHIEDEN` (frühere Festlegung, `docs/qr/link-schema.md`, Status «Umgesetzt», und `docs/work/qr-url-umbau-plan.md` «Entscheidung») Immer öffentliche Codes in URLs; Material-Etikett immer mit Charge (`/i/m/…/b/…`); `qr.ematchef.ch` nur für öffentliche Kurzseiten; alte Etiketten nur mit `/i/b/{code}` werden nicht mehr unterstützt; Lager-QR nur auf `app.`; Infoscreen über `app…/display/{publicId}`.
- `GEPLANT` (Konzept `docs/qr/link-schema.md`, nicht bestätigt) Auflösung durch Geräte-Scanner unter `devices.ematchef.ch`.

## Offen

- Erledigt durch Entscheide vom 2026-10-25 (Zielbild, noch nicht umgesetzt): GA-Codes kommen in die zentrale Tabelle; Lager-Etiketten laufen über `qr.ematchef.ch` mit interner Ansicht nach Anmeldung; Ratenbegrenzung für die öffentliche Auflösung; Weiterleitung beim Überführen einer Charge (heute ungenutzte Funktion `reassignBatchPublicCode()`).
- `UNKLAR` **Prüfauftrag bis zur Umsetzung (Organisationsphase):** `GET /api/public/lookup/c/{code}` liefert heute ohne Login Anzeigename, Ressort, Rolle, `may_drive` und Fahrklassen einer Person; die künftige externe Ansicht der Benutzerkarte folgt in der GA-Feindefinition.
- `UNKLAR` Umsetzungsplan für das neue QR-System (zentrale Auflösung, Prüfzeichen, Etiketten, Seeds/`DemoStableCodes`, Parser für `devices.`) – zusammen mit dem Neuaufbau (IDs, Rollen, Ausgangsschema) zu planen.
