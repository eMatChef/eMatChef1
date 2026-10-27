# 02 Public Codes und QR

Öffentliche Kurzcodes für QR-Etiketten, ihre Erzeugung, Auflösung und Lebensdauer. Gedruckte Codes sind langlebige Adressen: Stabilität bestehender Kennungen und Routen hat Vorrang. ID-Verfahren allgemein: [03](./03_ID-Generator.md).

## Verantwortung und Grenzen

- `IMPLEMENTIERT` Zentral: Tabelle `public_code` mit `Service/Public/PublicCodeService.php` für Material, Charge, Aktivität, Werkstatt und Lager (Standort, Regal, Fach). Öffentliche Auflösung über `Controller/Public/PublicLookupController.php`, interne Lager-Auflösung über `Controller/StorageQrController.php`.
- `IMPLEMENTIERT` (Neuaufbau Task 4) GA-Orte, GA-Packs und GA-Benutzerkarten tragen keine eigene Codespalte mehr; ihre Codes liegen in `public_code` (Typen `ga_place`, `ga_pack`, `ga_user_card`, `PublicCode::TYPE_GA_*`). Die GA-Services holen Codes über `PublicCodeService::ensureCode/codeFor/activeEntryForCode`. Die Benutzerkarte hat einen zusammengesetzten Schlüssel (Department + Benutzer): `entity_id` ist die Benutzer-ID, das Department gehört zur Suche. Die GA-Lookup-Routen bleiben bis Task 7 bestehen.
- `IMPLEMENTIERT` (Neuaufbau Task 4) Tabelle `public_code`: `public_code` 18 Zeichen; `status` (`active`, `revoked`, `inactive`) ersetzt `is_active`; `redirect_to_code` für die Weiterleitung einer überführten Charge; Teil-Unique `uq_public_code_active_per_entity` über (`entity_type`, `entity_id`, `department_id`) für aktive Einträge. `PublicCodeService::createEntry` erzeugt Codes nur noch mit `PublicCodeFormat::generate()`; `IdGenerator::generatePublicCode` entfällt. Demo-Codes: `DemoStableCodes::code()` (reproduzierbar, gültiges Format; Seeds geben sie über `PublicCodeService::assignStableCode` und räumen dabei den Code gelöschter Seed-Objekte frei). Lebenszyklus und Auflösung folgen in Task 7.
- `IMPLEMENTIERT` (Neuaufbau Task 2) Neues Code-Format: `Service/Public/PublicCodeFormat.php` (Erzeugung, Normalisierung, Prüfzeichen, fehlerhafter Block, Druckbild, Kandidaten bei einem falschen Zeichen) und `frontend/src/utils/publicCodeFormat.ts` (gleiche Prüflogik ohne Erzeugung). Prüfverfahren je Block: Σ (Position 1–9 × Zeichenwert) ≡ 0 mod 31; ergibt sich der Prüfwert 30, wird der Block neu gewürfelt (≈ 39,2 Bit Zufall je Block). Normalisierung: Leerzeichen und Bindestriche entfernt, Gross-/Kleinschreibung egal, Code = letzte 18 Zeichen am Ende der Eingabe.
- `IMPLEMENTIERT` Nicht Teil dieses Mechanismus: Infoscreen-Adresse `app…/display/{publicId}` (`department_display_screen.public_id`, PIN + Geräte-Cookie) und das Geräte-Pairing (`DisplayPairingRequest`); siehe Infoscreen-Engine (folgt).
- `IMPLEMENTIERT` `print_task_item.public_code` und `public_found_item_message.public_code` speichern nur eine Kopie des gescannten bzw. gedruckten Codes, keine eigenen Codes.

## Code-Typen und URLs

| Typ | Speicher | Format | Gedruckte URL | Frontend-Route | Lookup-API | Öffentlich |
| --- | --- | --- | --- | --- | --- | --- |
| Material + Charge | `public_code` (`material`, `batch`) | Base64url aus 10 Zufallsbytes (80 Bit, i. d. R. 14 Zeichen) | `{APP_PUBLIC_QR_URL}/i/m/{materialCode}/b/{batchCode}` | `/i/m/:matCode/b/:batchCode` | `GET /api/public/lookup/m/{m}/b/{b}` | ja |
| Material allein | `public_code` (`material`) | wie oben | (nicht mehr als Etikett) | `/i/m/:code` | `GET …/lookup/m/{code}` | ja |
| Aktivität | `public_code` (`activity`) | wie oben | `…/i/a/{code}` | `/i/a/:activityCode` | `GET …/lookup/a/{code}` | ja |
| Werkstatt | `public_code` (`workshop`) | wie oben | `…/i/w/{code}` | `/i/w/:workshopCode` | `GET …/lookup/w/{code}` | ja |
| Lager Standort/Regal/Fach | `public_code` (`storage_address`, `storage_rack`, `storage_slot`), `is_public = false` | wie oben | `app…/i/l/{code}`, `/i/r/{code}`, `/i/s/{code}` (`frontend/src/utils/internalStorageQrUrl.ts`) | keine eigene Route | `GET /api/storage-qr/lookup/{l|r|s}/{code}?department_id=…` (angemeldet) | nein |
| GA-Ort | `department_grossanlass_place.public_code` | Präfix `ga` + 10 Hex (12 Zeichen, 40 Bit Zufall) | `…/i/ga/{code}` (Alias `/i/p/{code}`) | `/i/ga/:placeCode`, `/i/p/:placeCode` | `GET …/lookup/ga/{code}`, `…/p/{code}` | ja |
| GA-Pack | `department_grossanlass_pack.public_code` | Präfix `pk` + 10 Hex | `…/i/k/{code}` | `/i/k/:packCode` | `GET …/lookup/k/{code}` | ja |
| GA-Benutzerkarte | `department_grossanlass_user_card.public_code` | Präfix `uc` + 10 Hex | `…/i/c/{code}` | `/i/c/:cardCode` | `GET …/lookup/c/{code}` | ja |

