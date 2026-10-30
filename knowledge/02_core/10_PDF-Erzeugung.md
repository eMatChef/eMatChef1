# 10 Zentrale PDF-Erzeugung

Gemeinsamer Dienst für PDF-Ausgaben von Department und Grossanlass.

## Zielbild

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-30) Es gibt **einen zentralen PDF-Generator**. Er erzeugt Abschlussberichte (Kurz- und Vollform), **Zwischenstände** und **PDFs einzelner Aufträge**; Department und Grossanlass nutzen ihn gemeinsam.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-30) Auch das **Drucken** (Druckkorb, QR-Etiketten, Listen) gehört zum zentralen Dienst: gleiche Erzeugung, nur anderes Ziel (Ansicht, Download, Druck).

## Ist

- `IMPLEMENTIERT` Mehrere getrennte PDF-Dienste: `backend/src/Service/Grossanlass/GrossanlassInquiryMaterialPdf.php`, `backend/src/Service/Print/MaterialQrPdfService.php`, `backend/src/Service/Bootstrap/DemoGrossanlassQuotePdf.php`. Ein gemeinsamer Unterbau ist nicht belegt.

## Offen

- `GEPLANT` Gemeinsamer Dienst (Bibliothek, Vorlagen, Kopf/Fuss, Rechteprüfung je Export, Dateinamen), danach die Berichte in [04/13](../04_grossanlass/13_Abschluss-und-Archivierung.md).
