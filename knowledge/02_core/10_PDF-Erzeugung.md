# 10 Zentrale PDF-Erzeugung

Gemeinsamer Dienst für PDF-Ausgaben von Department und Grossanlass.

## Zielbild

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-30) Es gibt **einen zentralen PDF-Generator**. Er erzeugt Abschlussberichte (Kurz- und Vollform), **Zwischenstände** und **PDFs einzelner Aufträge**; Department und Grossanlass nutzen ihn gemeinsam.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-30) Auch das **Drucken** (Druckkorb, QR-Etiketten, Listen) gehört zum zentralen Dienst: gleiche Erzeugung, nur anderes Ziel (Ansicht, Download, Druck).

## Ist (Stand 2026-10-30)

### Vor der Zentralisierung (gemessen am Code)

| Dienst | Technik | Ziel / Aufrufer |
| --- | --- | --- |
| `Service/Print/MaterialQrPdfService` | Dompdf, HTML, A4 hoch, 3×4 Etiketten je Seite | Download aus dem Druckkorb (`PrintTaskController::materialQrPdf`) und aus dem Lagerstandort (`StorageQrController::exportPdf`) |
| `Service/Grossanlass/GrossanlassInquiryMaterialPdf` | Dompdf, HTML, A4 hoch (Bedarfspositionen nach Bereich ohne Stückzahl) | Anhang der Anfrage-Mails (`GrossanlassGmailAccountService`) und Download (`GrossanlassInquiryController::materialPdf`) |
| `Service/Bootstrap/DemoGrossanlassQuotePdf` | Dompdf, HTML, A4 hoch | Demo-Offerten im Seed (`DemoGrossanlassEventProcessSeedService::attachQuotePdf`) |
| `Service/Activity/ActivityJsOrderPdfService` | **pdftk** füllt ein Formular (`mikehaertl/php-pdftk`) | J+S-Bestellung (`ActivityJsOrderController::generatePdf`); bewusst kein HTML-Dienst |
| `Service/PrintCatalog/PrintLayoutService` | verwaltet hochgeladene PDF-Vorlagen für Etiketten | Etikettenlayouts (`DepartmentPrintLayoutController`); erzeugt selbst kein PDF |

- `IMPLEMENTIERT` Drei Dienste bauten je ihre eigene Dompdf-Konfiguration mit denselben Optionen (kein Fernzugriff, Schrift DejaVu Sans, A4 hoch); die Antworten der Controller setzten die Header je Controller von Hand. Der **Druckkorb** (`PrintTaskController`, `PrintTaskItem`) ist eine Warteschlange von Etiketten-Einträgen; das PDF daraus entsteht mit `MaterialQrPdfService`, das Drucken selbst ist der Browser bzw. der Etikettendrucker nach dem Download.

### Zentraler Unterbau (neu, `Service/Pdf/`)

- `IMPLEMENTIERT` (Stand 2026-10-30, ungeprüft durch PO) **`PdfRenderer`**: die eine Erzeugung für alle HTML-PDFs (Dompdf, Fernzugriff aus, DejaVu Sans, UTF-8, Papier und Ausrichtung aus **`PdfDocument`**). Die drei Dompdf-Dienste rufen ihn auf, ihr HTML und ihre Ausgabe sind unverändert; ein Test vergleicht die Ausgabe mit dem früheren Inline-Aufruf (Zeitstempel und ID ausgenommen).
- `IMPLEMENTIERT` **`PdfTarget`** (`View`, `Download`, `Print`; die Erzeugung ist für alle gleich, nur `Content-Disposition` unterscheidet sich: `inline` für Ansicht und Druck, `attachment` für den Download) und **`PdfResponseFactory`** (Antwort mit `Content-Type`, `Content-Disposition`, optional `Cache-Control: private, no-store`; `safeStem()` für Dateinamen, `headerSafeFilename()` gegen Header-Einschleusung). `PrintTaskController`, `StorageQrController` und `GrossanlassInquiryController` verwenden sie mit denselben Headern wie vorher (die Anfrage-Antwort ohne `Cache-Control`).
- `IMPLEMENTIERT` **`PdfReport`** (Schnittstelle, Tag `app.pdf_report`: `key()`, `permission()`, `build()`, `filename()`), **`PdfReportService`** (sucht den Bericht, prüft das Recht über `DepartmentPermissionChecker::can` **vor** dem Erzeugen, wirft `PdfAccessDeniedException`, liefert **`PdfResult`** mit Binärdaten, Dateiname und `asAttachment()` in der Form der Mail-Anhänge) und **`PdfPage`** (gemeinsamer Rahmen für Berichte: Kopf mit Titel, Fuss mit Erstellungsdatum und Seitenzahl, Grundstil, Maskierung `e()`). Die Rahmen-Gestaltung ist erzeugt, aber nicht im Viewer geprüft.
- Tests: `tests/Service/Pdf/PdfRendererTest.php` (4), `tests/Integration/PdfReportServiceIntegrationTest.php` (3: berechtigt, ohne Recht wird nichts gebaut, unbekannter Bericht).

