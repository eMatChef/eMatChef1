# 09 Infoscreen und Displays

Bildschirme im Gelände und im Lager, die den Stand des Anlasses zeigen. Technische Engine: Kerndokument `02_core/05` (Infoscreen-Engine, folgt). Daten: Aufträge ([03](./03_Aufgaben-Auftraege-Bauprojekt.md)), Material ([06](./06_Wareneingang-und-Lager.md), [07](./07_Packen-Ausgabe-Ruecknahme.md)), Fahrten ([08](./08_Transporte-und-Disposition.md)).

## Zielbild

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Der Grossanlass ist die **neue gemeinsame Basis** des Infoscreens. Department und Grossanlass erweitern sie je mit eigenen Bausteinen. Es gibt keine zweite Engine.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Zeitpunkt: Der Infoscreen wird erst ab **Februar 2027** gebraucht, nicht in der Organisationsphase bis 2026-11-08.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Weitere Bausteine (Wetter, Helferdesk, Tagesplan u. a.) sind sinnvoll und werden später festgelegt.

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Zusätzlich gibt es einen **Leitstand** für die Leitung (`dc`, `mw`, `lw`) am Laptop: gleicher Inhalt wie die Bildschirme, aber interaktiv (anklicken, filtern). Er kommt wie der Infoscreen ab Februar 2027. Ist: nicht vorhanden.

## Fachlicher Ablauf

1. Ein Verwalter legt einen Bildschirm an, wählt Inhalt und Filter (Ressort, Bereich, Projekt) und gestaltet das Layout im Editor (Entwurf, Vorschau, Veröffentlichung).
2. Ein Gerät wird ohne Login gekoppelt und zeigt den veröffentlichten Bildschirm.
3. Der Bildschirm zeigt Live-Daten des Anlasses; im Demomodus zeigt er Beispieldaten.

## Fachliche Regeln

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Verwalten dürfen `mw`, `lw` und `dc`. Ist: die Material-Rollen (`GA_MATERIAL_ROUTE_ROLES`).
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Auf den Bildschirmen dürfen **Namen** stehen, weil sie intern hängen. Bildschirme, die **öffentlich** stehen, sind später als Einstellung vorzusehen (z. B. Namen ausblenden); Details offen.

## Ist

- `IMPLEMENTIERT` Engine im Backend: Bildschirme, Layouts, Bausteine, Geräte-Kopplung ohne Login, Live-Daten, Uhr, Kartendaten (`Controller/DepartmentDisplay*`, `PublicDisplay*`, `DisplayPairingController`; `Service/Display/`). Der Infoscreen-Studio (Vollbild-Editor, Gruppen, eigene Bausteine, Demo/Live) ist laut Arbeitsstand vom 2026-10-18 umgesetzt.
- `IMPLEMENTIERT` Der GA nutzt den gemeinsamen Layout-Editor (`DisplayLayoutEditorView.vue`, Route `GrossanlassDisplayLayoutEditor`) und hat GA-Bausteine (`GrossanlassWidget.vue`, `ga_overview`).
- `IMPLEMENTIERT` (UI-Prototyp, ohne API) Die GA-Seite `GrossanlassDisplaysView.vue` mit den Typen Gesamt, Logistik, Material, Projekt und Feed liest Mock-Daten (`gaAufgabenMock`, `gaPackenMock`) und verweist auf die Bildschirme der Department-Einstellungen. Ob sie ersetzt oder umgebaut wird, ist offen.
- `IMPLEMENTIERT` Das «Live»-Modell (`views/grossanlass/live/gaLiveModel.ts`, `gaLiveAdapter.ts`) berechnet abgeleitete Sichten für die Bildschirme, kein eigener Leitstand.

## Tests

Nicht in diesem Durchgang ausgeführt. Bekannt aus dem Arbeitsstand: `tests/Integration/DisplayStudioIntegrationTest.php`, `DisplayLayoutIntegrationTest.php`, Playwright-Specs `display-studio`, `display-layout` (laufen nur mit gesetzter Umgebung).

## Offen

- `UNKLAR` Ob die Prototypseite der GA-Displays umgebaut oder durch die Engine-Verwaltung ersetzt wird.
- `UNKLAR` Einstellung für öffentliche Bildschirme (Namen ausblenden) und Zugriffsschutz.
- `UNKLAR` Das Kerndokument `02_core/05` ist zu schreiben; die Umstellung «GA als Basis, Department erweitert» betrifft den Neuaufbau.