- `IMPLEMENTIERT` Sammelroute `/i/:type/:code` leitet `a`, `w`, `m`, `c`, `ga`, `p`, `k` auf die jeweilige Route, alles andere auf `/` (`frontend/src/router/index.ts`, Zeile um 515).
- `IMPLEMENTIERT` Auf dem QR-Host (`VITE_QR_PUBLIC_HOST`) bleiben `/i/…`-Aufrufe dort; Start, Login und Rechtstexte springen zur Hauptdomain (`applyQrHostRedirects`).
- `IMPLEMENTIERT` Basis-URL für gedruckte Codes: Env `APP_PUBLIC_QR_URL` (`PublicCodeService`, `GrossanlassPlaceCodes::qrUrl`).

## Ablauf

### Erzeugung

1. Ein Code entsteht bei Bedarf über `ensure…PublicCode()` (Material, Charge, Aktivität, Werkstatt, Lager) — z. B. beim Anlegen, Import oder QR-Druck.
2. `ensure…` ist idempotent: existiert ein aktiver Code für dieselbe Entity, wird er zurückgegeben (`findActivePublicCodeForEntity`). Ein Code wird nie neu gewürfelt, solange der alte aktiv ist.
3. Neuer Eintrag: ID mit Präfix `pc` (`generate12UniqueWithPrefix`), Code über `IdGenerator::generateUniquePublicCode` (bis 20 Versuche mit DB-Prüfung), `is_public`/`is_active` gesetzt, `version` 1.
4. Charge ohne Seriennummer bei serialisiertem Material erhält keinen Batch-Code (Kommentar an `ensureBatchPublicCode`).
5. GA-Codes entstehen beim Anlegen von Ort, Pack und Benutzerkarte über `GrossanlassIdGenerator::unique(…, 'publicCode')` (bis 10 Versuche).

### Auflösung (öffentlich)

1. Code normalisieren (trim), Eintrag zu Typ und Code suchen.
2. Ablehnen (404), wenn nicht öffentlich, nicht aktiv, widerrufen, abgelaufen (`expires_at`) oder die Ziel-Entity gelöscht ist.
3. Öffentliche Einstellungen des Departments lesen (Kontaktformular, Kontakt-E-Mail, Hinweis).
4. Scan zählen (`scan_count`, `last_scanned_at`); Fehler beim Zählen werden geschluckt, die Antwort hat Vorrang (`recordSuccessfulPublicScan`).
5. Schlanke Antwort: Name/Beschreibung des Objekts, Department, optional Kontakt.

GA-Resolver (`GrossanlassPlaceService::resolvePublic`, `GrossanlassPackService::resolvePublic`, `GrossanlassUserCardService::resolvePublicByCode`) suchen seit Task 4 über die zentrale Tabelle (`activeEntryForCode`), liefern aber noch ihre eigene Antwort; Widerruf, Ablauf und Scan-Zählung des zentralen Mechanismus gibt es dort nicht.

### Auflösung (intern, Lager)

`GET /api/storage-qr/lookup/{l|r|s}/{code}` verlangt `department_id`, prüft den Department-Zugriff und lehnt Codes eines anderen Departments ab; genutzt vom Scanner im Packablauf (`composables/useMaterialJourneyScan.ts`, `MaterialStoreShelveSheet.vue`, `utils/scanParser.ts`).

### Lebenszyklus

- `IMPLEMENTIERT` Widerruf: `revokePublicCodeForEntity()` setzt `is_active = false` und `revoked_at`; Aufrufer heute nur `StorageLocationController` (Löschen von Lagerorten).
- `IMPLEMENTIERT` `reassignBatchPublicCode()` (Code einer Charge auf eine andere übertragen) existiert, hat aber keinen Aufrufer.
- `IMPLEMENTIERT` Felder `expires_at`, `version` werden bei der Erzeugung nicht befristet bzw. nur auf 1 gesetzt.

## Verwendung im Department

