# 12 Umsetzungsstand und Plan

Einziger Arbeitsvorrat des Grossanlasses (GA). Er sammelt alle Abweichungen zwischen dem Code und den Entscheiden in `04_grossanlass/` und ordnet sie nach Termin. Stand: 2026-12-07 (nachgeführt gegen `develop` nach dem Merge des Neuaufbaus, PR #378). Allgemeine Architektur-Tasks (Neuaufbau, Karte, Materialumbau, Hilfe): [06_development/03](../06_development/03_Architektur-Arbeitsvorrat.md). Die Rechtematrix (Task 5) ist teilweise umgesetzt (Stand E2 im [Umsetzungsplan](../06_development/02_Umsetzungsplan-Neuaufbau.md#task-e2-ga-rechtematrix)): A5 und A6 (Aufträge, Aufgaben), A16 (Fahrt freigeben, Fahrausweis, Schicht Materialbüro) und die Freigabe-Bedingung aus A2 (`mw` oder `dc`).

## Termine

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-25) Gruppe **A**: Organisationsphase bis **2026-11-08**.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Gruppe **B**: bis **Februar 2027** (Infoscreen, Leitstand, Shop, Gäste, Abschluss).
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-25) Gruppe **C**: ab **Herbst 2027** (physische Bewegungen, Vorkasse).
- Gruppe **D**: später, ohne Termin (Erweiterungen).
- Stand 2026-12-07: Der Termin der Gruppe A (2026-11-08) ist vorbei. Der Neuaufbau (A0) ist seit Anfang Dezember auf `develop`; offen aus A sind die Reste von A3, A7, A10, A12, A19 und A20 (siehe Tabelle). Stand 2026-12-09: A15 abgeschlossen; aus A19 sind `doctrine:schema:validate`, Ratenbegrenzung der öffentlichen Auflösung und der Negativtest «GA-Rollen geben keine Department-Rechte» erledigt.

## Reihenfolge der Umsetzung (Vorschlag, damit keine Datei doppelt angefasst wird)

Grundsatz: Erst entscheiden, dann bauen; jede Datei wird in **einem** Durchgang geändert. Die Gruppierung folgt dem Wissen über die Module, die betroffenen Dateien sind noch nicht gemessen (Messung mit `.arch-index/` vor jedem Schritt).

