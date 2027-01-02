# 14 Drucken

Etiketten und A4-Blätter für Material, Aktivitäten, Werkstatt und Lagerorte. Stand Code 2026-12-30. Die PDF-Erzeugung selbst steht in [10](./10_PDF-Erzeugung.md), Inhalt und Adresse der QR-Codes in [02](./02_Public-Codes-und-QR.md).

## Verantwortung und Grenzen

- `ENTSCHIEDEN` (Entscheid PO, 2026-12-29) Ein Department kann einen **Etikettendrucker** einbinden und einen **normalen A4-Drucker** verwenden, um Aktivitäten und Werkstattaufträge bei Bedarf auf Papier zu drucken.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-30) Drucken nutzt den zentralen PDF-Dienst; Ansicht, Download und Druck unterscheiden sich nur im Ziel ([10](./10_PDF-Erzeugung.md)).
- Department und Grossanlass teilen dieselbe Druckinfrastruktur. Der Grossanlass baut keinen eigenen Druckpfad (`docs/grossanlass/materialfluss.md`, Abschnitt 8.2).

## Zwei Arten von Druck

| Art | Zweck | Inhalt | Stand |
| --- | --- | --- | --- |
| Etikette | aufkleben und scannen | QR oder Barcode, Bezeichnung, Code | `IMPLEMENTIERT` (Einschränkungen unten) |
| Blatt A4 | mitnehmen, abhaken, ablegen | Inhalt des Eintrags und QR | `IMPLEMENTIERT` für Aktivität und Werkstatt, Inhaltsliste der Kombo offen |

## Ist