## Verwendung

- `IMPLEMENTIERT` (2026-10-30) Ablage: Jede Erzeugung eines Grossanlass-Berichts legt eine neue Version an (`department_grossanlass_report_file`, Datei `documents/grossanlass-report/{Serie}/v{n}-….pdf`, Kontext `grossanlass_report`; Serie = Stand + Art bzw. Auftrag). Die letzte Version je Serie erscheint im Medienbrowser des Anlasses mit Beschriftung «Berichte › Abschluss | Zwischenstand | Aufträge». Sehen: Abschluss und Zwischenstand die Freigabestellen (mw, dc, Rollenchef lw), Aufträge die Anlassübersicht; löschen nur die Freigabestellen und nie nach der Archivierung. API `…/closure/reports` (Liste, `…/{id}/file`, DELETE), Liste mit Herunterladen/Löschen in «Abschluss». Test: `testGeneratedReportsAreStoredWithVersionsAndTheLatestIsInTheDocumentTree`.
- `IMPLEMENTIERT` (2026-10-30) Wasserzeichen zentral: `PdfDocument::watermark` (Schriftzug, null = keiner); `PdfRenderer` stempelt ihn diagonal, blass und mittig auf jede Seite. Der Zwischenstand der Berichte trägt «Zwischenstand» (Standard ja, beim Export abwählbar: `?watermark=0`, Auswahl in «Abschluss»), der Abschlussbericht nie (Entscheid PO 2026-10-30). Tests: `PdfRendererTest::testWatermarkIsStampedOnEveryPageAndOnlyWhenRequested` (braucht pdftk), `testPdfReportsOnlyForApproversAndSingleOrderForReaders`.
- `IMPLEMENTIERT` (2026-10-30) Berichte des Grossanlasses (`closure.short`, `closure.full`, `order`, Klassen in `Service/Grossanlass/Report/`, aufgerufen über `GrossanlassReportService` mit eigener GA-Rechteprüfung, siehe 04/13). Ursprünglich geplant: Abschlussbericht Kurzform und Vollform, Zwischenstand, PDF eines einzelnen Auftrags als `PdfReport` mit eigenem Recht (zum Beispiel aus `DepartmentPermission`), Dateinamen nach `PdfResponseFactory::safeStem()`.
- `GEPLANT` Gemeinsames Ziel «Drucken»: der Druckkorb und die QR-Etiketten laufen bereits über denselben `PdfRenderer`; ein eigener Berichts-Endpunkt mit `PdfTarget::Print` entsteht mit den Berichten.

## Offen

- `UNKLAR` Schrift und Seitenzahl in den Berichten (Rahmen `PdfPage` im Viewer prüfen), Wasserzeichen für Zwischenstände, Archivierung erzeugter Berichte im Dateispeicher.
- `GEPLANT` Der pdftk-Dienst der J+S-Bestellung bleibt eigenständig (Formular statt HTML).

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-30) Zwischenstände tragen standardmässig ein diagonales Wasserzeichen «Zwischenstand» auf jeder Seite; beim Export gibt es eine **Auswahl** (Wasserzeichen ja/nein). Der Abschlussbericht hat keins. Auslegung von «mit Auswahl» durch den Master; der PO bestätigt oder korrigiert.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-30) Erzeugte PDF-Berichte werden **alle im Dateispeicher abgelegt**, jeweils mit Versionen (Zwischenstand, Abschlussbericht, Einzelauftrag). Die **letzte Version** wird zusätzlich im **eigenen Dokumentenbaum** des Anlasses geführt, so wie die Dokumente sonst organisiert sind (Ist: Medienbrowser des Departments für Fotos und PDFs, `DepartmentMediaBrowserService`). `GEPLANT`
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-30) Aufbewahrung: Alte Versionen bleiben bis zur Archivierung des Anlasses; löschen dürfen nur `ga-mw` und `ga-dc`. Dokumentenbaum: Ordner «Berichte» mit Unterordnern Abschluss, Zwischenstand und Aufträge.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-30) **Dateiablage auf dem Server:** je Department bzw. Grossanlass nach dessen **ID**, darunter Unterordner für **Uploads** und für **Rapportfotos**. Ist: `var/uploads/{departmentId}/{photos|documents}/{folder}/{contextId}` (`MediaStorageService`); die Berichte liegen unter `documents`. Ob «Uploads» und «Rapportfotos» die heutigen Arten `documents` und `photos` meinen oder neue Ordner sind, bestätigt der PO. `UNKLAR`
