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
| Blatt A4 | mitnehmen, abhaken, ablegen | Inhalt des Eintrags und QR | `GEPLANT` |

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

## Geplant

Vorschlag vom 2026-12-29, vom PO noch nicht im Einzelnen bestätigt.

- `GEPLANT` **Ein Druckweg für alle Drucker:** PDF in der genauen Grösse der Etikette oder des Bogens, danach der Druckdialog des Systems. Das geht über USB und WLAN mit jedem Modell, für das ein Treiber installiert ist. Der USB-Direktdruck wird ausgeblendet.
- `GEPLANT` Je ein Standarddrucker für Etiketten und für Blätter. eMatChef wählt Drucker und Format vor; das Gerät bestätigt man im Druckdialog, weil eine Webseite es nicht vorgeben kann.
- `GEPLANT` Beim Anlegen eines Druckers entsteht ein Standarddesign, dazu ein Knopf «Testdruck».
- `GEPLANT` Blätter über den zentralen PDF-Dienst: Packliste der Aktivität, Auftragsblatt der Werkstatt, Inhaltsliste einer Kombo.
- `GEPLANT` Sammeldruck: Mehrfachauswahl in den Listen, Anzahl pro Eintrag (neue Spalte am Druckkorb), PDF-Exporte über denselben Dialog.
- `GEPLANT` Nach dem Drucken aus dem Druckkorb fragt eMatChef, ob es geklappt hat, und markiert die Einträge als gedruckt.

## Offen

- `UNKLAR` Umfang von «Sammlungen drucken»: viele Etiketten in einem Durchgang, Kombos mit Inhalt oder beides.
- `UNKLAR` Wer Blätter drucken darf. Vorschlag: wer den Eintrag sehen darf.
- `UNKLAR` Modell und Anschluss des Etikettendruckers für den Testdruck.
- Etiketten für andere Departments drucken bleibt eine Idee: `docs/future/label-fulfillment.md`.
