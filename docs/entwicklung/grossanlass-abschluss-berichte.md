# Grossanlass: Abschluss, PDF-Berichte und Shop-Fenster

PDF-Berichte des Grossanlasses (Abschluss, Zwischenstand, Auftrag), ihre Ablage mit Versionen und die Regel für das Shop-Zeitfenster.

::: danger TESTUMGEBUNG
Die Beispiele gelten für Entwicklung und Staging mit Testdaten.
:::

## PDF-Berichte

Alle Berichte entstehen über den zentralen PDF-Dienst der App. API unter `/api/departments/{id}/grossanlass/closure`.


| Bericht                                             | Endpunkt                                                               | Wer                                                               |
| --------------------------------------------------- | ---------------------------------------------------------------------- | ----------------------------------------------------------------- |
| Abschluss oder Zwischenstand, kurz oder vollständig | `GET /report/short` bzw. `/report/full`                                | `ga-mw`, `ga-dc`, Rollenchef von `ga-lw` (Bericht enthält Kosten) |
| Einzelner Auftrag                                   | `GET /api/departments/{id}/grossanlass/groups/{groupId}/pdf`           | wer das Auftragsbriefing sehen darf                               |
| Abgelegte Versionen                                 | `GET /reports` (optional `?group_id=`), Datei `GET /reports/{id}/file` | wie oben                                                          |


- **Zwischenstand oder Abschluss:** Ohne Angabe gilt ein Bericht als Zwischenstand, bis der Anlass archiviert ist. `?interim=0|1` überschreibt das.
- **Wasserzeichen:** Zwischenstände tragen diagonal «Zwischenstand» auf jeder Seite. Der Export kann es mit `?watermark=0` weglassen.
- **Ablage:** Jeder erzeugte Bericht wird mit Version im Dateispeicher des Anlasses abgelegt. Die neuste Version erscheint im Dokumentbaum.
- **Löschen:** Versionen löschen dürfen nur `ga-mw`, `ga-dc` und der Rollenchef von `ga-lw`, und nur bis zur Archivierung. Danach bleibt alles erhalten.

CSV-Exporte je Modul liegen unter `GET /export/{module}`.

## Shop-Zeitfenster

Ein Angebot endet nie später als das Shop-Fenster des Anlasses. Wird das Fenster in den Stammdaten verkürzt, rücken spätere Angebotsenden automatisch auf das neue Ende (`GrossanlassPlanungService`). Die Startseite des Shop-Hosts (`shop.ematchef.ch`) listet die Shops, die gerade offen sind.

## Weiterführend

Ersteinrichtung: [Grossanlass: Ersteinrichtung](./grossanlass-einrichtung.md). Fachliche Grundlage im App-Repo: `knowledge/04_grossanlass/10` (Weiterverkauf) und `13` (Abschluss).
