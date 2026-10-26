# 04 Karte und Adressen

Gemeinsamer Kartenkern, Adressen und Geocoding sowie die Karten-Erweiterung des Grossanlasses. Einordnung: [01/05/04](../01_architecture/05_Modularchitektur/04_Zentral-und-Bereichserweiterungen.md). Fachliche GA-Orte und Bauprojekte: [04_grossanlass/03](../04_grossanlass/03_Aufgaben-Auftraege-Bauprojekt.md).

## Zielbild

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-25) Karten erhalten einen gemeinsamen technischen Kern; der Grossanlass bekommt eine wiederverwendbare GA-Erweiterung für seine besonderen Kartenfunktionen.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-26) Aufbau als Baukasten: **Kern** (Kartenfläche mit Kacheln, Projektion, Ebenen, Bild-Overlay; Geometrie-Helfer; Kachelkonfiguration; ein Geocoding-Dienst) → **Department-Karten** → **GA-Erweiterung** als eigenes Modul. Der Kern kennt den Grossanlass nicht.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-26) Fachlicher Umfang Department: Adresse auf der Karte setzen; Ort der Aktivität auf der Karte setzen; Lieferpunkt für J+S setzen.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-26) Fachlicher Umfang Grossanlass:
  - Grundlagen: Wo ist der Anlass, wo ist der Lieferpunkt.
  - Intern: Geländeplan (Eventplan) als Overlay über der Karte.
  - Darauf Bauprojekte und Aufgaben als Punkt, Linie oder Polygon, damit GA-Benutzer sehen, wo was ist.

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-26) Geometriemodell im Grossanlass: Der heutige GA-Ort wird zum allgemeinen **Kartenobjekt** mit Form (Punkt, Linie, Polygon) und Art (z. B. Bauprojekt, Anfahrt, Lagerplatz, Fläche, Leitung). Ein Kartenobjekt kann mit einem oder mehreren Bauprojekten, Aufträgen oder Aufgaben verknüpft werden; ein Objekt kann mehreren Aufgaben dienen.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-26) Formen werden immer in Geokoordinaten (WGS84) gespeichert. Der Geländeplan ist über seine Eckkoordinaten verankert; Planpositionen werden daraus berechnet und nicht gespeichert (`map_x`/`map_y` entfallen). Wird der Plan neu ausgerichtet, bleiben die Objekte an ihrem Ort.

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-26) Grundkarte ist meistens swisstopo, mit Suche und Zoom über Plus-/Minus-Knöpfe als Grundfunktionen. Liegt der Ort ausserhalb der Schweiz oder geht es um Navigation, wird OpenStreetMap verwendet.
- Folgerung (Empfehlung, noch nicht ausdrücklich bestätigt): Da swisstopo und OSM gemischt werden, zeigt der Kern alle Karten in Web-Mercator an (swisstopo-Kacheln in dieser Projektion); LV95 und `proj4` entfallen in der Darstellung (Umrechnung LV95 → WGS84 bleibt für den DXF-Import nötig).
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-26) DXF-Import (CAD-Pläne) in zwei Stufen: zuerst als Hintergrundplan (Vektor-Ebene über der Karte, Ebenen ein-/ausblendbar, ersetzt bzw. ergänzt das Bild-Overlay), später ausgewählte Elemente als Kartenobjekte, die mit Bauprojekten und Aufgaben verknüpft werden.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-26) DXF-Pläne sind in Schweizer Landeskoordinaten LV95 gezeichnet; das ist Vorgabe für den Import. Pläne werden beim Import nach WGS84 umgerechnet.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-26) Bild-Overlay (Geländeplan als Bild) wird über Passpunkte auf der Karte eingepasst und dabei gedreht bzw. verzerrt, so dass es korrekt auf der Karte liegt (heute nur nach Norden ausgerichtetes Rechteck über die Eckkoordinaten).

## Ist (Stand Code 2026-10-26)

### Komponenten

