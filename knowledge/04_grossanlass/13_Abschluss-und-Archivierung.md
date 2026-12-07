# 13 Abschluss und Archivierung

Was nach dem Anlass mit Material, Daten, Zugängen und Kosten geschieht. Davor: Rückbau und Weiterverkauf ([10](./10_Rueckbau-und-Weiterverkauf.md)). Phase 8 des Durchgangs ([README](./README.md)).

## Zielbild

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Der Grundsatz des Ablaufs gilt: prüfen, schliessen, Bestand abgeben, Zugänge beenden, Abrechnung und Export.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Nach dem Abschluss können die **Leitung** und Personen mit der neuen Rolle **`ga-archiveviewer`** die Daten **lesen**, solange sie die Rolle haben. Schreiben ist nicht mehr möglich.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Es gibt **kein «Weiterführen»** (kein Übernehmen der Struktur in einen neuen Zyklus). Das Konzept aus `docs/grossanlass/README.md` §13 ist damit in diesem Punkt verworfen.

## Fachlicher Ablauf

1. **Prüfen:** Vor dem Archivieren muss alles erledigt sein, vor allem das Material (siehe Regeln).
2. **Restbestand abgeben:** Das Material, das dem Grossanlass noch gehört, wird der **Organisation übergeben**.
3. **Abschliessen und Archivieren:** Der Anlass wird abgeschlossen und archiviert; ab dann ist er schreibgeschützt.
4. **Zugänge beenden:** Shop schliessen, Einmalzugänge der Helfer ablaufen lassen, Mailanbindungen trennen, Infoscreens abschalten, QR-Codes der Orte und Packs auf «nicht mehr aktiv» setzen (`GEPLANT`, aus dem Vorschlag; Einzelheiten offen).
5. **Export:** Die Daten zu **Material und Aufträgen** werden **zusammengefasst als Download** bereitgestellt.

## Fachliche Regeln

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) **Jedes Material muss vor dem Archivieren weg sein.** Solange der Grossanlass noch Bestand hat, ist das Archivieren nicht möglich.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Restbestand geht an die **Organisation**; das ist ein Weg des Bewegungsbuchs mit Übergabe, kein Löschen ([02_core/07](../02_core/07_Material-Bestand-und-Chargen.md)).
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Lesen nach dem Abschluss: Leitung und eingeladene Personen für Folgeanlässe.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Es gibt einen **Export** von Material und Aufträgen als Download. Er gehört zur allgemeinen Anforderung, den aktuellen Stand jedes Moduls zu exportieren (Arbeitsvorrat Task 14).
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) **Abschliessen** müssen `ga-mw`, `ga-dc` und der **Rollenchef von `ga-lw`** gemeinsam; **alle drei** müssen den Abschluss freigeben. Der Rollenchef ist die Funktion «Gruppenchef» je Rolle (siehe [01](./01_Grundstruktur-und-Berechtigungen.md)); weitere Logistikwarte sind ohne diese Funktion.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) **Alles muss abgeschlossen sein** (Material, Leihmaterial, Verkäufe, Bestellungen, Zahlungen), sonst nur mit **Begründung**. Eine Prüfliste zeigt die offenen Punkte.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Ein abgeschlossener Anlass wird **nicht wieder geöffnet**.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Der **Export** (Material und Aufträge) enthält auch die **Kosten** und wird als **PDF** bereitgestellt.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Neue Rolle **`ga-archiveviewer`** (Archiv-Leser): Wer sie erhält, sieht den abgeschlossenen Anlass lesend, solange er die Rolle hat. Vergeben dürfen sie `sub`, `org`, der Superadmin und im GA die Rollen von `ga-mw` bis `ga-bl` sowie `ga-hv` und `ga-subhv` (nicht `ga-u`, `ga-b`, `ga-h`). Die Rolle kann schon **vor dem Abschluss** vergeben werden und **läuft nicht ab**; sie gilt, solange sie nicht entzogen wird. Ist: `IMPLEMENTIERT` (2026-10-27) im Rollenkatalog (`MembershipRoleCatalog::ARCHIVE_VIEWER`), Vergaberegeln im Katalog, in der Matrix ohne Rechte; die Leserechte nach dem Abschluss fehlen noch (B4).
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Der Abschluss gehört zum Stand **Februar 2027**, nicht zum Stand 2026-11-08.

## Ist

