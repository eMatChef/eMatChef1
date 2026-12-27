# 09 Infoscreen und Displays

Bildschirme im Gelände und im Lager, die den Stand des Anlasses zeigen. Technische Engine: Kerndokument [`02_core/05`](../02_core/05_Infoscreen-Engine.md) (Infoscreen-Engine). Daten: Aufträge ([03](./03_Aufgaben-Auftraege-Bauprojekt.md)), Material ([06](./06_Wareneingang-und-Lager.md), [07](./07_Packen-Ausgabe-Ruecknahme.md)), Fahrten ([08](./08_Transporte-und-Disposition.md)).

## Zielbild

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-30, ersetzt die Fassung vom 2026-10-27) Das **Department ist die Basis** des Infoscreens; der Grossanlass ist dazugekommen und bringt seine Eigenheiten als eigene Bausteine mit. Es gibt eine Engine, keine zweite.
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
- `IMPLEMENTIERT` Die Ansichten Gesamt, Logistik, Material, Projekt und Feed (`views/grossanlass/displays/Display*.vue`) sind nur noch Inhalt der GA-Bausteine: im Demomodus mit Beispieldaten (`gaAufgabenMock`, `gaPackenMock`), im Live-Modus mit den Daten des Anlasses. Die früheren Beispielseiten `/{departmentId}/ga/displays/demo` und `/display-demo/:screenId` sind entfernt (2026-12-26).
- `IMPLEMENTIERT` Das «Live»-Modell (`views/grossanlass/live/gaLiveModel.ts`, `gaLiveAdapter.ts`) berechnet abgeleitete Sichten für die Bildschirme, kein eigener Leitstand.

## Tests

Nicht in diesem Durchgang ausgeführt. Bekannt aus dem Arbeitsstand: `tests/Integration/DisplayStudioIntegrationTest.php`, `DisplayLayoutIntegrationTest.php`, Playwright-Specs `display-studio`, `display-layout` (laufen nur mit gesetzter Umgebung).

- `IMPLEMENTIERT` (2026-10-30, ungeprüft durch PO) Bausteine `ga_helperdesk` (Schichten des Helferdesks mit offenen Plätzen) und `ga_day_plan` (Aufgaben und Fahrten des Geschäftstags nach Zeit), Live-Abschnitte `helperdesk` und `day_plan` in `DisplayLiveDataService`, im Demomodus Beispielzeilen. Schalter «öffentlich / backstage» im Layout (`audience`, Standard backstage, nur `public` wird gespeichert): bei öffentlich liefern die Live-Daten keine Personennamen (Chauffeure, Helfernamen); in der Editor-Vorschau gilt der Entwurf, am Gerät die veröffentlichte Fassung. Zugriffsschutz bleibt offen. Test: `DisplayStudioIntegrationTest::testHelperdeskAndDayPlanAndPublicAudienceHidesNames`.

- `IMPLEMENTIERT` (2026-10-30, Sichtprüfung durch PO offen) Editor-Anforderungen: (1) Demo zeigt dieselbe Karte wie Live (Beispiel-Geländeplan aus der Testfixture über `DisplayLayoutRenderer`, die Bausteine Gesamt und Projekte nutzen in beiden Modi die echte Kartenkomponente); (2) der Umschalter ändert nur Daten: fehlende Live-Daten ersetzen den Inhalt nicht mehr (Hinweis liegt darüber) und die Selbstverkleinerung der Fachbausteine (`ScaledBox autoFit`) ist für GA- und Department-Bausteine aus, damit Grösse und Anordnung gleich bleiben; (3) Raster: die Hauptseite lässt sich im Panel «Anzeige» um den Faktor 2 verfeinern oder wieder vergröbern (bis 48 × 48), alle Bausteine behalten Lage und Grösse; (4) ruhigere Karten-Darstellung der Listenbausteine. Offen: Sichtprüfung durch den PO, feineres Standardraster für neue Seiten.

## Offen

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-30) Der vorhandene **Editor** (Studio und Layout-Editor) bleibt und wird verbessert: (1) der Knopf «Demo live» darf das Layout nicht verändern; (2) das Raster wird überarbeitet (Details beim Umsetzen, Ergebnis dem PO zeigen).
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-30) Die GA-Anzeigebeispiele (`GrossanlassDisplaysView.vue`, Mock-Daten) bleiben, bis die Seeds Infoscreens in der Art dieser Beispiele enthalten; danach werden sie ersetzt. `IMPLEMENTIERT` (2026-12-26): Die Demo-Seeds enthalten die Infoscreens, die Beispielseiten sind entfernt.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-30) Neue Bausteine **Helferdesk** (Schichtplan mit offenen Plätzen) und **Tagesplan** (Aufträge und Fahrten des Tages aus vorhandenen Diensten) sind freigegeben. Wetter bleibt offen (externe Quelle, späterer Entscheid).
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-30) Ein Bildschirm hat einen Schalter **öffentlich oder backstage**; bei öffentlich werden Personennamen ausgeblendet. Zugriffsschutz: `UNKLAR`, später.
- `IMPLEMENTIERT` Kerndokument [`02_core/05`](../02_core/05_Infoscreen-Engine.md) (Stand 2026-10-30, Ist aus dem Code, Department als Basis). Wichtigste Folge: Die Layout-Engine ist heute nur für den Grossanlass freigeschaltet (`ENABLED_CONTEXTS`); das normale Department nutzt die klassische Ansicht.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-30) Verbesserungen entstehen in der gemeinsamen Engine und kommen so auch im **Department** an (Editor, Raster, «Demo live»). Bestehende Department-Ansichten und -Bausteine dürfen dabei **nicht entfernt oder verändert** werden; nur ergänzen und anpassen.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-30) Der Layout-Editor wird für das **Department freigeschaltet**. Es ist derselbe Editor wie im Grossanlass (keine zusätzliche Sache), er zeigt im Department **nur die Department-Bausteine** und hat denselben **Bildschirm-Einbindemodus** (Kopplung, Einbinden) wie der GA. Die vorhandenen Department-Ansichten bleiben.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-30) Seed: klassische Bildschirme für das Department, GA-Layouts für Event und Camp (Seed-Plan in [08](../06_development/08_Entwurf-Seeds-und-Zeitleiste.md)).
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-30, Beobachtung im Editor) Anforderungen an den Layout-Editor: (1) In der Demo-Ansicht muss die **Karte wie in der Live-Ansicht** erscheinen (heute fehlt sie); (2) der Umschalter Demo/Live ändert **nur die Daten, nie die Ansicht** (Layout, Grösse, Anordnung bleiben gleich); (3) das **Raster ist zu grob** und wird feiner; (4) die **Darstellung der Bausteine** wird optisch überarbeitet («nicht schön»). Ergebnis zeigt B dem PO zur Sichtprüfung.