| Komponente | Zweck | Besonderheiten |
| --- | --- | --- |
| `frontend/src/components/MapView.vue` | Adresse anzeigen/setzen (Adressen, Kontakte, Lager-/Adressarten, Aktivitätsort) | einzige Komponente mit Schweizer Projektion LV95 (`proj4`, `proj4leaflet`); Marker verschiebbar; Rückwärtssuche; externe Kartenlinks (`utils/mapExternalLinks.ts`) |
| `frontend/src/components/activities/ActivityDualLocationMap.vue` | mehrere Pins, Polygone, Bild-Overlay, Ortssuche | auch für GA-Event-Ort, GA-Display-Widget (`components/display/layout/widgets/GrossanlassMapWidget.vue`), Kontakt-Veranstaltungsorte |
| `frontend/src/components/grossanlass/GrossanlassInquiryMap.vue` | Anfrage-Partner im Umkreis des Anlassorts | eigene Leaflet-Instanz |
| `frontend/src/components/grossanlass/GrossanlassPlacePreviewMap.vue` | Vorschau/Auswahl eines GA-Orts | eigene Leaflet-Instanz |
| `frontend/src/views/grossanlass/displays/GrossanlassSiteMap.vue` | schematischer Lageplan auf GA-Displays | SVG, keine Geokarte (UI-Prototyp) |

### Daten

- `IMPLEMENTIERT` Department: Aktivitätsort `activity.venue_address_id`, J+S-Lieferpunkt `activity.js_delivery_address_id`, beides `Address` mit Breiten-/Längengrad; Erfassung in `components/activities/ActivityVenueLocationsSection.vue`.
- `IMPLEMENTIERT` Grossanlass: Anlassort `department_grossanlass_config.venue_address_id`; Lieferpunkt als Adresse vom Typ `event_delivery` (`Address::TYPE_EVENT_DELIVERY`); GA-Orte `department_grossanlass_place` mit Art `bauprojekt`, `anfahrt`, `lagerplatz`, `unterlager`, `poi`, `area`, Koordinaten, Position auf dem Geländeplan (`map_x`, `map_y`), Polygon nur für Art `area`, Bezug zu Gruppe, Unterlager, Lageradresse; Geländeplan `department_grossanlass_map` (Bild, Abmessungen, Eckkoordinaten, Deckkraft); Display-Karten `Service/Display/DisplayMapDataService.php`.

### Geocoding

- `IMPLEMENTIERT` Fünf Wege: `frontend/src/utils/geoSearch.ts` (geo.admin + Nominatim) und zusätzlich direkte Aufrufe in `MapView.vue`, `AddressModal.vue`, `contacts/ContactDetailView.vue`; im Backend `Service/Grossanlass/GrossanlassPlaceGeocoder.php` (geo.admin, für Anfragen in Wellen).

### Abweichungen vom Zielbild

- `IMPLEMENTIERT` Der Kern hängt vom GA ab: `MapView.vue` und `ActivityDualLocationMap.vue` importieren `utils/grossanlassGaMap.ts` und GA-API-Typen (`api/grossanlassLogistics`); `grossanlassGaMap.ts` mischt allgemeine Geometrie (Overlay-Grenzen, Seitenverhältnis, Klickpunkt, Polygon normalisieren) mit GA-Fachlichem (Ortsarten, Farben).
- `IMPLEMENTIERT` Vier eigene Leaflet-Instanzen mit je eigener Kachelkonfiguration (swisstopo, OSM als Ersatz).
- `IMPLEMENTIERT` Zwei Projektionen: LV95 nur in `MapView.vue`, sonst Web-Mercator.
- `IMPLEMENTIERT` Linien (Polylinien) gibt es nicht; Polygone nur für GA-Orte der Art `area`.
- `IMPLEMENTIERT` Aufgaben haben keinen eigenen Ort; Orte hängen an Gruppen bzw. Bauprojekten (`department_grossanlass_place_group`).
- `IMPLEMENTIERT` GA-Orte speichern Geokoordinaten und zusätzlich Planpositionen (`map_x`, `map_y`).

## Offen

- `UNKLAR` Projektion: überall LV95 oder Web-Mercator.
- `UNKLAR` Geocoding im Frontend oder über einen Backend-Dienst.
- `UNKLAR` Zuordnung der GA-Kartenfunktionen zur Erweiterung (Partnerkarte, Ortsvorschau, Displays) und neue Funktionen.
