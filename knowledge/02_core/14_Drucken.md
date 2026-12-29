# 14 Drucken

Etiketten und A4-Blätter für Material, Aktivitäten, Werkstatt und Lagerorte. Stand Code 2026-12-29. Die PDF-Erzeugung selbst steht in [10](./10_PDF-Erzeugung.md), Inhalt und Adresse der QR-Codes in [02](./02_Public-Codes-und-QR.md).

## Verantwortung und Grenzen

- `ENTSCHIEDEN` (Entscheid PO, 2026-12-29) Ein Department kann einen **Etikettendrucker** einbinden und einen **normalen A4-Drucker** verwenden, um Aktivitäten und Werkstattaufträge bei Bedarf auf Papier zu drucken.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-30) Drucken nutzt den zentralen PDF-Dienst; Ansicht, Download und Druck unterscheiden sich nur im Ziel ([10](./10_PDF-Erzeugung.md)).
- Department und Grossanlass teilen dieselbe Druckinfrastruktur. Der Grossanlass baut keinen eigenen Druckpfad (`docs/grossanlass/materialfluss.md`, Abschnitt 8.2).

## Zwei Arten von Druck

| Art | Zweck | Inhalt | Stand |
| --- | --- | --- | --- |
| Etikette | aufkleben und scannen | QR, Bezeichnung, Code | `IMPLEMENTIERT` (Einschränkungen unten) |
| Blatt A4 | mitnehmen, abhaken, ablegen | Inhalt des Eintrags und QR | `ENTSCHIEDEN`, nicht gebaut |

## Ist

- `IMPLEMENTIERT` Druckerkatalog mit den Familien Brother QL, TSC und Büro A4 (`Entity/PrintDeviceModel.php`), Etikettenmedien (`PrintMedia`), Drucker des Departments (`DepartmentPrintPreset`) und Designs (`PrintLayout`). Verwaltung in den Einstellungen (`DepartmentPrintSettingsPanel.vue`) und auf der Druckseite (`TasksPrintView.vue`, Tab «Layouts»).
- `IMPLEMENTIERT` Druckdialog `PrintJobDialog.vue` (`usePrintJob`): Drucker, Design, Felder, Startzelle auf dem Bogen, Vorschau.
- `IMPLEMENTIERT` QR-Etiketten für Chargen, physische Kombos (über die verknüpfte Kiste), Aktivitäten, Werkstatt-Tickets und Lagerorte. Aktivität und Werkstatt-Ticket werden einzeln aus der Detailansicht gedruckt.
- `IMPLEMENTIERT` Der Druckkorb (`PrintTaskItem`, `PrintTaskController`) sammelt Etiketten aus allen Bereichen. Schreiben braucht `material.manage`.
- `IMPLEMENTIERT` Büro- und TSC-Drucker: Der Browser erzeugt ein PDF in Etiketten- bzw. Bogengrösse und öffnet den Druckdialog des Systems (`frontend/src/print/renderPrintLayout.ts`).
- `IMPLEMENTIERT` PDF-Export für Material- und Lager-QR in einem festen Raster 3 × 4 auf A4 (`MaterialQrPdfService`), unabhängig vom gewählten Drucker.

### Bekannte Mängel

Am Code geprüft, nicht an einem Gerät.

| Mangel | Stelle |
| --- | --- |
| Der USB-Direktdruck auf Brother QL sendet die Rasterzeilen mit falscher Byte-Reihenfolge (`67 nn 00` statt `67 00 nn`) und nicht in der festen Zeilenbreite von 90 Bytes; Angaben zu Medium und Schnitt fehlen. | `frontend/src/print/brotherQlUsb.ts` |
| Der USB-Direktdruck braucht einen Browser mit WebUSB und einen USB-Anschluss. Unter Windows kann der normale Druckertreiber den Zugriff sperren. | `frontend/src/print/printJob.ts` |
| Die Schnittlänge des Druckers für Endlosrollen kommt beim Druck nicht an; es gilt die Standardlänge des Mediums. | `PrintLayoutService::serialize` (Parameter `cutLengthMm` wird nie übergeben) |
| Ohne ein passendes Design lässt sich mit einem neuen Drucker nicht drucken. | `PrintJobDialog.vue` |
| Nach dem Drucken bleiben die Einträge im Druckkorb, bis man sie von Hand als gedruckt markiert. | `TasksPrintView.vue` |

## Entscheide zum Umbau

`ENTSCHIEDEN` (Entscheid PO, 2026-12-29), umgesetzt ist davon noch nichts.

### Druckweg

- Gedruckt wird immer über den Treiber des Herstellers: eMatChef erzeugt ein PDF in der genauen Grösse der Etikette oder des Bogens. Der USB-Direktdruck aus dem Browser fällt weg.
- **Stufe 1:** Druckdialog des Browsers. Auf dem PC braucht es nur den Treiber.
- **Stufe 2:** ein kleines eMatChef-Druckprogramm auf einem PC im Netzwerk. Es wird mit dem Department gekoppelt, holt Aufträge selbst ab und druckt ohne Dialog, auch vom Handy aus. Es druckt nur auf freigegebenen Druckern, meldet das Ergebnis zurück, lässt sich entkoppeln und braucht keinen Zugang von aussen.

### Drucker

- Pro Department ein Etikettendrucker und ein A4-Drucker als Standard. eMatChef wählt je nach Druckart den passenden vor; in Stufe 1 bestätigt man das Gerät im Druckdialog.
- Beim Anlegen wählt man zuerst die Art: **Labelprinter** oder **Tinten-/Laserdrucker**. Beim Tinten-/Laserdrucker genügen ein Name und bei Bedarf der Etikettenbogen; A4-Blätter lassen sich auch ohne angelegten Drucker drucken.
- Beim Labelprinter fragt eMatChef weiter, ob der Drucker an diesem Computer angeschlossen ist. Wenn ja, sucht es ihn über USB (nur Chrome und Edge); sonst wählt man das Modell aus der Liste. Vorschläge kommen aus dem eigenen Katalog, nicht aus dem Internet. Zuoberst stehen Brother QL-820NWB und TSC DA210.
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

## Offen

- `UNKLAR` Betriebssysteme für das Druckprogramm: nur Windows oder auch Mac und Linux.
- `UNKLAR` Anschluss des TSC DA210 (Netzwerk oder nur USB) und vorhandene Rollen, nötig für den Testdruck.
- RFID bleibt eine Idee für später, vor allem für die Inventur. Der QR-Code bleibt in jedem Fall auf der Etikette.
- Etiketten für andere Departments drucken bleibt eine Idee: `docs/future/label-fulfillment.md`.
