# 15 Etikettenservice und RFID

Vorgedruckte Etiketten auf Vorrat: bestellen, scannen, Material zuordnen; später RFID. Stand 2026-12-29, Konzept und Umsetzungsplan, noch nichts davon gebaut. Die eigenen Drucker eines Departments und die A4-Blätter stehen im Dokument 14 «Drucken».

Gemeinsames Kernmodul für normale Departments und Grossanlässe. Bezug: [02 Public Codes und QR](./02_Public-Codes-und-QR.md), [07 Material, Bestand und Chargen](./07_Material-Bestand-und-Chargen.md), [10 Zentrale PDF-Erzeugung](./10_PDF-Erzeugung.md), [12 Geräte und Scannen](./12_Geraete-und-Scannen.md).

## 1. Zusammenfassung und Zielbild

- `ENTSCHIEDEN` (PO-Gespräch 2026-12-29): Ein zentraler eMatChef-Etikettenservice soll langlebige, vorgedruckte Etiketten an Departments verkaufen und versenden. Nicht jedes Department muss einen eigenen Etikettendrucker kaufen.
- `ENTSCHIEDEN` (PO-Gespräch 2026-12-29): Öffentliche Codes werden in Blöcken vorab reserviert und einem Department zugeordnet. Die Etiketten können produziert werden, ohne dass ein Materialobjekt existiert.
- `ENTSCHIEDEN` (PO-Gespräch 2026-12-29): Beim Erstellen von Material kann der Benutzer einen vorgedruckten Code scannen und der konkreten Charge bzw. dem konkreten Objekt zuordnen.
- `ENTSCHIEDEN` (PO-Gespräch 2026-12-29): QR und UHF-RFID sind die vorgesehenen Identifikationsmedien. NFC wird vorerst nicht umgesetzt.
- `ENTSCHIEDEN` (Entscheid PO, 2026-12-29): Ein Department bestellt seine Codes selbst im Shop. Die Etiketten sind für Material bestimmt.
- `ENTSCHIEDEN` (Entscheid PO, 2026-12-29): Wer ein Etikett scannt, das noch mit keinem Material verknüpft ist, landet direkt im Material-Wizard (Abschnitt 3.3).
- `ENTSCHIEDEN` (Entscheid PO, 2026-12-29): Zuerst kommen die Etappen P1 bis P4 ohne neue Hardware. Device Agent und Direktdruck (P5) sowie RFID (P6, P7) warten.
- `GEPLANT`: QR-Etiketten aus Polyester bzw. geeigneten synthetischen Materialien im Thermotransferdruck mit Reinharzfarbband; Soft Tags, flexible On-Metal-Etiketten und separat codierte Hard Tags.
- `ENTSCHIEDEN` (Entscheid PO, 2026-12-30): Der zentrale Druck startet mit einem industriellen Thermotransferdrucker ohne RFID. Erst bei Bedarf kommt ein zweiter Drucker mit RFID dazu; der erste bleibt für QR-Etiketten in Betrieb.
- `GEPLANT`: Lokale Druckstation mit Device Agent; optional eigener Drucker eines Departments.
- `GEPLANT`: Ein bestehender Public Code bleibt die einzige fachliche öffentliche Identität. Kein zweiter QR-Generator und keine typabhängigen neuen QR-URLs. RFID ist ein weiterer physischer Träger derselben Identität.

Das Ziel ist, mit der bestehenden QR-Infrastruktur bereits nutzbare Etiketten auf Vorrat anzubieten und die Hardware erst schrittweise zu automatisieren. Ein Materialwart kann zunächst allein mit Smartphone-Kamera arbeiten; RFID-Lesegeräte können später ergänzt werden.

## 2. Ist-Stand und Wiederverwendung