- `IMPLEMENTIERT` Aktivitäten haben den Status `completed` (`Activity.php`).
- `IMPLEMENTIERT` Teilarchivierungen: Bauaufträge (`group.archived_at`, Pflichtgrund, Wiederherstellen, `GrossanlassOrderArchiveService`) und Helfer (archivieren statt löschen).
- `GEPLANT (Konzept docs/grossanlass/README.md §13, nicht bestätigt)` Archivieren des Departments (`department.archived_at`). `IMPLEMENTIERT` (2026-10-27) Felder `department.archived_at`, `archived_by_user_id` und `archive_reason` (Entity `Department::archive()`); der Ablauf (Prüfliste, Freigabe, Schreibschutz) fehlt noch.
- `IMPLEMENTIERT` (2026-10-29) Abschluss (`GrossanlassClosureService`, `…/grossanlass/closure`, Seite «Abschluss» unter `ga/closure`): Prüfliste (Material des Anlasses vorhanden, Leihmaterial vor Ort, offene Bestellungen, offene Einsätze), Freigabe durch `ga-mw`, `ga-dc` und den Rollenchef von `ga-lw` (`department_grossanlass_closure_approval`), Restbestand an die Organisation (neue Bewegung `handed_to_organisation`), Archivieren (nur mit allen drei Freigaben, offene Punkte nur mit Begründung in `department.archive_reason`), Zugänge beenden (Helferlinks, Fremdtool-Schlüssel, Postfächer). Schreibschutz im Request (`GrossanlassArchiveGateSubscriber`): nach dem Abschluss nur Lesen, und zwar für `mw`, `cmw`, `dc`, `lw`, `clw`, `hv`, `subhv` und `ga-archiveviewer`. Test: `GrossanlassSetupIntegrationTest::testClosureNeeds…`.
- `IMPLEMENTIERT` (2026-10-29) Export des aktuellen Stands als CSV je Modul (`GET …/closure/export/{material|tasks|procurement|wishes|costs|movements|places|tours|inquiries|helpers}`, `GrossanlassExportService`, Semikolon, UTF-8 mit BOM, Formelzellen entschärft; Helfer nur mit Helferpool-Recht, Firmenkontakte nur mit dem Kontaktrecht `mw`/`cmw`/`komm`/`spon`/`dc`, übrige mit Anlassübersicht), Knöpfe auf der Seite «Abschluss». - `IMPLEMENTIERT` (2026-10-30, ungeprüft durch PO) PDF-Berichte auf dem zentralen Dienst (`PdfRenderer`): Abschlussbericht und Zwischenstand je als Kurzform (Kennzahlen, Kosten je Ressort, Material nach Kategorie, Aufträge und Aufgaben nach Status) und Vollform (zusätzlich alle Aufträge, alles Material, alle Kostenzeilen) über `GET …/closure/report/{short|full}?interim=0|1` (Standard: Zwischenstand, solange nicht archiviert); Recht: nur die Freigabestellen `ga-mw`, `ga-dc` und der Rollenchef von `ga-lw` (die Merkmale der Mitgliedschaft stehen nicht in der Rechte-Matrix, darum prüft `GrossanlassReportService` selbst; `permission()` der Berichte ist nur die Untergrenze). Ein einzelner Auftrag als PDF: `GET …/groups/{id}/pdf` mit dem Leserecht des Auftrags (`briefingForGroup`). Knöpfe: Seite «Abschluss» (Bericht) und im Auftrag. Klassen: `Service/Grossanlass/Report/`, `GrossanlassReportService`. Test: `GrossanlassSetupIntegrationTest::testPdfReportsOnlyForApproversAndSingleOrderForReaders`. Nachgeführt 2026-12-07: Zwischenstände tragen ein diagonales Wasserzeichen «Zwischenstand» (`?watermark=0` lässt es weg), jede erzeugte Version wird im Dateispeicher abgelegt (`DepartmentGrossanlassReportFile`, `GET …/closure/reports`, neuste Version im Dokumentbaum); Löschen nur durch die Freigabestellen und nur vor der Archivierung. Offen: Seitenzahl im Viewer prüfen.
- Alt: Der PDF-Bericht blieb aus (Frage 1).
- `IMPLEMENTIERT` (2026-10-29) Prüfpunkt «Verkäufe»: Shop-Reservierungen, die bestätigt oder noch gültig reserviert, aber nicht übergeben sind, zählen als offen (`open_sales`); beim Archivieren werden Entwurfs- und Online-Angebote des Shops beendet (der öffentliche Shop ist für archivierte Anlässe ohnehin leer).
- Nicht vorhanden: Prüfung von Zahlungen (in der Seite als «noch nicht geprüft» ausgewiesen; Zahlungsart ist offen), Ausbuchen von Leihmaterial (Bewegungen «zurück an Eigentümer» sind noch nicht buchbar), Beenden von Infoscreens und QR-Codes, Lesezugriff über eine Einladung für Folgeanlässe.

## Tests

Nicht in diesem Durchgang ausgeführt. Für die Teilarchivierung der Bauaufträge besteht `GrossanlassOrderArchiveServiceTest`.

## Offen

- `UNKLAR` Umfang des PDF-Exports im Einzelnen (Gliederung, Detailtiefe).

## Entscheide des Masters zur Umsetzung (2026-10-29)

- `ENTSCHIEDEN` (Entscheid Master, 2026-10-29) Reihenfolge nach dem gebauten Export: Prüfpunkte Verkäufe und Zahlungen, sobald Rückbau und Weiterverkauf ([10](./10_Rueckbau-und-Weiterverkauf.md)) und der Zahlungsstatus gebaut sind; Ausbuchen von Leihmaterial im Rückbau; Beenden von Shop, Infoscreens und QR-Codes; Lesezugriff für Folgeanlässe. Der PDF-Abschlussbericht wartet auf die Antwort des PO (Frage 1).
- `ENTSCHIEDEN` (Entscheid Master, 2026-10-29) Export: CSV je Modul genügt für den Stand (Semikolon, UTF-8 mit BOM); PDF nur als Abschlussbericht; weitere Module nach Bedarf (Kosten, Touren, Orte umgesetzt; Gäste offen).
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-30) Der PDF-Export gibt es in **zwei Varianten**: Kurzform (Abschlussbericht mit Kennzahlen, Kosten je Ressort, Material nach Kategorie, Aufträge nach Status) und Vollform (alle Aufträge und alles Material einzeln mit Kosten). Beide sind auch als **Zwischenstand** während des Anlasses exportierbar; zusätzlich lässt sich ein **einzelner Auftrag** als PDF ausgeben.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-30) Die PDF-Erzeugung ist ein **zentraler Dienst** (Kern, [02_core/10](../02_core/10_PDF-Erzeugung.md)), den Grossanlass und Department gemeinsam nutzen. Die heutigen Einzeldienste (`GrossanlassInquiryMaterialPdf`, `MaterialQrPdfService`, Angebots-PDF im Demo-Seed) werden darauf umgestellt, soweit sinnvoll. `GEPLANT`

