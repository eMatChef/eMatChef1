# 04 Grossanlass

Fachliches Zielbild, Umsetzungsstand und offene Punkte des Grossanlass-Departments (GA). Basis ist der Code im Arbeitsstand beim Verfassen (2026-10-25), geprüft gegen `docs/grossanlass/` (historische Quelle, Stand bis 2026-10-18). Architekturgrundlagen: [01 Architektur](../01_architecture/README.md).

## Statuslabels

Wie in [01 Architektur](../01_architecture/README.md#statuslabels): `IMPLEMENTIERT`, `ENTSCHIEDEN`, `GEPLANT`, `UNKLAR`. Ergänzende Schreibregeln für diesen Ordner (keine neuen Labels):

- Teilweise umgesetzt = zwei Zeilen: `IMPLEMENTIERT` für den vorhandenen Teil, `GEPLANT` für den fehlenden.
- UI ohne Backend wird als `IMPLEMENTIERT` mit Zusatz «(UI-Prototyp, ohne API)» geführt; fachlich gilt die Funktion damit als `GEPLANT`.
- Herkunft wird konsequent unterschieden:

| Herkunft | Kennzeichnung |
| --- | --- |
| Verhalten im Code verifiziert | `IMPLEMENTIERT` mit Code-Pfad; stammt die Regel aus einem Konzept, Zusatz «(Konzept `docs/…`)» |
| Vom Product Owner ausdrücklich bestätigt | `ENTSCHIEDEN (Entscheid PO, JJJJ-MM-TT)` |
| In `docs/` ausdrücklich als Entscheidung festgehalten («entschieden», «nicht wieder öffnen», «bewusst nicht») | `ENTSCHIEDEN (frühere Festlegung, docs/…)`; gilt, bis der PO sie ändert |
| Verbindliche Entwicklungsregel | `ENTSCHIEDEN (AGENTS.md)` |
| Historisches Konzept, nicht umgesetzt und nicht bestätigt | `GEPLANT (Konzept docs/…, nicht bestätigt)` |
| Ungeklärte Idee oder Lücke | `UNKLAR`, mit Frage an den PO |

- Jedes Moduldokument hat die Abschnitte **Zielbild**, **Fachlicher Ablauf**, **Fachliche Regeln**, **Ist**, **Tests** und **Offen**. Fachlicher Ablauf und Regeln beschreiben Rollen, Auslöser, Schritte, Ergebnisse, Übergaben, Sonderfälle und bewusste Ausschlüsse.

Pfade sind relativ zum Repository-Root.

## Phasen

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-25) Organisationsphase (Struktur, Planung, Wünsche, Aufgaben, Helfer, Beschaffung, Disposition, Vorbereitung Wareneingang) ist bis 2026-11-08 produktiv mit echten Benutzern und Daten nutzbar.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-25) Physische Materialbewegungen (Wareneingang, Packen, Ausgabe, Rücknahme) werden erst ab Herbst 2027 real genutzt; Datenmodelle und Schnittstellen müssen trotzdem konsistent bleiben.

## Wegweiser

| Nr. | Dokument | Phase | Stand der Doku |
| --- | --- | --- | --- |
| 01 | [Grundstruktur und Berechtigungen](./01_Grundstruktur-und-Berechtigungen.md) | Organisation | erstellt |
| 02 | [Planung und Fragerunden](./02_Planung-und-Fragerunden.md) | Organisation | erstellt |
| 03 | [Aufgaben, Aufträge, Bauprojekt](./03_Aufgaben-Auftraege-Bauprojekt.md) | Organisation | erstellt |
| 04 | [Helferpool und Einsatzplanung](./04_Helferpool-und-Einsatzplanung.md) | Organisation | erstellt |
| 05 | [Materialbedarf und Beschaffung](./05_Materialbedarf-und-Beschaffung.md) | Organisation | erstellt |
| 06 | [Wareneingang und Lager](./06_Wareneingang-und-Lager.md) | Vorbereitung / ab 2027 | erstellt |
| 07 | [Packen, Ausgabe, Rücknahme](./07_Packen-Ausgabe-Ruecknahme.md) | ab 2027 | erstellt |
| 08 | [Transporte und Disposition](./08_Transporte-und-Disposition.md) | Organisation | erstellt |
| 09 | [Infoscreen und Displays](./09_Infoscreen-und-Displays.md) | ab 2027 | erstellt |
| 10 | [Rückbau und Weiterverkauf](./10_Rueckbau-und-Weiterverkauf.md) | ab 2027 | erstellt |
| 11 | [Gäste, Werkstatt, Übersicht](./11_Gaeste-Werkstatt-Uebersicht.md) | gemischt | erstellt |
| 12 | [Umsetzungsstand und Plan](./12_Umsetzungsstand-und-Plan.md) (einziger Arbeitsvorrat) | – | erstellt |
| 13 | [Abschluss und Archivierung](./13_Abschluss-und-Archivierung.md) | Abschluss | erstellt |

## Code-Einstieg

| Schicht | Pfad |
| --- | --- |
| Controller | `backend/src/Controller/Grossanlass*Controller.php` (21 Dateien, Routen unter `/api/departments/{departmentId}/grossanlass/…`) |
| Services | `backend/src/Service/Grossanlass/` |
| Entities | `backend/src/Entity/DepartmentGrossanlass*.php`, `ActivityGrossanlass*.php` |
| Frontend | `frontend/src/views/grossanlass/`, `frontend/src/components/grossanlass/`, `frontend/src/api/grossanlass*.ts` |
| Tests | `backend/tests/**/Grossanlass*`, `frontend/src/**/*.spec.ts` unter den GA-Pfaden |

Abhängigkeiten gezielt über `.arch-index/` und Graphify abfragen ([06_development](../06_development/01_Codeanalyse-Indizes.md)).

## Quellen ausserhalb dieses Ordners

- `docs/grossanlass/README.md` (Gesamtspezifikation mit Ist-Abschnitt §0), `bauprojekt-ort-helfer.md`, `materialfluss.md`, `logistik-disposition.md`, `rollen-postfach-fahrten.md`, `kosten.md`, `20260823_New_concept.md`, `MVP.md`, `OFFENE-PUNKTE.md`. Abweichungen zum Code sind in den Moduldokumenten unter «Offen» vermerkt.

## Übergreifend offen

- `UNKLAR` Rollenprüfung jeder schreibenden GA-Aktion ist nur stichprobenartig belegt ([01](./01_Grundstruktur-und-Berechtigungen.md#offen)).
- `UNKLAR` `doctrine:schema:validate` scheitert laut `docs/grossanlass/OFFENE-PUNKTE.md` (Stand 2026-10-11) an einem doppelt definierten Index auf `activity_grossanlass_round_form`; nicht erneut ausgeführt.
- `docs/grossanlass/` ist an mehreren Stellen älter als der Code (z. B. Formularzwecke, Abhängigkeiten, Helferpool-Rechte); massgeblich sind die Moduldokumente hier.