1. **Schema einmal (Neuaufbau, A0; Stand 2026-10-27 umgesetzt bis auf `last_stage`, A12 und A15, siehe [Plan, Task E1](../06_development/02_Umsetzungsplan-Neuaufbau.md#task-e1-schema-ergänzung-im-ausgangsschema)):** Alle neuen Felder der Gruppe A kommen in das Ausgangsschema, solange nichts produktiv ist, damit keine Folgemigration nötig wird:
   - Konfiguration des Anlasses: Material/Logistik getrennt, Freigrenze, Freigabeperson, Werkstatt-Ort (A8);
   - Wunschzeile: Organisator (Ressort/Bereich zwingend, Person optional), `last_stage` entfällt (A7, A9);
   - Mitgliedschaft: Funktion Rollenchef, einmalig je GA-Rolle (A3);
   - Rollenkatalog: `ga-archiveviewer` (A4);
   - Anfrage/Firma: Firmenkategorien, Kontaktprotokoll (Mail/Anruf) (A12);
   - Helfer: Einmalzugang (A15);
   - Department: Archivierungs- und Abschlussfelder, damit die spätere Archivierung kein Umbau wird (B4).
   Shop-Tabellen (B3) und die Daten für C kommen später als normale Migration; das ist nach dem Produktivstart unvermeidlich.
2. **Rechtematrix (Task 5):** vor jedem Rechte-Code, damit `GrossanlassAccessRoles`, `GrossanlassAccessService` und die Gate-Prüfungen nur **einmal** angefasst werden (A1–A6, A14, A16 Rechte, A19 Prüfauftrag).
3. **Pro Modul ein Durchgang** mit Backend, Frontend, Hilfe, Tests und Dokument zusammen:
   a. Einrichtung und Stammdaten (A1, A2, A8, A5, A6),
   b. Planung, Wünsche, Aufträge (A7, A9, A14),
   c. Beschaffung (A10–A13, A20),
   d. Helferpool und Disposition (A15, A16).
4. **Hilfe und Seeds** laufen in jedem Durchgang mit (A17, A18): Eine Seite wird nur einmal geöffnet, sie bekommt ihr Hilfethema gleich mit.
5. **Dokumente:** Beim Abschluss eines Durchgangs wird das Moduldokument (Zeilen «Ist»), diese Datei (Stand und Gruppe) und der Arbeitsvorrat in **einem** Schritt nachgeführt, nicht später gesammelt.

## Stand nach Modul

| Modul | Dokument | Stand |
| --- | --- | --- |
| Anlegen, Einrichtung, Freigabe | [01](./01_Grundstruktur-und-Berechtigungen.md) | umgesetzt, Abweichungen siehe A1–A4 |
| Planung, Runden, Wünsche | [02](./02_Planung-und-Fragerunden.md) | umgesetzt, Grob/Fein entfällt |
| Aufträge, Aufgaben | [03](./03_Aufgaben-Auftraege-Bauprojekt.md) | umgesetzt, Ressourcen nur Prototyp |
| Helferpool | [04](./04_Helferpool-und-Einsatzplanung.md) | umgesetzt, ohne Selbstzugang der Helfer |
| Beschaffung, Kosten | [05](./05_Materialbedarf-und-Beschaffung.md) | umgesetzt, Umbauten siehe A8–A12 |
| Wareneingang, Lager | [06](./06_Wareneingang-und-Lager.md) | Wareneingang umgesetzt, Zustand/Engpass fehlen |
| Packen, Ausgabe, Rücknahme | [07](./07_Packen-Ausgabe-Ruecknahme.md) | Packen umgesetzt; Ausgabe Prototyp; Rücknahme umgesetzt (#510) |
| Transporte, Disposition | [08](./08_Transporte-und-Disposition.md) | umgesetzt, Rechte `lw`/`clw` fehlen |
| Infoscreen, Displays | [09](./09_Infoscreen-und-Displays.md) | Engine umgesetzt (Basis Department); GA-Seite Prototyp |
| Rückbau, Weiterverkauf | [10](./10_Rueckbau-und-Weiterverkauf.md) | Rückbau (#510) und Shop umgesetzt; Reiter «Weiterverkauf» Prototyp, Rücktransport fehlt |
| Gäste, Werkstatt, Übersicht | [11](./11_Gaeste-Werkstatt-Uebersicht.md) | Werkstatt und Übersicht umgesetzt (GA-eigene Fälle); Gäste Prototyp |
| Abschluss, Archivierung | [13](./13_Abschluss-und-Archivierung.md) | umgesetzt bis auf Teile von B4 (siehe unten); PDF-Berichte mit Ablage |

## A: bis 2026-11-08 (Organisationsphase)

| Nr | Thema | Von (Ist) nach (Soll) | Quelle |
| --- | --- | --- | --- |
| A0 | Neuaufbau (Rollen `dep-`/`ga-`, IDs, QR, Schema, URL `/dep/`) | Voraussetzung für alle Daten (umgesetzt, auf `develop` seit PR #378) | Arbeitsvorrat Tasks 1, 10 |
| A1 | Anlegen | Ende wird Pflicht; erster `ga-mw` **oder** `ga-dc` Pflicht (umgesetzt 2026-10-28) | [01](./01_Grundstruktur-und-Berechtigungen.md) |
| A2 | Freigabe der Einrichtung | Ende Pflicht; `mw` **oder** `dc` genügt; Ressort **oder** Bereich mit Leitung (umgesetzt 2026-10-28) | [01](./01_Grundstruktur-und-Berechtigungen.md) |
| A3 | Rollenchef je GA-Rolle | neu, gegen Aussperrung geschützt, beim Anlegen automatisch für `dc`/`lw`/`mw` (teilweise, Stand 2026-12-18: Feld `Membership::isRoleChief`, Schutz beim Entfernen und Rechte im Abschluss vorhanden; `MembershipRoleChiefSubscriber` setzt das Feld für die erste Person in `ga-mw`/`ga-dc`/`ga-lw` auf jedem Schreibweg, Migration `Version20261218080000` trägt es für bestehende GA nach, wo die Rolle genau einen Inhaber hat. Offen: Oberfläche zum Anzeigen und Übertragen der Funktion) | [01](./01_Grundstruktur-und-Berechtigungen.md) |
| A4 | Rolle `ga-archiveviewer` | neu im Rollenkatalog (umgesetzt: `MembershipRoleCatalog::ARCHIVE_VIEWER`, `GrossanlassArchiveGateSubscriber`) | [13](./13_Abschluss-und-Archivierung.md) |
| A5 | Planung bearbeiten | `dc` darf (umgesetzt 2026-10-28) | [02](./02_Planung-und-Fragerunden.md) |
| A6 | Aufträge und Aufgaben anlegen | jede Rolle ausser `ga-h`; `ga-b` nur im zugewiesenen Auftrag (umgesetzt 2026-10-28) | [02](./02_Planung-und-Fragerunden.md), [03](./03_Aufgaben-Auftraege-Bauprojekt.md) |
| A7 | Organisator am Material | Ressort/Bereich zwingend, Person optional; selbst Organisiertes in der Beschaffung anzeigen (Backend umgesetzt 2026-10-28; Formular «selbst organisiert» und Anzeige in der Bedarfsliste 2026-10-29; Personenwahl im Formular offen) | [02](./02_Planung-und-Fragerunden.md) |
| A8 | Stammdaten-Einstellungen | Material/Logistik ein oder zwei Bereiche; Freigrenze (brutto, CHF) und Freigabeperson (Mitglied des Anlasses); Werkstatt-Ort (Standort des Anlasses); Einstellungen in den Stammdaten umgesetzt 2026-10-28, ihre Wirkung folgt in A11 (Freigabe) und C6 (Werkstatt) | [02](./02_Planung-und-Fragerunden.md), [05](./05_Materialbedarf-und-Beschaffung.md), [11](./11_Gaeste-Werkstatt-Uebersicht.md) |
| A9 | Grob/Fein entfällt | `last_stage`, `refine-candidates`, Fein-Runde entfernen (umgesetzt 2026-10-28) | [05](./05_Materialbedarf-und-Beschaffung.md) |
| A10 | Offener Bedarf | (umgesetzt 2026-10-29 ausser «anders»: Vorschläge getrennt gleich/ähnlich, Lücke erst nach Bestellungen, Hinweis «schon angeschrieben») umbenennen; Bündelvorschläge gleich/ähnlich; Lücken erst nach Bestellungen; Anfragehinweis; Filter Material/Fahrzeug/Firma/frei/anders (auch Fahrzeuge für `lw`) | [05](./05_Materialbedarf-und-Beschaffung.md) |
| A11 | Offerte, Zusage, Absprache | Offerte grundsätzlich Pflicht, Ausnahme Webshop; Freigabe über Freigrenze; `agreement_kind` «Absprache» umbenennen (umgesetzt 2026-10-28) | [05](./05_Materialbedarf-und-Beschaffung.md) |
| A12 | Anfragen und Postfach | Anfrage als Zusammenfassung; Firmenkategorien → Vorschlag (umgesetzt 2026-10-29: Vorschlag in der Offerten-Ansicht); Doppelanfragen-Prüfung; Knöpfe Mail/Anruf; eigenes Postfach freiwillig pro Benutzer (umgesetzt 2026-10-29); `komm`/`spon`/`dc` Überblick | [05](./05_Materialbedarf-und-Beschaffung.md) |
| A13 | Budget und Kosten | Reiter «Budget» und «Finanzen» aus der Beschaffung nach Finanzen/Kosten verschieben (umgesetzt 2026-10-28: Budget erscheint auf der Seite Kosten, `procurement/budget` leitet dorthin um) | [05](./05_Materialbedarf-und-Beschaffung.md) |
| A14 | Aufgaben | Helfer nimmt Aufgabe an und setzt Status; Freigabe der Arbeit durch Ersteller (Ersatz: Mitglied im Ressort); `mw`/`lw` geben Material und Fahrzeuge frei (Annehmen umgesetzt 2026-10-28; Freigabe über Nr. 9) | [03](./03_Aufgaben-Auftraege-Bauprojekt.md) |
| A15 | Helferpool | Verfügbarkeit durch Helfer selbst (angemeldete Helfer umgesetzt 2026-10-29); Schnittstelle für andere Tools (Zugriffsschlüssel je Anlass umgesetzt 2026-10-29); Einmalzugang für Helfer ohne Login (Link, 24 h, Hash, Widerruf umgesetzt 2026-10-29). Abgeschlossen gemäss Entscheid PO 2026-10-29 (Variante a): Bestätigungscode und «Gerät merken» entfallen, der Übergang in ein Konto ist nicht Teil dieser Version | [04](./04_Helferpool-und-Einsatzplanung.md) |
| A16 | Disposition | `lw`/`clw` geben Fahrt frei (bei einem Ressort auch `mw`); «Fahrzeug gesichert» als Bedingung (umgesetzt 2026-10-29: Fahrzeugfahrten über den Fahrzeugbedarf, Materialfahrten über das Fahrzeug der Tour); Chauffeur mit Einmalzugang; Fahrausweis ansehen und prüfen durch `mw`/`cmw`/`lw`/`clw`/`dc` (Stand 2027-01-02) | [08](./08_Transporte-und-Disposition.md) |
| A17 | Hilfe | Seitenspezifisch für alle GA-Seiten (Stand 2026-10-29: alle GA-Seiten haben ein Thema (8 neue Kapitel: Planungsübersicht, Aufgaben, Einsätze, Disposition, Fahrzeuge, Material im Anlass, Werkstatt, Anzeigen); offen sind 4 Hilfeseiten des Departments (`helpPages.spec.ts`); Verzeichnis aller 161 Routen in `config/helpPages.ts`); Seiten der Phase 1 zuerst; Hilfe bei jeder Änderung mitführen (Schnellhilfe + Docs-Seite, `scripts/gen-help-docs.mjs`) | Arbeitsvorrat Task 12 |
| A18 | Seeds | vier feste Seeds (Event, Camp, offene Einrichtung, Department); Dev: Uhr verschiebbar | Arbeitsvorrat Task 13 |
| A19 | Prüfaufträge | Rollenprüfung jeder schreibenden GA-Aktion (Produktionsblocker; teilweise 2026-10-29: Wächtertest für Mitglieder-Erfolge, Matrix je Modul schrittweise: alle Rollenprüfungen (`GrossanlassAccessRolesTest::testRoleMatrixOfAllGaRoles`, 14 Rollen × 23 Prüfungen) sowie Einrichtung, Planung, Shop und Abschluss als Aktionen mit gültigen Argumenten (`GrossanlassSetupIntegrationTest::testRoleMatrix…`) geprüft; dazu Aktionen von Disposition, Beschaffung, Zusagen, Helferpool, Lager (Bewegungen, Orte, Werkstatt) und Gruppenrechte der Ressorts (`GrossanlassStaffingIntegrationTest::testRoleMatrixWithGroupRights`, 14 Rollen × 3 Lagen × 11 Prüfungen); Matrix je Modul damit durchgängig, siehe Frage 25); `doctrine:schema:validate` grün (Stand 2026-12-09: Ausdrucksindizes über `lower(name)` blendet `KnownExpressionIndexSchemaManagerFactory` aus, siehe `docs/grossanlass/OFFENE-PUNKTE.md`); Ratenbegrenzung der öffentlichen Auflösung umgesetzt (60/min je IP, `QrResolveControllerTest`); Negativtest «GA-Rollen geben keine Department-Rechte» (`GrossanlassRolesGrantNoDepartmentRightsTest`) | [01](./01_Grundstruktur-und-Berechtigungen.md), `OFFENE-PUNKTE.md` |
| A20 | Mail | Produktivbetrieb Gmail prüfen (Konto, Tokens, OAuth-Client); Outlook offen | [05](./05_Materialbedarf-und-Beschaffung.md) |

## B: bis Februar 2027

| Nr | Thema | Von nach | Quelle |
| --- | --- | --- | --- |
| B1 | Infoscreen | Department ist Basis der Engine (Entscheid 2026-10-30); Editor behalten und verbessern («Demo live» ändert Layout nicht, Raster überarbeiten); GA-Mock-Seite bleibt bis Seeds Infoscreens haben; Bausteine Helferdesk, Tagesplan; Schalter öffentlich/backstage (Wetter offen); Verwalten `mw`/`lw`/`dc` | [09](./09_Infoscreen-und-Displays.md), Core 05 |
| B2 | Leitstand | neu: interaktive Sicht für `dc`/`mw`/`lw` | [09](./09_Infoscreen-und-Displays.md) |
| B3 | Shop `shop.ematchef.ch` (Backend und Oberflächen umgesetzt 2026-10-29; Übergabe und Erlös sowie Vorschau ebenfalls; Public Code `offer` ausgestellt 2026-10-30, Webserver offen) | Angebote, Public Code Typ `offer`, Shop-Name am Anlass, Zeitfenster, Vorschau, Reservierung (7 Tage), Materialübernahme; Gast-Verkauf geht darin auf | [10](./10_Rueckbau-und-Weiterverkauf.md), Arbeitsvorrat Task 15 |
| B4 | Abschluss und Archivierung (teilweise umgesetzt 2026-10-29, inkl. Prüfpunkt Verkäufe und Beenden der Shop-Angebote, siehe 13) | Prüfliste, Freigabe durch `mw`+`dc`+Rollenchef `lw`, Restbestand an Organisation, Archiv, Zugänge beenden, PDF-Export | [13](./13_Abschluss-und-Archivierung.md) |
| B5 | Gäste | Einladung, Annahme, Gast-Freigabe, Abteilungsmaterial | [11](./11_Gaeste-Werkstatt-Uebersicht.md) |
| B6 | Export | aktueller Stand jedes Moduls (CSV für Material, Aufgaben, Beschaffung, Wünsche, Kosten, Materialbewegungen, Orte, Touren, Firmenkontakte und Helfer umgesetzt 2026-10-29; Gäste offen; PDF-Berichte umgesetzt 2026-10-30, jede Version wird abgelegt, Zwischenstände mit Wasserzeichen) | Arbeitsvorrat Task 14 |

## C: ab Herbst 2027

| Nr | Thema | Von nach | Quelle |
| --- | --- | --- | --- |
| C1 | Wareneingang | Zustand (in Ordnung/beschädigt/defekt), Foto freiwillig, Frage «Kommt der Rest noch?», Engpassliste mit Status, Vermerk an der Firma, Annahme im Zeitfenster des Personalbedarfs | [06](./06_Wareneingang-und-Lager.md) |
| C2 | Lager | Regal/Fach/Platz/Kiste einheitlich für Department und GA | [06](./06_Wareneingang-und-Lager.md), Materialumbau |
| C3 | Ausgabe | Backend statt Prototyp: Ausgabe per Scan des Benutzer-QR an Person oder Ressort, Rückgabefrist | [07](./07_Packen-Ausgabe-Ruecknahme.md) |
| C4 | Einsatz-Freigabe | `mw`/`cmw`/`lw`/`clw`, bei getrennten Ressorts je Art (umgesetzt 2026-10-28, siehe [03](./03_Aufgaben-Auftraege-Bauprojekt.md)); Rest von C4 (Ausgabe) offen | [07](./07_Packen-Ausgabe-Ruecknahme.md) |
| C5 | Rückbau | Wege der Rücknahme, Teilmengen, Fälligkeitsliste Leihmaterial, Entsorgung/Verbrauch/Verlust mit Pflichtgrund: umgesetzt 2026-12-31 (#510). Offen: Rücktransport als Fahrauftrag | [10](./10_Rueckbau-und-Weiterverkauf.md) |
| C6 | Werkstatt | Ticket des Departments statt GA-Fälle; Zuweisung durch `mw`/`cmw`/`lw`/`clw` | [11](./11_Gaeste-Werkstatt-Uebersicht.md) |
| C7 | Vorkasse | Zahlungseingang von Hand bestätigen | [10](./10_Rueckbau-und-Weiterverkauf.md) |

## D: später, ohne Termin

- Department als Beschaffungsquelle (im eMatChef suchen, Offenstellen) und Leihfahrzeuge anderer Departments ([05](./05_Materialbedarf-und-Beschaffung.md), [08](./08_Transporte-und-Disposition.md)).
- Teilen von Aufträgen mit anderen Ressorts ([02](./02_Planung-und-Fragerunden.md)).
- Departments als Verkäufer ([10](./10_Rueckbau-und-Weiterverkauf.md)).
- Schichtplanung und Volunteer-Dispatch ([04](./04_Helferpool-und-Einsatzplanung.md)); Demo in Produktion mit Löschen beim Verlassen (Arbeitsvorrat Task 13).
- Strukturmodus und Teilnehmer-Departments ([02](./02_Planung-und-Fragerunden.md)).

## Prüfung und Tests

Der Test- und Prüfstand der einzelnen Bereiche steht in den Moduldokumenten unter «Tests». Offene Lücken: Integrationstests für Rechte (Gruppen-API, Beschaffung), Rundenlebenszyklus, Wunsch-API, Abnahme/Archiv/Abhängigkeiten, Fahrausweis-Upload.

## Offen

- `UNKLAR` Prüfung der Personendaten im Shop durch den PO ([10](./10_Rueckbau-und-Weiterverkauf.md)).
- `UNKLAR` Umfang des PDF-Exports ([13](./13_Abschluss-und-Archivierung.md)); Format und Umfang des allgemeinen Exports (Task 14).
- `UNKLAR` Planungsrunden und Formulare für die Organisationsphase: «müssen wir schauen» ([02](./02_Planung-und-Fragerunden.md)).
- `UNKLAR` Rechte der Rollen im Einzelnen: Rechtematrix (Task 5).

## Übersetzungen

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-30) Neue Texte der GA-Seiten (Wizard, Beschaffung, Hilfekapitel, Stammdaten, Shop, Displays) werden vorerst nur auf Deutsch und Englisch gepflegt. Die Übersetzung in fr, it und Varianten erfolgt **im Februar 2027** in einem Durchgang, über **Weblate**. Bis dahin keine Übersetzungsarbeit.