Etiketten für Material/Charge, Aktivitäts- und Werkstatt-QR, Lager-QR (Druckkorb, PDF über `StorageQrService` und `/api/storage-qr/pdf|queue-print`), Fundmeldungen über die öffentliche Seite (`PublicFoundItemContactService`), Import-Pfade (`MaterialImportService`, `SupplierImportService`, `SupplierTemplateImportService`), Material-QR-Export (`MaterialQrExportCollector`).

## Erweiterung im Grossanlass

- `IMPLEMENTIERT` Wiederverwendet: Aktivitäts-Code des GA (`GrossanlassDepartmentCreateService`, `GrossanlassPlanungService`); zentraler Lookup-Controller und Frontend-Routing.
- `IMPLEMENTIERT` Eigenständig: GA-Orte (`/i/ga`, Alias `/i/p` für bereits gedruckte Schilder), Packs (`/i/k`), Benutzerkarten (`/i/c`); Ort-Scan-Seite (`views/public/PublicGrossanlassPlaceView.vue`), Pack-Seite (`PublicGrossanlassPackView.vue`).
- `IMPLEMENTIERT` Infoscreens zeigen Codes an: Department-Display den Aktivitäts-Code (`DepartmentDisplayDataService`), GA-Live-Daten Pack-Codes (`DisplayLiveDataService`).

## Invarianten

Ab dem neuen QR-Format (Neuaufbau). Die früheren Invarianten «keine Änderung an bestehenden QR-Formaten oder Routen» und «Alias `/i/p/` muss erhalten bleiben» sind durch den Entscheid PO vom 2026-10-25 überholt (nur Test- und Demo-Etiketten gedruckt, Format wird neu festgelegt; siehe [Entscheidungen](#entscheidungen-und-geplantes)). Sie gelten für das heutige Format bis zum Neuaufbau.

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-25) Gedruckte Codes des neuen Formats bleiben dauerhaft gültig; Codes werden nie neu vergeben (Lebenszyklus).
- Ein aktiver Code einer Entity wird nie ersetzt; neue Codes nur bei Widerruf.
- Codes sind global eindeutig in der zentralen Tabelle (auch GA-Orte, -Packs, -Benutzerkarten).
- In QR-URLs stehen nur öffentliche Codes, nie interne IDs.
- Interne Typen (Lagerort, Regal, Fach) zeigen ohne Anmeldung nur «bitte anmelden»; interne Daten nur angemeldet und mit Recht im eigenen Department.

## Fehlerfälle

| Fall | Ergebnis |
| --- | --- |
| Code unbekannt, inaktiv, widerrufen, abgelaufen, Ziel gelöscht | 404 (`Public-Code nicht gefunden oder nicht aktiv`) |
| Lager-Lookup ohne `department_id` | 400 |
| Lager-Code anderes Department | 404 `Code nicht gefunden` (Abgleich `department_id`, kein Hinweis auf Existenz) |
| Unbekannter Typ in `/i/:type/:code` | Weiterleitung auf `/` |
| Lager-Etikett im normalen Browser geöffnet (`/i/l|r|s/…`) | keine eigene Route → Sammelroute → `/` |
| Kollision bei Erzeugung | erneuter Versuch; nach 20 (zentral) bzw. 10 (GA) Versuchen `RuntimeException` |

## Tests

Am 2026-10-26 ausgeführt, grün: `tests/Service/Public/PublicCodeFormatTest.php` und `frontend/src/utils/publicCodeFormat.spec.ts` (gleiche Testvektoren inkl. URL mit US-Layout; alle Einzelfehler und Nachbarvertauschungen für 200 bzw. 50 Stichproben-Codes erkannt, fehlerhafter Block korrekt).

Am 2026-10-25 ausgeführt, grün: `GrossanlassPlaceCodesTest`, `GrossanlassPackServiceTest`, `GrossanlassStorageLagerplatzIntegrationTest`, Frontend `utils/scanParser.spec.ts`, `utils/displayPairingLink.spec.ts`. Weitere Bezüge in `DisplayMapDataIntegrationTest`, `DemoOrganisationSeedIntegrationTest`, `DemoSharedOrganisationEventIntegrationTest` (nicht einzeln ausgeführt).

Lücken: kein Test für `PublicCodeService` (Erzeugung, Idempotenz, Ablehnung inaktiver/abgelaufener Codes, Scan-Zählung), kein Test für `PublicLookupController`, keine Tests für Lager-Lookup über fremde Departments.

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
| Aktivität | Kurzinfo, Department, Kontakt |
| Werkstatt-Ticket | Kurzstatus, Kontakt |
| Lagerort, Regal, Fach | nur «bitte anmelden» |
| GA-Ort | Name des Orts und des Anlasses, ohne Aufgaben oder Material |
| GA-Pack | nur «Material des Grossanlasses X, bitte anmelden» |
| GA-Benutzerkarte | folgt in der GA-Feindefinition |

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-25) Die öffentliche Auflösung erhält eine Ratenbegrenzung je IP-Adresse (Vorschlag 60 Abfragen pro Minute; Wert in der Umsetzung festlegen).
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