- `IMPLEMENTIERT` Druckerkatalog mit den Familien Brother QL, TSC und Büro A4 (`Entity/PrintDeviceModel.php`), Etikettenmedien (`PrintMedia`), Drucker des Departments (`DepartmentPrintPreset`) und Designs (`PrintLayout`). Verwaltung in den Einstellungen (`DepartmentPrintSettingsPanel.vue`) und auf der Druckseite (`TasksPrintView.vue`, Tab «Meine Drucker»).
- `IMPLEMENTIERT` (2026-12-30) Drucker anlegen: zuerst die Art, beim Etikettendrucker danach Suche über USB (`usbPrinter.ts`, liest nur den Gerätenamen und druckt nie) oder Wahl aus der Liste. Neue Etikettendrucker bekommen ein Startlayout, jeder Drucker hat einen Testdruck, je Art gibt es einen Standard. Anlegen und Ändern prüft das Backend (`PrintCatalogService::canManageDepartment`). Test: `PrinterSetupIntegrationTest`.
- `IMPLEMENTIERT` (2026-12-30) Ein Druckweg: Der Browser erzeugt ein PDF in Etiketten- bzw. Bogengrösse und öffnet den Druckdialog des Systems (`renderPrintLayout.ts`). Den USB-Direktdruck gibt es nicht mehr.
- `IMPLEMENTIERT` (2026-12-30) Druckdialog `PrintJobDialog.vue`: Papier, Bogen oder Etikettenband als Karten, bei Endlosband die Länge, Startzelle auf dem Bogen, Vorschau wie im Druck. Ohne eigenes Design gilt ein Startlayout nur für den Auftrag.
- `IMPLEMENTIERT` (2026-12-30) Stile Kiste, Regal/Gestell, Material gross und Material klein (`labelStyles.ts`), dazu die bisherige Darstellung. Bezeichnung, Zusatzzeile, Schriftgrösse, fett und Ausrichtung gelten je Auftrag und ändern den Eintrag nicht. Die Schrift füllt das Feld (`fitText.ts`), das gilt auch für früher gespeicherte Designs. QR mit Fehlerkorrektur H und Hinweis unter 20 mm.
- `IMPLEMENTIERT` (2027-01-02, #638) Kennzeichnung je Objekt: QR-Code, Barcode oder beides (`labelPlan.ts`). Vorschlag: Kiste 2 × QR (100 × 50 mm) und 2 × Barcode (76 × 25 mm), Regal und Fach Barcode, sonst QR. Anzahl, Papier und Kennzeichnung sind änderbar, die letzte Wahl je Art merkt sich der Browser. Zwei Grössen ergeben zwei Druckschritte, «Alles in derselben Grösse» einen.
- `IMPLEMENTIERT` (2027-01-02, #638) Barcode Code 128 (`barcode.ts`, Zeichensatz B, ohne Bibliothek gezeichnet): enthält nur den rohen Code ohne Bindestrich, der QR weiterhin die Adresse. Er ist keine EAN und wird nirgends gespeichert. Strichbreite mindestens 0.25 mm und immer ganze Druckpunkte (203 dpi 2, 300 dpi 3, 600 dpi 6), Rand 10 Strichbreiten, Höhe mindestens 9 mm. Unter 65 × 15 mm gibt es keinen Barcode; auf hochkantem Papier und schmalem Endlosband liegt er quer. Test `barcode.spec.ts` liest ihn aus dem gezeichneten Bild zurück.
- `IMPLEMENTIERT` (2026-12-30) A4-Blätter Packliste (`ActivityPackListPdf`) und Auftragsblatt (`WorkshopTicketPdf`), siehe [10](./10_PDF-Erzeugung.md). Test: `PrintSheetsIntegrationTest`.
- `IMPLEMENTIERT` QR-Etiketten für Chargen, physische Kombos (über die verknüpfte Kiste), Aktivitäten, Werkstatt-Tickets und Lagerorte. Aktivität und Werkstatt-Ticket werden einzeln aus der Detailansicht gedruckt.
- `IMPLEMENTIERT` Der Druckkorb (`PrintTaskItem`, `PrintTaskController`) sammelt Etiketten aus allen Bereichen. Schreiben braucht `material.manage`. Nach dem Drucken fragt die App «Hat es geklappt?» und nimmt die Einträge erst bei Ja heraus.
- `IMPLEMENTIERT` PDF-Export für Material- und Lager-QR in einem festen Raster 3 × 4 auf A4 (`MaterialQrPdfService`), unabhängig vom gewählten Drucker.

### Bekannte Grenzen

| Grenze | Stelle |
| --- | --- |
| Ränder und Abstände der Avery-Bogen L7160, L6140, L6107 und L4716 stammen aus öffentlichen Vorlagen Dritter (L6107 von einem baugleichen Bogen abgeleitet), nicht von Avery, und sind nicht auf Papier geprüft. | `PrintSheetGeometry`, Tabelle `print_media` |
| Der Druckkorb speichert Anzahl und Kennzeichnung nicht; beim Drucken gilt wieder der Vorschlag (#581). | `PrintTaskItem` |
| Der Druckerkatalog kennt keine Auflösung. TSC gilt als 203 dpi, alles andere als 300 dpi (Büro-Drucker mit 600 dpi drucken jeden Punkt doppelt). Ein TSC mit 300 dpi bräuchte dort ein Feld. | `barcode.ts` |
| Die Formate für Regal und Fach sind nicht endgültig freigegeben, bis echte Etiketten gedruckt und gescannt sind. | #638 |
| Das eingelegte Band erkennt eMatChef nicht. Es muss im Dialog und im Druckertreiber gleich eingestellt sein. | `PrintJobDialog.vue` |
| Ab rund 500 Zeilen reicht der Speicher (128 MB) für die Packliste nicht. | `ActivityPackListPdf` |

## Entscheide zum Umbau

`ENTSCHIEDEN` (Entscheid PO, 2026-12-29). Gebaut ist, was oben unter «Ist» steht. Offen sind Sammeldruck (#581), Inhaltsliste der Kombo (#582), restlicher Layouteditor (#583) und Druckprogramm (#584).

### Druckweg

- Gedruckt wird immer über den Treiber des Herstellers: eMatChef erzeugt ein PDF in der genauen Grösse der Etikette oder des Bogens. Der USB-Direktdruck aus dem Browser fällt weg.
- **Stufe 1:** Druckdialog des Browsers. Auf dem PC braucht es nur den Treiber.
- **Stufe 2:** ein kleines eMatChef-Druckprogramm auf einem PC im Netzwerk. Es wird mit dem Department gekoppelt, holt Aufträge selbst ab und druckt ohne Dialog, auch vom Handy aus. Es druckt nur auf freigegebenen Druckern, meldet das Ergebnis zurück, lässt sich entkoppeln und braucht keinen Zugang von aussen.

### Drucker

- Pro Department ein Etikettendrucker und ein A4-Drucker als Standard. eMatChef wählt je nach Druckart den passenden vor; in Stufe 1 bestätigt man das Gerät im Druckdialog.
- Beim Anlegen wählt man zuerst die Art: **Labelprinter** oder **Tinten-/Laserdrucker**. Beim Tinten-/Laserdrucker genügen ein Name und bei Bedarf der Etikettenbogen; A4-Blätter lassen sich auch ohne angelegten Drucker drucken.
- Beim Labelprinter fragt eMatChef weiter, ob der Drucker an diesem Computer angeschlossen ist. Wenn ja, sucht es ihn über USB (nur Chrome und Edge); sonst wählt man das Modell aus der Liste. Vorschläge kommen aus dem eigenen Katalog, nicht aus dem Internet. Zuoberst stehen Brother QL-720NW und TSC DA210.
- Mit dem Drucker entstehen Startlayouts, dazu gibt es einen Testdruck.

### Etiketten im Layouteditor

- Grösse und Inhalt bestimmt der Benutzer im Layouteditor, auch eigene Masse.
- Neue Felder: Charge oder Seriennummer, Lagerort, Datum, Department, Status, freier Text, Logo.
- Schrift wächst mit dem Feld, fett und Ausrichtung sind wählbar. Pro Layout lässt sich festlegen, wofür es Standard ist. Die Vorschau zeigt einen echten Eintrag.
- Der Editor warnt, wenn der QR-Code kleiner als etwa 20 mm ist. Etiketten nutzen wie die übrigen QR-Codes Fehlerkorrektur H, mit weissem Rand.

### A4-Blätter

Fest gestaltet, nicht im Layouteditor, ohne Preise, mit QR oben rechts, über den zentralen PDF-Dienst.

| Blatt | Inhalt |
| --- | --- |
| Packliste der Aktivität | Name, Typ, Datum von/bis, Ort, verantwortliche Person, Department; Material mit Menge, Lagerort und Kästchen «gepackt» und «zurück»; Notizen, Druckdatum, Seitenzahl. Umstellbar: Sortierung nach Lagerort (Standard) oder Kategorie, Kisten und Kombos mit Teilen (Standard) oder als eine Zeile, Unterschriften an (Standard) oder aus |
| Auftragsblatt der Werkstatt | Titel, Status, Priorität, Erstelldatum; Material mit Charge oder Seriennummer, Lagerort und Menge; Schaden mit bis zu zwei Fotos; Checkliste; leere Felder für erledigte Arbeiten, Ersatzteile, Datum und Unterschrift |
| Inhaltsliste der Kombo | Name, alle Teile mit Menge, Kästchen zum Kontrollieren |

### Sammlungen und Druckkorb

- «Sammlungen drucken» heisst beides: viele Etiketten in einem Durchgang und Kombos mit Inhaltsliste.
- Mehrfachauswahl in den Listen von Material, Aktivitäten und Werkstatt, Anzahl pro Eintrag. Mehrere Blätter ergeben ein PDF. Die PDF-Exporte nutzen denselben Dialog.
- Nach dem Drucken fragt eMatChef «Hat es geklappt?» und leert bei Ja den Druckkorb.

### Rechte

| Aktion | Matwart, Departmentchef | Verantwortliche Person der Aktivität | Alle, die den Eintrag sehen |
| --- | --- | --- | --- |
| Drucker und Druckprogramm einrichten | Ja | Nein | Nein |
| Layouts gestalten | Ja | Nein | Nein |
| Etiketten drucken, Druckkorb | Ja | Nur Etikette der eigenen Aktivität | Nein |
| A4-Blätter drucken | Ja | Ja | Ja |

Die Etikette der eigenen Aktivität für die verantwortliche Person gehört zu #581.

## Offen

- `UNKLAR` Betriebssysteme für das Druckprogramm: nur Windows oder auch Mac und Linux.
- `UNKLAR` Anschluss des TSC DA210 (Netzwerk oder nur USB) und vorhandene Rollen, nötig für den Testdruck.
- RFID bleibt eine Idee für später, vor allem für die Inventur. Der QR-Code bleibt in jedem Fall auf der Etikette.
- Etiketten für andere Departments drucken bleibt eine Idee: `docs/future/label-fulfillment.md`.