Code- und Dokumentationsstichprobe im Repository [eMatChef/eMatChef1](https://github.com/eMatChef/eMatChef1/tree/develop), Branch develop; bisherige Recherche 2026-12-29.

| Status | Baustein | Ort / Bedeutung |
| --- | --- | --- |
| IMPLEMENTIERT | Zentrales Register | `backend/src/Entity/PublicCode.php`, `public_code`, global eindeutiger Code mit 18 Zeichen, Status active/revoked/inactive; entity_type, entity_id und department_id sind derzeit verpflichtend. Ein reservierter Code ohne Ziel ist noch nicht vorgesehen. |
| IMPLEMENTIERT | Code-Format | `Service/Public/PublicCodeFormat.php`, `frontend/src/utils/publicCodeFormat.ts`: zwei Blöcke zu neun Zeichen, je ein Prüfzeichen; bestehender Generator und Normalisierung. |
| IMPLEMENTIERT | Zentrale Auflösung | `GET /api/qr/{code}`, `QrResolver`, `QrResolveView.vue`; öffentliche oder interne Ansicht je nach Berechtigung. |
| IMPLEMENTIERT | Druckkorb | `PrintTaskItem`, `PrintTaskController`, `MaterialQrPdfService`; derzeit objektbezogene Einträge mit Pflichtfeldern entity_type und entity_id. PDF-Erzeugung vorhanden, physischer Druck nicht zuverlässig vom Server bestätigt. |
| IMPLEMENTIERT | PDF-Unterbau | `Service/Pdf/PdfRenderer`, `PdfDocument`, `PdfTarget`. Gemeinsam für Department und GA. |
| IMPLEMENTIERT | Scanner-Kern | `ScanButton.vue`, `BarcodeScannerPanel.vue`, `useScanResolve.ts`, `useScanKeyTiming.ts`, `scanParser` und `qrScanTarget.ts`. Scanner erkennt Eingabe; Bildschirm entscheidet über die Wirkung. |
| IMPLEMENTIERT | Lager-Geräte | `WarehouseDeviceService`, `WarehouseDevicePin` bzw. bestehende QR-/Code-Kopplung siehe Knowledge 12; Druckstation ist ein neuer Gerätetyp, keine vorhandene Funktion. |
| GEPLANT | Blockreservierung, Bestell-/Versandservice, Direktdruck, RFID | Erweiterungen der vorhandenen Komponenten. |

Die Knowledge-Dokumente enthalten teilweise ältere Abschnitte (z. B. typisierte /i/-QR-URLs vor dem Neuaufbau). Für neue Etiketten gilt der aktuelle zentrale Resolver, nicht das alte URL-Schema. Vor Beginn jedes Arbeitspakets die aktuellen Services, Routen, Rollen und Migrationen im Zielbranch abgleichen; diese Datei ist keine vollständige Code-Audit-Tätigkeit.

## 3. Fachlicher Ablauf

### 3.1 Bestellung und Produktion

1. Ein berechtigter Benutzer wählt im Department den Etikettentyp und die Anzahl (z. B. 50, 100, 250, 500 oder 1'000).
2. Er sieht Preis, Lieferkosten, voraussichtliche Verfügbarkeit und Versandadresse und bestätigt die Bestellung.
3. Das zentrale eMatChef-Team prüft bzw. bestätigt die Bestellung. Der Server erzeugt einen Code-Block mit genau der gewünschten Menge global eindeutiger, noch nicht zugeordneter Public Codes.
4. Die Codes gehören von Beginn an eindeutig zum bestellenden Department. Kein Material wird dabei angelegt oder im Bestand gebucht.
5. Die zentrale Druckstation produziert das gewählte Etikettenprofil. Bei RFID zusätzlich EPC schreiben und rücklesen/prüfen.
6. Fehlerhafte oder unklar produzierte Etiketten werden aussortiert; Sperrung und Ersatzcode werden protokolliert. Nur nachweislich brauchbare Etiketten werden gepackt.
7. Bestellung verpacken, Versand erfassen; Department kann den Eingang bestätigen.
8. Im Department erscheinen die Etiketten als verfügbarer Vorrat. Die Zuordnung erfolgt bei Bedarf per Scan.

Optional: Ein Systemadministrator kann einen Code-Block ohne Kundenbestellung für ein Department reservieren (Pilot, interner Grossanlass, Kulanz). Dieselben Dienste, keine manuelle Datenbankbearbeitung.

### 3.2 Material erfassen

Beispiel: 100 vorgedruckte Etiketten wurden geliefert; 12 neue Akkuschrauber werden erfasst.

- `ENTSCHIEDEN` (Entscheid PO, 2026-12-29): Hat das Department Etiketten bestellt, zeigt «Material anlegen» ein Feld zum Scannen des QR-Codes.
- `ENTSCHIEDEN` (Entscheid PO, 2026-12-29): Lebensmittel sind ausgenommen. Dort dient der Barcode, der schon auf der Packung ist.
- `GEPLANT`: Das Feld erscheint, solange freie, freigegebene Codes im Vorrat sind. Es darf leer bleiben, dann entsteht der Code wie bisher automatisch. Bei Lebensmitteln (`is_food`) steht an derselben Stelle das bestehende Feld EAN mit Scan-Knopf; heute lässt sich die EAN im Wizard nur eintippen. Wird nach dem Scan eines freien Etiketts «Lebensmittel» gewählt, bleibt das Etikett frei und der Wizard weist darauf hin.
- `ENTSCHIEDEN` (Entscheid PO, 2026-12-29): Beim Anlegen von Material weist eMatChef darauf hin, dass man Etiketten kaufen kann, mit Link in den Shop.
- `GEPLANT`: Der Hinweis steht dort, wo sonst das Scan-Feld ist, wenn keine freien Etiketten da sind. Er erscheint nur für Personen, die im Shop bestellen dürfen, nur wenn Etiketten angeboten werden, und nicht bei Lebensmitteln. Er lässt sich ausblenden. Der Link öffnet den Shop in einem neuen Tab, damit die Eingaben im Wizard erhalten bleiben.
- Im Material-Erstellungswizard und bei «Charge erstellen» sind zwei Wege möglich: Code automatisch erzeugen (bisheriges Verhalten) oder «Vorgedrucktes Etikett scannen».
- Der vorhandene ScanButton bzw. HID-Scanner oder die manuelle Eingabe liefert den Code. Die serverseitige Prüfung zeigt «Für dieses Department reserviert und verfügbar».
- Der Benutzer wählt fachlich den Zieltyp bzw. die konkrete Charge; das Backend erzeugt das Zielobjekt und bindet den reservierten Code innerhalb derselben DB-Transaktion. Bei Abbruch werden keine Codes verbraucht.
- Bei serialisiertem Material werden zwölf einzelne Einheiten/Chargen gemäss bestehendem Seriennummernmodell erfasst und zwölf verschiedene Etiketten zugeordnet. Ein unserialisierter Mengenbestand bleibt eine Charge und erhält grundsätzlich einen Code, nicht automatisch einen pro Mengeneinheit.
- Der Code wird aktiv, der Vorrat sinkt im Beispiel auf 88. QR und RFID führen künftig zum gleichen Ziel.
- Bestehende Materialobjekte können ein vorgedrucktes Etikett zugeordnet bekommen. Wenn schon ein aktiver Code existiert, nie unbemerkt austauschen, sondern nachfragen (Abschnitt 3.3).

### 3.3 Etikett zuerst scannen

`ENTSCHIEDEN` (Entscheid PO, 2026-12-29): Ein Etikett ohne verknüpftes Material öffnet den Material-Wizard. Die Einzelheiten der Tabelle sind `GEPLANT`.

| Wer scannt wo | Was passiert |
| --- | --- |
| Berechtigte Person (`material.manage`) des Departments, in der Inventarübersicht, in der Suche oder mit der Handykamera über `qr.ematchef.ch` | Der Material-Wizard öffnet sich, der Code ist eingetragen. Zuoberst steht «Zu bestehendem Material hinzufügen» für den Fall, dass der Artikel schon erfasst ist. |
| Mitglied des Departments ohne dieses Recht | «Dieses Etikett ist noch keinem Material zugeordnet.» |
| Nicht angemeldet | Derselbe Hinweis mit Knopf «Anmelden», ohne Name des Departments. Nach der Anmeldung geht es mit demselben Code weiter. |
| Angemeldet, anderes Department | Derselbe neutrale Hinweis, ohne Name des Departments |
| Beim Packen, bei der Rücknahme oder in der Inventur | Nur Hinweis. Der laufende Ablauf wird nicht verlassen und nichts gebucht. |

- Der Scan allein verändert nichts. Der Code wird erst beim Speichern des Materials verbraucht; bei Abbruch bleibt er frei.
- «Zu bestehendem Material hinzufügen» heisst: eine neue Charge anlegen oder eine bestehende Charge wählen. Bestehende Chargen haben fast immer schon einen automatisch erzeugten Code. eMatChef fragt dann «Neues Etikett verwenden?»; bei Ja gilt der gescannte Code, und der alte leitet auf ihn weiter (`redirect_to_code`). Schon aufgeklebte Etiketten funktionieren so weiter.
- Ein fotografiertes Etikett reicht nie, um einen Code zu beanspruchen; das Backend prüft Department und Recht.
- Bei serialisiertem Material braucht jede Einheit ihr eigenes Etikett: Im Wizard wird pro Seriennummer eines gescannt. Der zuerst gescannte Code gehört zur ersten Einheit.

### 3.4 Weitere Objektarten

Universell vorgedruckte Codes sind zunächst typneutral. Der Objekttyp steht erst nach Aktivierung in der Tabelle. Material/Charge ist der erste Anwendungsfall; später Lagerort, Regal, Fach, GA-Ort, GA-Pack, physische KOMBO im bestehenden Modell, weitere explizit im Public-Code-Register unterstützte Objekte. Keine neuen Schattenobjekte für Etiketten erzeugen.

### 3.5 Bestellung im Shop

- `ENTSCHIEDEN` (Entscheid PO, 2026-12-29): Etiketten werden im Shop bestellt.
- `ENTSCHIEDEN` (Entscheid PO, 2026-12-30): Lieferantenshop und Etikettenshop kommen nach `shop.ematchef.ch`, sichtbar nur für angemeldete Benutzer. Der Menüpunkt «Lieferanten-Shop» in der App fällt weg. Das ersetzt den früheren Plan, die Etiketten im Shop der App zu verkaufen.
- `ENTSCHIEDEN` (Entscheid PO, 2026-12-30): Angemeldet zeigt der Shop oben drei Kacheln: eMatChef mit den Etiketten, Lieferanten, Weiterverkauf der Anlässe. Darunter steht das Angebot der gewählten Kachel. `GEPLANT`: Etiketten sind vorgewählt. Ohne Anmeldung erscheinen nur «Weiterverkauf» mit den öffentlichen Angeboten und «Öffentliche Vermietungen» (Entscheid PO, 2026-12-30).
- `ENTSCHIEDEN` (Entscheid PO, 2026-12-30): Eine vierte Kachel «Öffentliche Vermietungen» steht als Platzhalter mit «In Entwicklung» da. Der Inhalt wird noch nicht ausgearbeitet. Sie ist für alle sichtbar, auch ohne Anmeldung.
- `ENTSCHIEDEN` (Entscheid PO, 2026-12-30): Der Shop hat einen zentralen Warenkorb und einen Checkout für alle Kacheln.
- `GEPLANT`: Der Warenkorb ist nach Anbieter gruppiert. Adresse und Kontakt gibt man einmal ein; daraus entsteht je Anbieter ein eigener Vorgang (Etikettenbestellung, Reservation beim Anlass). Reserviert wird erst mit dem Abschicken. Ohne Anmeldung enthält er nur Weiterverkauf.
- `ENTSCHIEDEN` (Entscheid PO, 2026-12-30): Artikel von Lieferanten gehen als Bestellanfrage an die Firma. Sie bestätigt Preis und Lieferung, bezahlt wird direkt bei ihr. `GEPLANT`: Ein geänderter Preis gilt erst, wenn das Department ihn annimmt. Danach läuft die bestehende Übergabe mit Import. Umsetzung: #594.
- `GEPLANT`: Bestellen und Importieren dürfen weiterhin nur `mw` und `dc` (`supplier_shop.use`); das Backend prüft das. Wer in mehreren Departments bestellen darf, wählt zuerst, für welches.
- `GEPLANT`: Katalog, Vorlagen, Lieferungen und Merkliste ziehen zusammen um. Die alte Adresse in der App entfällt ohne Weiterleitung (Entscheid PO, 2026-12-30). Das Ausführen der Aufträge (`/etikettenservice`) bleibt in der App.
- `ENTSCHIEDEN` (Entscheid PO, 2026-12-29): eMatChef hat im Shop einen eigenen Bereich. Er steht zuoberst, vor den Angeboten der Firmen.
- `ENTSCHIEDEN` (Entscheid PO, 2026-12-29): Der Superadmin führt diesen Bereich und die Aufträge aus. Er kann einzelnen Benutzern, die Etiketten drucken können, dafür eine Freigabe geben.
- `GEPLANT`: Die Freigabe hängt am Benutzer und gilt nur für den Etikettenservice: Produkte und Preise pflegen, Aufträge annehmen, drucken, versenden. Vorbild ist die Freigabe für die Bearbeitung der Hilfetexte (`HelpTextEditService::EDITOR_ROLE`). Sie gibt keinen Zugriff auf Material, Mitglieder oder andere Daten eines Departments. Wer druckt, sieht nur Department-Name, Lieferadresse, Produkt, Menge und die Codes des Auftrags. Vergeben und Entziehen wird protokolliert.
- `GEPLANT`: Heute erscheint der Menüpunkt «Shop» nur, wenn eine Firma Artikel anbietet (`SidebarNavigation.vue`, `supplierShopHasArticles`). Mit dem eMatChef-Bereich erscheint er auch bei aktiven Etikettenprodukten.
- `GEPLANT`: Die Codes eines Blocks lassen sich zuordnen, sobald die Bestellung als versendet gilt. Vorher könnte ein Code auf einem Etikett verbraucht werden, das später Ausschuss ist.

### 3.6 Druckarten, Beschriftung und Kopien

Ergänzung des PO vom 2026-12-30. Sie ersetzt ältere Aussagen zu Hardware, Vorlagen und Druckmengen in diesem Dokument.

| Druckart | Zeitpunkt | Inhalt | Code |
| --- | --- | --- | --- |
| Vorratsetikett | vor dem Erfassen | QR, Code als Klartext, eMatChef | ein reservierter Code je künftigem Objekt |
| Objektetikett | beim oder nach dem Erfassen | QR, Code, Materialname, bei Bedarf Charge, Serien- oder Kistennummer | der bestehende Code des Objekts |
| Beschriftung | bei bekannter Kiste, Lagerort oder Materialgruppe | grosser Name, Nummer, Inhalt, Menge, Zusatztext, QR des Ziels | der bestehende Code; reine Textschilder brauchen keinen |

- `ENTSCHIEDEN` (Entscheid PO, 2026-12-30): Neben Vorratsetiketten lassen sich Etiketten mit lesbarem Namen und grössere Beschriftungen für Kisten bestellen.
- `ENTSCHIEDEN` (Entscheid PO, 2026-12-30): Pro Objekt ist die Anzahl der Etiketten wählbar. Alle Kopien tragen denselben Code. 10 Kisten zu je 5 Etiketten sind 50 Etiketten, 10 Codes, keine neue Kiste und keine Bestandsbewegung.
- `ENTSCHIEDEN` (Entscheid PO, 2026-12-30): Druck, Bestellung, Vorlagen und Geräte gehören zu einem gemeinsamen System, ohne eigenes Drucksystem für QR, Klartext oder RFID.
- `GEPLANT`: Schnellwahl für Kisten: Vorderseite 1, Vorder- und Rückseite 2, vier Seiten 4, vier Seiten und Deckel 5, alle Flächen 6, sonst frei bis zu einer Obergrenze. Verschiedene Formate je Fläche sind eigene Positionen.
- `GEPLANT`: Eine Vorratsbestellung sagt immer beides: Anzahl verschiedener Codes und Anzahl Etiketten. Standard ist eine Kopie pro Code. Mehrere Kopien eines Codes werden hintereinander gedruckt und als Satz verpackt.
- `GEPLANT`: Vorlagen haben eine Version. Ein bestätigter Auftrag hält Vorlage, Feldwerte, Kopienzahl und Preis fest; spätere Namensänderungen ändern ihn nicht. Der Preis rechnet mit der Zahl der Etiketten, nicht der Codes.
- `GEPLANT`: Erste Formate zum Testen: 50 × 25 mm klein, 60 × 30 mm Werkzeug, 76 × 25 mm Standard, 100 × 50 mm Kiste, 100 × 100 mm Grossbeschriftung, 100 × 150 mm Inhaltsliste. Lange Namen werden umbrochen und nie unbemerkt abgeschnitten.
- `IMPLEMENTIERT` (2027-01-02, #638) Vorlagen mit Barcode: `shelf_barcode` «Regal mit Barcode» 76 × 25 mm (auch für die Seiten einer Kiste) und `slot_barcode` «Fach mit Barcode» 76 × 15 mm (ohne Zeile mit dem Lagerort, sonst wird der Name zu klein), beide Version 1. Kisten bekommen als Vorschlag 2 × Kiste und 2 × Regal mit Barcode, das sind zwei Positionen mit demselben Code. Vorgeschlagen wird nur, was der Etikettenservice als Produkt mit Preis anbietet; ohne Produkt bleibt alles wie vorher. Bestehende Vorlagen, Versionen und Bestellungen sind unverändert.
- `GEPLANT`: Die aufgedruckte Menge ist eine Momentaufnahme. Führend bleibt der Bestand in eMatChef.
- `GEPLANT`: Gewollte Kopien sind erlaubt, ungewollte Doppel durch Doppelklick oder Wiederholung nicht. Wird ein Code widerrufen, müssen alle Kopien ersetzt werden.
- `GEPLANT` (mit RFID): Höchstens ein RFID-Träger pro Objekt, weitere Etiketten sind reine QR-Etiketten.

- `ENTSCHIEDEN` (Entscheid PO, 2026-12-30): Matwarte bestellen beschriftete Etiketten für das ganze Lager oder einen Teil davon.
- `GEPLANT`: Auswahl nach Lagerort, Regal, Kategorie oder einzeln, mit Filter «noch ohne Etikett». eMatChef schlägt je Art eine Vorlage und Anzahl vor (Kiste, Regal, Gerät, Kleinmaterial), änderbar für alle oder einzeln. Vor dem Bestellen stehen Anzahl Etiketten, Preis und Vorschau.
- `ENTSCHIEDEN` (Entscheid PO, 2026-12-30): Beim Erstellen von Material fragt eMatChef, welches Etikett man möchte.
- `GEPLANT`: Zur Wahl stehen «Vorgedrucktes Etikett scannen», «Selbst drucken» (Druckkorb), «Beschriftet bestellen» (Etiketten-Warenkorb) und «Kein Etikett», dazu Vorlage und Anzahl. Die letzte Wahl ist vorausgefüllt. Bei Lebensmitteln ist «Kein Etikett» vorgewählt.
- `ENTSCHIEDEN` (Entscheid PO, 2026-12-30): Selbst gedruckte Etiketten lassen sich durch bestellte ersetzen.
- `GEPLANT`: Beschriftete Ersatzetiketten tragen denselben Code wie das selbst gedruckte: überkleben genügt, beide funktionieren. Mit einem Vorratsetikett leitet der alte Code auf den neuen weiter (3.3). eMatChef merkt sich pro Objekt die Herkunft des Etiketts (keines, selbst gedruckt, bestellt, geliefert); danach lässt sich filtern, zum Beispiel «selbst gedruckt».
- `GEPLANT`: Der Etiketten-Warenkorb sammelt pro Department. So wird erst bestellt, wenn man alles beisammen hat, und der Versand fällt einmal an.

Die Stile und Kopien im eigenen Druckkorb eines Departments gehören zum Druckkonzept (Issues #581, #583). Der Etikettenservice nutzt dieselben Vorlagen.

## 4. Datenmodell: Public-Code-Speicher / Nummernvorrat

### 4.0 Befund am Code (develop, 2026-12-29)

| Stelle | Folge für die Umsetzung |
| --- | --- |
| `PublicCode::getEntityType()` und `getEntityId()` geben immer einen Text zurück. Leser: `QrResolver`, `PublicCodeService`, `PublicFoundItemContactService`, `GrossanlassOfferService`. | Mit `reserved` werden beide Felder leer. Der Resolver muss `reserved` vor dem Lesen des Ziels abfangen. |
| `QrResolver` behandelt jeden Status ausser `active` als «nicht mehr aktiv». | Eigene Antwort für `reserved`, ohne Department-Name für Aussenstehende. |
| `MaterialController::create` speichert in mehreren Schritten ohne gemeinsame Transaktion und kann nach dem Speichern des Artikels noch mit 400 abbrechen. | Mit einem vorgedruckten Code muss das ganze Anlegen in eine Transaktion, sonst bleibt bei einem Fehler ein Artikel ohne Charge zurück. |
| `ensureBatchPublicCode()` erzeugt beim Anlegen einer Charge immer einen neuen Code. | Der gescannte Code muss vorher gebunden sein; dann liefert die Funktion ihn zurück und erzeugt keinen zweiten. |
| Serialisiertes Material hat Codes nur pro Seriennummer. | Pro Seriennummer ein Etikett, siehe 3.3. |
| Der GA nutzt `material.manage` für fast alle Rollen und legt Chargen über eigene Wege an. | Zuerst nur Departments. Der Grossanlass folgt nach Issue #382. |


### 4.1 PublicCode erweitern

`GEPLANT`: Den vorhandenen Status um `reserved` ergänzen. Kein zweites unabhängiges Code-Register. Bestehende Datensätze behalten exakt ihre Codes und URLs.

| Feld | Regel |
| --- | --- |
| public_code | 18 Zeichen unverändert, unique über alle Departments und alle Status |
| status | reserved / active / inactive / revoked |
| department_id | Ziel-Department, auch bei Reservierung verpflichtend |
| entity_type / entity_id | Bei reserved ungesetzt; bei active beide vorhanden |
| block_id | Neue optionale Referenz auf den Herkunftsblock |
| reserved_at / assigned_at / assigned_by_user_id | Nachvollziehbare Zuordnung; im Audit-Verlauf bei Bedarf ergänzt |
| redirect_to_code, scan_count etc. | Bestehende Lebenszykluslogik erhalten |

Migration: nullable Entity-Referenzen für reservierte Codes ermöglichen, PHP-Typen und Getter auf Nullfähigkeit umstellen; Alternativen zum Nullable-Modell nur nach Codeprüfung. DB-Checks für reserved ohne Ziel und active mit Ziel; bestehender Teil-Unique-Index über aktive Entity/Department bleibt erhalten. Keine Änderung an globaler Unique-Constraint und keine Übernahme von frei eingegebenen, nicht registrierten Codes. Repositories, Seeds, Resolver, Druckkorb und alle bestehenden Aufrufer auf nullable-Felder absichern. Keine nachträgliche Neugenerierung bestehender Codes.

### 4.2 PublicCodeBlock (Vorschlag)

Ein Block ist eine organisatorische Serie zufällig generierter Codes, **kein** fortlaufender Nummernbereich und auch kein gemeinsamer Prefix im Public Code.

- id nach Entity-ID-Register
- department_id; optionale order_line_id
- Bezeichnung, Herkunft, Anzahl ursprünglich reservierter Codes
- Etikettenprofil mit Version, geplante Menge
- erstellt durch / am; Audit-Historie
- Codes über block_id abfragen; verfügbare/aktive/gesperrte Mengen aus dem Register ableiten.

Die ursprüngliche Sollmenge bleibt sichtbar; Ersatzcodes werden als zusätzliche Produktion protokolliert. Ein Department kann mehrere Blöcke mit verschiedenen Etikettentypen besitzen.

### 4.3 Status getrennt führen

| Ebene | Status (Entwurf) |
| --- | --- |
| Bestellung | draft, submitted, confirmed, in_production, ready_to_ship, shipped, delivered, cancelled |
| Public Code | reserved, active, inactive, revoked |
| Druckjob | queued, claimed, processing, completed, failed, needs_reconciliation, cancelled |
| Einzelnes Etikett | allocated, queued, submitted_to_printer, verified, spoiled, uncertain, shipped; Zustand und Ereignisse ggf. getrennt |
| Zuordnungsvorrat | Für das Department freigegeben, Code reserved, Etikett nutzbar (bei Versand ggf. geliefert oder anderweitig freigegeben) |

Der Druckstatus ändert den fachlichen Code nicht automatisch auf active. Druckerfolg ist kein Materialeingang. Druckjob-Status und Lebenszyklus des Codes sind verschiedene Dinge.

### 4.4 Invarianten und Parallelität

- Server reserviert alle Codes transaktional über PublicCodeFormat; DB-Unique-Constraint ist letzte Instanz gegen Kollisionen.
- Code-Zuordnung atomar mit Sperre (z. B. SELECT FOR UPDATE) oder bedingtem Update WHERE status = reserved, plus aktiver Entity-Unique-Constraint.
- Gleichzeitiger Scan durch zwei berechtigte Benutzer: höchstens einer darf den Code aktivieren; zweiter erhält verständlichen Konflikt (409).
- Wiederholter Request mit gleicher Idempotency-ID führt nicht zu doppelter Charge, Bestellung oder Belegung.
- Reine Lese-/Validierungsanfrage verbraucht den Code nicht.
- Department-Wechsel/Blocktransfer im MVP nicht zulassen. Bei späterer Übertragung ausdrücklich geregelte Rechte und Audit; niemals neue Objektzuordnung eines früher aktiven Codes.
- Nachdruck eines beschädigten Etiketts für dasselbe Objekt nur kontrolliert, bei vorhandenem zerstörtem Original. Bei verlorenem/fremd verwendbarem Etikett: revoke und neuer Code. Ungewisse Druckergebnisse ebenfalls nicht blind nochmals physisch herstellen.
- Deaktivierte oder widerrufene Codes bleiben dauerhaft reserviert und werden nie einem neuen Objekt zugewiesen.

## 5. Etiketten und Träger

### 5.1 Grundanforderungen

- QR-Adresse: `https://qr.ematchef.ch/{CODE}` (18 Zeichen ohne Bindestrich; Klartext darunter im Format XXXXXXXXX-XXXXXXXXX).
- QR-Fehlerkorrekturstufe H wie im bestehenden System. Ausreichend grosse Module, vier Module Ruhezone rundum, keine Logos im QR. Scanbarkeit aus der tatsächlichen Etikettengrösse testen, nicht bloss eine verkleinerte Grafik drucken.
- `IMPLEMENTIERT` (2027-01-02, #638) Barcode Code 128 als zweite Kennzeichnung neben dem QR: nur der rohe Code, gleiche Regeln wie im Dokument 14. Die Kamera-App des Handys öffnet ihn nicht, der Scanner in eMatChef liest ihn.
- QR-Code mindestens etwa 20 mm gross (gleiche Grenze wie im Layouteditor, Dokument 14). Auf 50 × 25 mm ist das knapp; der Testdruck entscheidet.
- Generischer Aufdruck: eMatChef, QR, Public Code in lesbarem Klartext, optional neutrales RFID-Symbol. Objekttyp/-name auf Vorratsetiketten weglassen; typbezogen nur bei bekanntem Ziel. Keine personenbezogenen Daten, keine vertrauliche interne ID.
- Auftrags-/Rollenkennzeichnung separat auf Verpackung, nicht Bestandteil des Public Codes.
- Thermotransfer mit Reinharzfarbband und passender bedruckbarer Polyester-/Kunststoffoberfläche. Kein Thermodirekt-/Papieretikett für Dauerkennzeichnung; Wachsfarbband nicht Standard.
- Prüfen: Klebstoff, Untergrund, Temperatur, UV, Wasser, Reinigungsmittel, Abrieb, Biegung und tatsächliche Leserate. Reinharz schützt den Aufdruck, garantiert weder unzerstörbaren Druck noch dauerhaftes Kleben.
- Für raue Textilien, Rundrohre, Zeltplanen oder stark beanspruchte Teile ggf. angenähte, befestigte oder speziell robuste Tags statt Universalaufkleber.

### 5.2 Mögliches Sortiment

Zebra EMEA RFID Supplies Catalogue, Januar 2026 (bereitgestellter Katalog); Artikel sind **Musterkandidaten**, keine freigegebene Einkaufsliste. Rollenmass, Etikettenpitch, Farbband, Medienbreite und Druckauflösung (dpi) am konkreten Drucker prüfen; mehrere Formate erst nach erfolgreichem Test.

| Profil | Muster / Kandidat | Grösse | Verwendung |
| --- | --- | --- | --- |
| QR Polyester | Z-Ultimate oder gleichwertige Thermotransfer-Polyesteretiketten ohne RFID | ca. 50 × 25 oder 76 × 25 mm | Günstiger Einstieg; Holz, Kunststoff, glatte Flächen |
| RFID Soft, klein | BT781, TT Gloss White Polyester, ZIPRT3016946 (Industrie), 128 Bit EPC, 5'000/Rolle, Farbband 05095BK06045 | 44 × 19 mm | Kleine nichtmetallische Teile; QR-H-Lesbarkeit kritisch testen |
| RFID Soft, Standard | BT573 PolyPro 3000T, ZIPRT3017401 (Industrie), 96 Bit EPC, 4'500/Rolle, Farbband 05095BK08345 | 76 × 25 mm | Allgemeine Kunststoffbehälter/Material; PP-Oberfläche auf Lebensdauer testen |
| RFID Soft, PET Alternative | BT573 Z-Ultimate 2500T, ZIPRD3017407, 96 Bit EPC, 1'000/Rolle, Farbband 05095BK08330 | 76 × 25 mm | Polyester, Desktop-Rollenkonfiguration; ZT411-Medienkompatibilität vor Bestellung bestätigen |
| RFID On-Metal, kompakt | Silverline Micro II ETSI 10026763 (128 Bit EPC, 600/Rolle, Farbband 05095BK06045) | 45 × 13 mm | Enge Metallflächen; für vollständigen QR mit Klartext evtl. zu klein; Pitch/Orientierung prüfen |
| RFID On-Metal, Standard | Silverline Blade II ETSI 10026767 (128 Bit EPC, 400/Rolle, Farbband 05095BK08345) | 60 × 25 mm | Werkzeuge, Metallkisten, Maschinen – bevorzugter Musterkandidat |
| RFID On-Metal, gross | Silverline Classic II ETSI 10026769 (128 Bit EPC, 250/Rolle, Farbband 05095BK11045) | 100 × 40 mm | Grössere metallische Gegenstände und Behälter |
| RFID Hard Tag | Confidex Micro Power, Ironside Slim oder Steelwave Classic; jeweils passende ETSI-Ausführung und aktuelle Datenblätter anfragen | modellabhängig | Mechanisch stark beanspruchte Gegenstände, Gestänge und Maschinen; separat beschriften/codieren |
| RFID Textil | Spezifische UHF-Textil-/Laundry-Tags, Auswahl offen | modellabhängig | Kleidung, Stoffe, Textilien; spätere Erweiterung |

Die genannten RFID-Inlays werden im Thermotransferdruck bedruckt. Das Farbband Zebra 5095 Resin ist ein Kandidat für synthetische Oberflächen (aus den empfohlenen Katalognummern), Breite/Länge zum Drucker und Material passend wählen. Industrielle Rollen bevorzugt (76-mm-Kern, passende Rollendurchmesser). Für kleinere Etiketten Grenzwerte des Druckers beachten. Hard Tags **nicht** durch den Zebra-Drucker führen. Hard Tags benötigen eine separate RFID-Schreibstation plus robustes aufgebrachtes QR-Etikett bzw. laserbeschriftbare Fläche, passend zum Gehäuse.

### 5.3 RFID-EPC

`GEPLANT`: UHF/RAIN RFID, EPC Class 1 Gen 2 / ISO 18000-63 (auch 18000-6C bezeichnet), EU/ETSI-Variante für Schweizer Anwendung; konkrete Funkzulassung und Frequenzeinstellung vor Inbetriebnahme klären.

Das 18-stellige Public-Code-Alphabet hat 30 mögliche Zeichen. Eine direkte 5-Bit-Darstellung braucht 90 Bit, somit wäre ein kompakter 96-Bit-EPC technisch möglich. **Dies ist noch kein verabschiedetes EPC-Format.** Die übrigen sechs Bit allein garantieren keinen gültigen GS1-Namespace und keine Eindeutigkeit gegenüber Fremdsystemen.

Vorschlag für den Pilot: einen stabilen, versionierten, global eindeutigen EPC je selbst produziertem RFID-Etikett vergeben und im Backend mit dem reservierten Public Code verknüpfen; alternativ nach Standard-/Namespace-Klärung ein reversibles, kompaktes Format implementieren. Das Register `PublicCode` bleibt in jedem Fall fachlich führend. Kein eigenes Material-ID-System.

Für bereits vorcodierte/Fremd-Tags und Ersatz-/Hard Tags ist eine optionale Trägerzuordnung (`public_code_carrier`, public_code_id, medium, epc_hex, optional tid_hex, encoding_version, status) sinnvoll. Unique Index auf normalisiertem EPC aktiver/eindeutig verwendeter Träger; fremde EPCs dürfen nie automatisch Objekten zugeordnet werden. Entscheiden, ob ein EPC deterministisch abgeleitet oder separat gespeichert wird, bevor echte RFID-Serien produziert werden. TID dient ggf. als physischer Prüfhinweis, nicht als öffentliche URL oder Authentifizierung.

- EPC hexadezimal normalisieren; Länge, Prefix/Encoding-Version, Namespace und Zuordnung eindeutig prüfen.
- QR und UHF müssen bei der Endkontrolle exakt denselben Public Code auflösen.
- Keine Personendaten in den RFID-Speicher. RFID ist keine Zugangskontrolle und grundsätzlich kopierbar.
- Reader liefert je Lesung EPC, ggf. TID/RSSI und Zeit. Ein Mehrfachlesevorgang erzeugt höchstens einen Treffer pro eindeutig identifizierter Charge/Einheit und Erfassungskontext; Mengenbuchung weiterhin bewusst im Fachprozess.

## 6. Druckarchitektur und Geräte

### 6.1 Zielarchitektur

```text
eMatChef Vue (Department / Zentralverwaltung)
        |
        | HTTPS REST über den bestehenden apiClient (Axios)
        v
Symfony API + PostgreSQL
  PublicCode / Code-Blöcke / Bestellungen
  zentraler Druckkorb / Job- und Einzelstatus
  versionierte Etikettenprofile / PDF-Generator / ZPL-Renderer
        ^
        | HTTPS, nur ausgehende Verbindung vom lokalen Agent
        v
eMatChef Device Agent (zentrale Windows-/Linux-Druckstation)
        |
        +-- Windows-/CUPS-Druckweg (PDF / Treiber)
        +-- Zebra ZPL über RAW/LAN, ggf. USB
        +-- später separater UHF-Schreibdienst für Hard Tags
        v
Zebra ZT411 RFID On-Metal
```

Der Browser erhält keinen direkten, privilegierten Zugriff auf den USB-/Netzwerkdrucker. `window.print()` und PDF-Download bleiben als manuelle Alternativen erhalten. Zentrale Druckproduktion beginnt mit einem PDF in Etikettengrösse über den Treiber des Herstellers, wie im Dokument 14 entschieden; ZPL kommt erst mit P5/P6; volle Agent-Automatisierung ist keine Voraussetzung für die ersten QR-Etiketten.

### 6.2 Druckstation

| Hardware | Zweck / Kandidat |
| --- | --- |
| Stufe 1: Zebra ZT411, 300 dpi, ohne RFID (Kandidat ZT41143-T0E0000Z) | QR-Etiketten und grosse Klartextbeschriftungen im Thermotransferdruck. Vor dem Kauf Druckkopf, Gewährleistung, Modellnummer und Anschlüsse prüfen. |
| Stufe 2, nur bei Bedarf: Zebra ZT411 RFID On-Metal, 300 dpi (Kandidat ZT41143-T5E00C0Z) | Zentraler Industrie-Thermotransferdruck und UHF-Encoder; On-Metal-Ausführung für dickere passende Medien bis 1,5 mm laut Hersteller. Vor Kauf Medienprofile, tatsächliche SKU und Auflösung schriftlich bestätigen. |
| Windows-PC oder Linux-Station | Vorhandene Hardware möglich; Agent als Dienst, lokale Warteschlange und Statusanzeige. |
| USB oder LAN | LAN/RAW ZPL (typisch TCP 9100) nur im vertrauenswürdigen lokalen Netz; kein öffentlich erreichbarer Drucker. Statuskanal und Rücklesen vor Abnahme testen. |
| Zebra 5095 Resin | Kandidat je konkreter Medien-/Bandkombination; geeignete Testrollen vor Serienproduktion. |
| Separater UHF-Reader/Writer | Hard Tags kodieren und EPC verifizieren. Anforderung: geringe, definierte Lese-/Schreibreichweite für genau einen zu beschreibenden Tag. |

ZPL statt normalem Druckdialog für RFID. Vor jedem Profil Drucker-Medienkalibrierung, Label Pitch, RFID-Position, Schreib-/Leseleistung, Dunkelheit und Geschwindigkeit ermitteln. PDF für A4-/Standarddruck, Zebra-Renderer für Rollen/RFID; **keine separaten Identifikationsgeneratoren**.

### 6.3 Druckjob-Ausführung und Fehlerbehandlung

- Druckkorb um expliziten Zieltyp «reservierter Public Code» erweitern oder gemeinsame Druckquelle abstrahieren. Heute sind in `PrintTaskItem` entity_type/entity_id Pflicht und es gibt einen Pending-Unique-Index. Ein Blanko-Code darf nicht über ein erfundenes Materialobjekt modelliert werden. Migration/Index so gestalten, dass ein reservierter Code nicht mehrfach versehentlich im aktiven Druckkorb landet.
- Job enthält unveränderliche Momentaufnahme: Profilversion, Zielstation, Reihenfolge, Code, QR-URL, optional EPC, Template-/Rendering-Version, Versuch-ID. Agent erzeugt keine eigenen IDs.
- Agent beansprucht Jobs mit zeitlich begrenztem Lease; Heartbeat; Job-/Item-Ergebnisse idempotent zurückmelden; Fortschritt und Fehler je Etikett.
- RFID-Job schreibt EPC, liest ihn zurück und vergleicht den Sollwert. Fehleretikett physisch aussortieren (VOID, sofern unterstützt); Drucker- und Statusmeldungen/Readback testen. QR mit Stichprobe oder Scanner verifizieren; vollständige QR/EPC-Gleichheitsprüfung für RFID-Pilot erwünscht.
- Netzwerkquittung oder Print-Spooler-Status allein ist kein Beweis für ein physisch korrektes Etikett. Bei Verbindungsabbruch nach Submit: `needs_reconciliation`, keine blinde Wiederholung. Mitarbeiter gleicht Rolle/Quittung/Rücklesung ab, sperrt unklare oder verlorene Codes, reserviert Ersatzcodes für eindeutig aussortierte Etiketten.
- Seriendruck immer in sinnvollen Teiljobs mit Zuordnung jedes einzelnen Codes. Beim Beispiel von 100 bestellten Etiketten müssen am Ende genau 100 nutzbare, unterschiedliche Etiketten für das Department vorliegen, unabhängig vom Ausschuss.
- Agent nur für freigegebene Drucker/Medienprofile; widerrufbare Gerätezugangsdaten, TLS, keine vertraulichen Daten im Log, lokale Rechte/Allowlist, keine beliebigen Druckerbefehle aus ungeprüfter Nutzereingabe. Browser-REST ausschliesslich via apiClient (Axios); Agent als separater HTTPS-Client mit eigener Geräteauthentifizierung.
- Gerätetyp/Capabilities (PDF, ZPL, RFID-Encode, RFID-Read) an bestehender Gerätearchitektur orientieren. Bestehende Lager-PIN/Infoscreen-Cookies nicht als Agent-Admin-Token wiederverwenden.
- Eigene Druckstationen von Departments optional nach zentralem Pilot; strikt auf zugewiesene Departments und Jobs begrenzen. Zentrale Produktion hat explizite Produktionsrechte und erhält nicht automatisch allgemeine Material-Verwaltungsrechte.

## 7. Smartphone und RFID-Leser

UHF-RFID ist für Inventur und mehrere Tags in einer Erfassung geeigneter als NFC. Ein iPhone oder Android-Smartphone kann normale UHF-Tags nicht mit seinem eingebauten NFC-Leser auslesen. QR bleibt ohne spezielle Hardware auf allen üblichen Kamerageräten nutzbar; NFC/Dual-Frequency sind ausserhalb des MVP.

| Gerät | Schnittstelle | Eignung / Stand |
| --- | --- | --- |
| TUND Smart Adapter (TSA) | USB-C, HID oder API-Modus | Erster Testkandidat, typische Reichweite 10–20 cm, 50 × 28 × 9 mm, EU 865,7–867,5 MHz; Android/Windows/Linux klar unterstützt. iPhone USB-HID nicht ausdrücklich bestätigt: vor Kauf testen/anfragen. |
| Promag MU400H-30 | USB-C, HID | Android-Kandidat; 865–868 MHz, EPC Gen2; Preis/Verfügbarkeit anfragen. MU400C-30 ist Virtual COM, nicht die bevorzugte Wedge-Variante. |
| CAEN qIDmini R1170IEHIDP | Bluetooth-HID | iOS/Android laut Hersteller-HD-Dokumentation; ETSI-HID-Modell (nicht Apple-Profil ohne HID). Aktuelle Verfügbarkeit und Preis anfragen. |
| TSL 1128 | Bluetooth-HID / weitere Modi | Professioneller Handreader für iOS/Android/Windows; Reichweite und Preis mit Lieferant klären. |
| Zebra RFD40 (passende Premium-/BT-Ausführung) | Bluetooth/SDK, je Modell | Später für umfangreiche Inventur; konkrete Smartphone-/HID-Kompatibilität abklären. |

HID-Leser sendet den EPC wie eine externe Tastatur. Für den Pilot sind keine native App und keine direkte USB-API im Browser nötig, sofern Betriebssystem/Browser die Tastatureingabe annehmen und die Konfiguration passt. Leser auf vollständiges Hex-EPC und eindeutige Terminierung (z. B. Enter) einstellen. Scanner-Modul um expliziten Eingabemodus/Prefix für RFID erweitern; keine Verwechslung mit einem normalen 18-stelligen Public Code oder EAN. RFID-Scan erhält getrennten Typ `rfid_epc`; Backend löst auf canonical public_code auf, dann gemeinsamer Resolver. Für hochfrequente Inventur später Batch-API, Deduplizierung, Fokus-/Timing-Tests und ggf. SDK statt Keyboard-Wedge. QR-Fallback bleibt stets sichtbar.

## 8. REST-API und UI (Vorschlag, keine festgelegten Routennamen)

Die vorhandenen Namenskonventionen, DTOs, Fehlerformate und Permission-Checker zuerst prüfen. Alle Vue-Aufrufe ausschliesslich über `apiClient` (Axios), nicht direkt mit fetch oder separatem HTTP-Client.

| Methode / Route (Beispiel) | Zweck |
| --- | --- |
| GET /api/departments/{deptId}/public-code-blocks | Blockübersicht und verfügbare Mengen |
| POST /api/departments/{deptId}/public-code-blocks | Berechtigte Reservierung, zentral bzw. eigenes Department gemäss Rolle |
| GET /api/departments/{deptId}/public-code-blocks/{blockId} | Blockdetail, Etikettenhistorie, berechtigte Codes |
| GET /api/qr/{code} | Bestehende zentrale Auflösung, ergänzt um reserved und passende UI-Hinweise |
| POST /api/departments/{deptId}/public-codes/{code}/validate | Nur Prüfung, keine Belegung |
| POST bestehender Material-/Chargen-Erstellungsendpunkt | Optional reserved_public_code im DTO, atomare Aktivierung mit Anlage |
| POST /api/departments/{deptId}/public-codes/{code}/assign | Berechtigte explizite Zuordnung vorhandenen Objekts (bei vorhandenem Code nur nach Rückfrage, siehe 3.3) |
| GET /api/departments/{deptId}/label-orders | Eigene Bestellübersicht |
| POST /api/departments/{deptId}/label-orders | Bestellung mit Menge/Profil/Versandadresse, Preis-Snapshot serverseitig |
| POST /api/label-orders/{orderId}/confirm | Produktionsfreigabe durch zentrale Rolle, Reservierung/Jobs idempotent |
| POST /api/label-orders/{orderId}/ship | Versanddaten / Status, Berechtigung und Produktionsprüfung |
| POST /api/device/print-jobs/claim | Gerät holt zulässigen Job mit Lease |
| POST /api/device/print-jobs/{jobId}/results | Einzelresultate, Status, Prüfrückmeldung |
| POST /api/departments/{deptId}/rfid/resolve | EPC-Liste auf canonical Public Codes und bestehende Zielobjekte auflösen; später Batch-Endpunkt |

### UI-Orte

- Department: Bereich «eMatChef» auf `shop.ematchef.ch` (angemeldet) (Vorrat, Bestellen, Stand der Bestellung, verfügbare und gesperrte Etiketten), siehe 3.5.
- MaterialCreateWizard / BatchModal sowie relevanter GA-Wareneingang: QR scannen oder Code manuell eingeben, Verfügbarkeitsprüfung und Zuordnung mit expliziter Bestätigung. Bestehender Code-Generator bleibt Standard für Benutzer ohne vorgedruckte Etiketten; optional Department-Standard konfigurierbar.
- Zentrale Administration: Bestellliste, Profilkatalog, Druckproduktion, Fehler-/Ausschussbearbeitung, Packliste, Versand und Kostenübersicht.
- Bestehende Geräte-/Lager-Oberfläche: generisches RFID-Scannen mit vorhandenem Scan-Modul; später Inventur, Packen, Retour.
- Vuetify und bestehende UI-Komponenten, i18n-Schlüssel über vorhandenen Weblate-Workflow. Keine neuen voneinander abweichenden Scanner-Komponenten.

Rechte: eigene Department-Permissions für bestellen, Codes reservieren/zuordnen, zentrale Produktion und Versand; vorhandene Rollen-/Permission-Mechanik verwenden, Namen im Code prüfen. GA-Fachrollen erhalten nicht automatisch allgemeine Department-Rechte. Rollen und Endpunkte serverseitig durchsetzen. Audit für Bestellung, Zuordnung, Widerruf, Nachdruck, Versand und Druckfehler.

## 9. Umsetzung in Etappen

Plan ab Freigabe durch den PO; Wochen sind **grobe Entwicklungs-/Testfenster**, keine zugesagten Termine. Priorität richtet sich nach Abhängigkeiten. Hardwarelieferzeit, Lieferantenangebote und parallel verfügbare Entwickler sind offen.

| Phase | Zeitfenster ab Start | Inhalt | Ergebnis / Abnahme |
| --- | --- | --- | --- |
| P0 – Analyse und Entscheidungen | Woche 1 (1–3 Arbeitstage) | Ist-Code im Zielbranch prüfen, reservierte Codes/Constraints/Migrationsplan festlegen; Rechte, Label-Status, EPC-Entscheid dokumentieren; Lieferantenangebote/Muster anfragen. | Architekturentscheid und Testplan; keine Hardware-Anschaffung als Blocker für P1. |
| P1 – Code-Vorrat | Woche 1–2 | PublicCode reserved, Blockverwaltung, DB-Constraints, Resolver, Rechte/Audit, transaktionaler Claim; zentrale manuelle Reservierung für Department. | 100 Codes entstehen ohne Materialobjekt; kein Department kann fremde Codes benutzen; bestehende QR-Tests grün. |
| P2 – Material-Zuordnung | Woche 2–3 | ScanButton in Material/Charge-Erstellung, manuelle Eingabe, Claim mit Create-Transaktion, Scan-first, Einzelstück vs. Menge, Fehlerfeedback. | 100 Codes reserviert, 12 verschiedene Einheiten korrekt erfasst, 88 verfügbar; Abbruch/gleichzeitige Zuordnung korrekt. |
| P3 – QR-Vorratsdruck MVP | Woche 3–4 | Bestehenden Druckkorb/PDF-Generator erweitern, generisches Etikettenprofil, exportierbare Druckliste, PDF in Etikettengrösse, manuelle Produktionsfreigabe und Nachdruckregeln. | Erste 100 QR-Etiketten zentral drucken und verschiedenen Departments zuweisen/versenden; H-Scanprüfung. Bereits nutzbar ohne RFID oder Device Agent. |
| P4 – Etikettenbestellung und Versand | Woche 4–6 | Produkt-/Profilkatalog, Mengen, Bestell-/Preis-Snapshot, zentrale Freigabe, Versandadresse, Status, Lieferbestätigung, Verwaltung, Audit. Zahlung/Rechnung im MVP auf Wunsch manuell. | Department bestellt und verfolgt Serie; zentrale Administration produziert, verbucht Ausschuss, versendet und meldet Liefermenge. |
| P5 – Device Agent / Direktdruck | Woche 6–8 | Druckstation registrieren, Job-Protokoll, Lease/Heartbeat, Treiber/PDF und Zebra ZPL, pro Etikett Status, sichere Wiederherstellung. | Ein Auftrag über die Web-App an zentralen Drucker ohne Windows-Dialog; Ausfalltest belegt keine unkontrollierten Duplikate. |
| P6 – UHF-RFID-Produktion | Woche 8–10, abhängig von Hardware/P0 | EPC-Format/Mapping finalisieren, RFID schreiben/rücklesen, Medienkalibrierung, Soft/On-Metal-Muster, Qualitätskontrolle, Hard-Tag-Workflow separat testen. | QR und EPC auf demselben Etikett lösen das gleiche Ziel auf; Ausschuss und Abbrüche eindeutig nachvollziehbar. |
| P7 – RFID-Scan im Lager | Woche 10–12 | USB-C- und Bluetooth-HID-Pilot, Scanner- und Resolver-Erweiterung, Android/iOS-Test, EPC-Deduplizierung, Sammelauflösung. | Zuordnung und gezielte Inventur mit geprüften Lesern; keine Doppelzählung, QR weiterhin nutzbar. |
| P8 – Ausbau | Nach Pilot | Eigene Druckstationen pro Department, skalierte Bestellungen, automatisierte Rechnung/Zahlung, Hard Tags/weitere Träger, Inventur-/Pack-Session, RFID-Portale. | Je Funktion eigener Auftrag mit fachlicher Abnahme. |

**Empfohlene erste produktive Ausbaustufe: P1–P4 / QR-Etikettenservice.** Bedeutet: Nummernvorrat und Zuordnung sofort entwickeln, Druck zunächst manuell zentral organisieren. Agent und RFID anschliessend technisch absichern. RFID-fähiges Datenmodell und Druckprofile bereits in P0/P1 vorbereiten; noch keine ungetesteten EPCs produktiv ausgeben. RFID-Hardwaretests können parallel zur QR-Entwicklung erfolgen, sofern Angebote und Muster verfügbar sind.

### Aufteilung in Issues (P1 bis P4)

| Reihenfolge | Issue | Hängt ab von |
| --- | --- | --- |
| 1 | #573 Codes auf Vorrat für ein Department reservieren (P1) | – |
| 2 | #574 Vorgedrucktes Etikett scannen und Material erfassen (P2) | #573 |
| 3 | #575 Vorgedruckte Etiketten auf Lager-Geräten zuordnen (P2) | #574 |
| 4 | #576 Etiketten auf Vorrat als PDF drucken (P3) | #573 und #568 (Druckweg) |
| 5 | #577 Etiketten im Shop bestellen und versenden (P4) | #573 und #576 |
| 6 | #590 Etiketten mit Namen und Kistenbeschriftungen im Shop bestellen (3.6) | #577, #581 und PR #586 (Stile) |
| 7 | #594 Ein Warenkorb und ein Checkout für den ganzen Shop (3.5) | #590 |

## 10. Wirtschaftlichkeit

Kosten, Preise und Amortisation stehen bewusst nicht in diesem öffentlichen Repository.

## 11. Tests und Definition of Done

### Backend (Symfony / PHPUnit, PostgreSQL)

- [ ] Migration vorwärts auf Testdatenbank getestet; bestehende Public Codes, URLs, Redirects, Scan-Zähler und Druckkorbeinträge unverändert.
- [ ] 100 gültige, unterschiedliche Public Codes reserviert; Format/Prüfzeichen unverändert.
- [ ] Department-Scope, fremde Codes, anonym, falsche Rechte, gesperrte Geräte geprüft.
- [ ] Reservierter Code wird genau einmal gebunden; aktiver Code pro Ziel erhalten; vorab bestehender aktiver Code verhindert stille Neuzuordnung.
- [ ] Zwei gleichzeitige Claims, doppelte Bestätigung, fehlgeschlagene Materialanlage, Rollback und Wiederholung getestet.
- [ ] Ungültiger/unbekannter/inaktiver/widerrufener Code und bereits verwendetes Etikett geben passende Rückmeldung.
- [ ] Druckkorb unterstützt reservierte Codes ohne Dummy-Entitäten; PDF/Druckbild enthält korrekten Code und Genauigkeit der Menge.
- [ ] Bestellungen und Versandstatus/Preis-Snapshot bleiben nachvollziehbar; kein Codeverlust bei Storno.
- [ ] Druckjob-Claim, Gerätewiderruf, Lease-Ablauf, Status-Idempotenz, Fehler mitten im Batch und Ersatzcodes getestet.
- [ ] RFID-Mapping/Encode-Decode-Testvektoren, fremde EPCs, ungültige Eingaben, Mehrfachlesung und Batch-Scope geprüft.
- [ ] Bestehende Integrationstests, PHPStan, Migrations- und Architektur-/ID-Tests grün.

### Frontend (Vue / Vitest und E2E)

- [ ] Code-Block- und Bestellansicht, Berechtigung, korrekte Summen und Fehlerstatus.
- [ ] Material-/Chargen-Wizard nimmt QR per Kamera, HID und Handeingabe an; Code bleibt bei Formularfehler unverbraucht.
- [ ] Scan zuerst → Ziel wählen → Zuordnung explizit bestätigen. Fremde/reservierte Codes nicht in normalen Packprozess buchen.
- [ ] QR- und RFID-Ergebnis nutzen gemeinsame Auflösung und kontextabhängige Aktionen.
- [ ] i18n/Weblate, mobile Ansicht, Tastaturfokus/HID, Tablet und Desktop geprüft.
- [ ] Alle Frontend-API-Aufrufe via apiClient, Lint/Typcheck/Build/Tests grün.

### Hardware-Abnahme

- [ ] Je Etikettentyp 20–100 Muster im Pilot, reale Untergründe: Kunststoff, Holz, blankes Metall, beschichtetes Metall, Rundrohr ggf. Textil.
- [ ] QR-Lesbarkeit inkl. H-Stufe, Ruhezone, Klartext und iPhone/Android-Kameras; kleine Formate nur bei bestandenem Test.
- [ ] Abrieb, Wasser, Reinigungsmittel, UV-/Temperaturwechsel, Klebekraft; HF-/UHF-Lesereichweite am tatsächlichen Material (insbesondere Metall).
- [ ] RFID EPC korrekt schreiben, rücklesen; QR und EPC verweisen auf denselben Public Code. Fehletiketten separat markieren, abziehen, sperren und Ersatz produzieren.
- [ ] Netzunterbruch, Rolle leer, Medienwechsel, Druckkopf offen, Stromausfall; keine ungeklärten Duplikate in freigegebener Ware.
- [ ] USB-C-HID mit Galaxy S22 Plus bzw. verfügbarem Android und Bluetooth-HID mit iPhone testen, auch Browser-Eingaben und Serienlesung.
- [ ] 100 tatsächlich brauchbare verschiedene Etiketten eines Blocks verpackt, Versandmenge und verfügbarer Vorrat stimmen.
- [ ] Hard Tags separat codieren und beschriften; keine inkompatiblen Tags in Rollen-Drucker einführen.

## 12. Offen / vor Umsetzung zu bestätigen

- Konkreter Scope und Datenbankmigration von `reserved`, Produktions-/Freigabezustand, Audit-Verhalten, Transaktionsschnittstellen.
- Bestellung und Zahlungs-/Rechnungsprozess; Preis/Versand/Lieferzeit.
- Ob reservierte Etiketten zwischen Departments jemals übertragbar sein sollen (MVP nein).
- Wie bereits aktive Objekt-Codes kontrolliert ersetzt werden; Prinzip der bestehenden Lebensdauer-Verträge.
- Auswahl der 2–3 ersten Standardprofile durch reale Testdrucke; Hard Tags erst nach Muster-/Kostenprüfung.
- EPC-Namespace/Encoding-Version, ggf. GS1-Kompatibilität oder getrennte Trägerzuordnung; vor echter Auslieferung verbindlich festlegen.
- Konkreter Zebra-ZT411-On-Metal-300-dpi-SKU, Lieferantenpreise und Ribbon-Verbrauch; Auswahl separater Hard-Tag-Schreibstation.
- Device-Agent-Technik (.NET/C# als Windows-Kandidat oder portable Alternative), sichere Registrierung, Betriebs-/Update-Modell; Integrationsplan mit vorhandener Geräteverwaltung.
- iPhone-Kompatibilität USB-HID explizit bestätigen; Bluetooth-HID-Ausweichlösung; UHF-Masseninventur separat dimensionieren.
- Aufgabengrössen nach Code-Audit und verfügbaren Ressourcen schätzen; Produktionsfreigabe durch PO.

## 13. Quellen und Ablage

Repository-Referenzen (develop, bei Umsetzung aktualisieren):

- [Knowledge 02 – Public Codes und QR](https://github.com/eMatChef/eMatChef1/blob/develop/knowledge/02_core/02_Public-Codes-und-QR.md)
- [Knowledge 10 – Zentrale PDF-Erzeugung](https://github.com/eMatChef/eMatChef1/blob/develop/knowledge/02_core/10_PDF-Erzeugung.md)
- [Knowledge 12 – Geräte und Scannen](https://github.com/eMatChef/eMatChef1/blob/develop/knowledge/02_core/12_Geraete-und-Scannen.md)
- [PublicCode-Entity](https://github.com/eMatChef/eMatChef1/blob/develop/backend/src/Entity/PublicCode.php)
- [PrintTaskItem-Entity](https://github.com/eMatChef/eMatChef1/blob/develop/backend/src/Entity/PrintTaskItem.php)

Hardware-/Protokollquellen (recherchiert 2026-12-29):

- Zebra EMEA RFID Supplies Catalogue, Januar 2026, bereitgestellte Datei `rfid-supplies-zipship-catalogue-en-gb.pdf`, S. 2, 4, 7–9: Medien, Rollen, RFID-Chips, Farbbänder und Hard Tags.
- [Zebra ZT411 RFID On-Metal](https://www.zebra.com/gb/en/products/printers/industrial/on-metal-rfid-label-solution.html)
- [Zebra On-Metal Datenblatt](https://www.zebra.com/content/dam/zebra_dam/en/spec-sheets/zt400-series-rfid-spec-sheet-on-metal-tagging-solution-en-us.pdf)
- [TUND Smart Adapter](https://tund.de/en/uhf-rfid-smart-adapter/) und [CISPER Angebot](https://www.cisper.com/de/tund-smart-adapter-usb-c-rfid-reader)
- [Promag MU400](https://www.promageurope.com/products/uhf-readers-and-writers/mobile-uhf-rfid-reader-writer-mu400.htm)
- [CAEN qIDmini Technical Information Manual](https://www.caenrfid.com/en/download/r1170i-qidmini-technical-information-manual/)
- [TSL 1128](https://www.tsl.com/products/1128/)
- [Zebra RFD40](https://www.zebra.com/gb/en/products/rfid/rfid-handhelds/rfd40.html)
- [Apple Core NFC](https://developer.apple.com/documentation/corenfc/) – NFC ist nicht UHF-RFID.
