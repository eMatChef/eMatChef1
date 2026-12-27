# 11 Gäste, Werkstatt, Übersicht

Drei Bereiche, die quer zu den Phasen liegen: Gast-Departments, Reparaturen und die Übersichten je Rolle. Zusammenhang: Material ([02_core/07](../02_core/07_Material-Bestand-und-Chargen.md)), Rückbau ([10](./10_Rueckbau-und-Weiterverkauf.md)), Rollen ([01](./01_Grundstruktur-und-Berechtigungen.md)).

## Zielbild

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) **Gäste** (Teilnehmer-Departments mit Einladung, Annahme, Gast-Freigabe, Abteilungsmaterial) werden im **Februar 2027** gemacht, nicht in der Organisationsphase.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-26) **Werkstatt:** Der Grossanlass nutzt das Werkstatt-Ticket des Departments; jede Reparatur hängt an der Charge, die Kosten trägt der Verursacher ([02_core/07](../02_core/07_Material-Bestand-und-Chargen.md)).
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) **Übersicht:** Jede Rolle sieht beim Anmelden eine eigene Startseite; die Übersicht ist nach **Aufträgen** gegliedert (ausgeführt oder geplant) und **nicht zu detailliert**.

## Fachlicher Ablauf

### Werkstatt

1. **Auslöser:** Ein Gegenstand ist defekt (bei der Annahme, bei der Rücknahme oder im Einsatz).
2. **Ticket:** **Jeder** darf ein Ticket anlegen.
3. **Abarbeiten:** Alle, denen das Ticket von `mw`, `cmw`, `lw` oder `clw` **zugewiesen** wurde.
4. **Ergebnis:** Der Gegenstand geht zurück in den Bestand, an den Eigentümer oder in einen anderen Weg des Rückbaus ([10](./10_Rueckbau-und-Weiterverkauf.md)).
5. **Ort:** Wo gearbeitet wird, ist am Anlass in den Stammdaten **einrichtbar**; ohne Einrichtung gilt der Standort des Artikels.

### Übersicht je Rolle

| Rolle | Startseite zeigt zuerst |
| --- | --- |
| `ga-mw`, `ga-cmw` | offene Beschaffung und Engpässe |
| `ga-dc` | Gesamtstand des Anlasses |
| `ga-lw`, `ga-clw` | Fahrten und Touren |
| `ga-bl` | der eigene Bereich |
| `ga-hv`, `ga-subhv` | Helferpool und Lücken |
| `ga-u`, `ga-h` | die eigenen Einsätze und Aufgaben |

Die Tabelle ist bestätigt (Entscheid PO, 2026-10-27). Der Gesamtfortschritt hängt von der angemeldeten Rolle ab und wird nach Aufträgen gegliedert, in der Art «ausgeführt» und «geplant».

## Fachliche Regeln

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Werkstattticket: jeder legt an; abgearbeitet wird es von den Personen, denen es `mw`, `cmw`, `lw` oder `clw` zuweisen.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Der Werkstatt-Ort ist in den Stammdaten des Anlasses einrichtbar, sonst der Standort des Artikels. `IMPLEMENTIERT` (2026-10-28): Der Werkstatt-Ort (`workshop_place_id`, Standort des Anlasses) ist in den Stammdaten wählbar; seine Verwendung folgt mit C6.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Startseite und Übersichtsumfang richten sich nach der Rolle; die Übersicht ist nach Aufträgen (ausgeführt/geplant) gegliedert und knapp gehalten.

## Ist

- `IMPLEMENTIERT` GA-Werkstattfälle `department_grossanlass_workshop_case` (`GrossanlassWorkshopCaseController`, Route `…/grossanlass/workshop-cases`, Ansicht `GrossanlassWerkstattView.vue`): Herkunft `own`/`loan`/`buy`, Weg `repair`/`owner`, Material und Firma als Freitext, ohne Bezug zu Charge oder Menge. Sie sind durch das Werkstatt-Ticket des Departments zu ersetzen.
- `IMPLEMENTIERT` Übersicht (`GrossanlassUebersichtController`, `…/uebersicht`): Einsätze, Einreichungs-Board, Fortschritt, «meine Einsätze», Scan-Kontext, Einsatz anlegen und ausgeben; Anzeige in `GrossanlassDashboardPanel.vue`, `GrossanlassOkLagePanel.vue` und `GrossanlassMeineEinsaetzeView.vue`.
- `IMPLEMENTIERT` (UI-Prototyp) Gast-Vorschau (`GrossanlassGastVorschauView.vue`) und «Abteilungsmaterial» (`GrossanlassAbteilungsmatView.vue`); Gast-Freigabe und Verkauf an Gast-Departments im Backend (`GrossanlassGaesteController`, `…/gaeste`), der Verkauf geht im Shop auf ([10](./10_Rueckbau-und-Weiterverkauf.md)).
- Nicht vorhanden: Werkstatt-Ticket aus dem Wareneingang, Zuweisung durch `mw`/`lw`, rollenabhängige Startseite.

## Tests

Nicht in diesem Durchgang ausgeführt.

## Offen

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Die Übersichten werden **laufend** ergänzt («vorzu»); es gibt keine feste Liste für den Stand 2026-11-08. Die Regel je Rolle (Fortschritt nach Aufträgen, ausgeführt/geplant) ist bestätigt.
- `UNKLAR` Gäste: Einzelheiten werden im Februar 2027 festgelegt (Einladung, Gast-Freigabe, Abteilungsmaterial).
