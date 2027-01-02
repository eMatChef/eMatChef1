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
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-26) Alle Karten werden in Web-Mercator angezeigt (swisstopo-Kacheln in dieser Projektion, OSM als Alternative); LV95 und `proj4leaflet` entfallen in der Darstellung. Die Umrechnung LV95 → WGS84 bleibt für den DXF-Import nötig.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-26) Kartenbibliothek bleibt Leaflet, ergänzt um Zusätze für das verzerrbare Bild-Overlay und das Zeichnen/Bearbeiten von Linien und Polygonen. Wird die Darstellung zu langsam (z. B. sehr grosse CAD-Pläne), folgt der Wechsel auf MapLibre GL.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-26) Ortssuche (Geocoding) läuft für alle Karten über einen Backend-Dienst (Vorschlag `GET /api/geo/search`, `GET /api/geo/reverse`) mit Zwischenspeicher, Ratenbegrenzung und korrekter Anwendungskennung gegenüber den Anbietern; Reihenfolge: zuerst swisstopo (geo.admin), dann Nominatim für das Ausland. Keine direkten Aufrufe aus dem Browser mehr; der heutige `GrossanlassPlaceGeocoder` geht darin auf.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-26) Prinzip: Jede Karte lädt die zentrale Karte (Kern); Department- und GA-Funktionen werden als Ebenen bzw. Erweiterungen daraufgelegt. Was nur Adressen oder Punkte zeigt, kommt aus dem Kern.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-26) Bausteine:

| Baustein | Schicht | Inhalt |
| --- | --- | --- |
| Kartenfläche, Grundkarten (swisstopo/OSM), Suche, Zoom, Adress-/Punktmarker, Umkreis | Kern | für alle Karten |
| Adresse, Aktivitätsort, J+S-Lieferpunkt | Department (auf dem Kern) | setzen und anzeigen |
| Partnerkarte (Anfrage-Partner) | Kern | zeigt nur Adressen der Partner (und den Umkreis um den Anlassort); keine eigene GA-Karte |
| GA-Lagekarte | GA-Erweiterung | eine Karte für alle GA-Benutzer: Grundkarte, Geländeplan (Bild oder DXF), alle Kartenobjekte (Punkt, Linie, Polygon), Ebenen und Filter nach Ressort, Bauprojekt, Aufgabe, Objektart; Klick öffnet Bauprojekt bzw. Aufgabe |
| Kartenobjekt-Editor | GA-Erweiterung | Punkte, Linien, Polygone zeichnen; mit Bauprojekten, Aufträgen, Aufgaben verknüpfen |
| Plan-Einpassung | GA-Erweiterung | Bild über Passpunkte drehen/verzerren; DXF hochladen |
| Display-Karte | GA-Erweiterung | Lagekarte als Display-Widget |
| Ort-Scan | GA-Erweiterung | Ankommen bzw. Aufgaben und Material am Ort (wie heute) |

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-26) Sichtbarkeit auf der GA-Lagekarte: Leitung, Bereichsleitung, Logistik, Helferverantwortliche und interne Mitglieder (`ga-u`) sehen alle Objekte des Anlasses; Externe (`ga-b`) sehen Grundkarte, Geländeplan, Anfahrt, Lieferpunkt und allgemeine Orte (z. B. Eingang, WC, Info) sowie ihre eigenen Bauprojekte und Aufgaben, nicht die Details anderer Bauprojekte; Helfer (`ga-h`) wie intern, aber nur freigegebene Aufgaben. Bearbeiten darf, wer das Bauprojekt bzw. den Auftrag bearbeiten darf; Plan-Einpassung und DXF-Upload nur `ga-mw`, `ga-cmw`, `ga-dc`.
- Hinweis für die Umsetzung (Empfehlung, offen): DXF-Verarbeitung im Backend beim Hochladen (Umrechnung LV95 → WGS84, Vereinfachung, Speicherung je CAD-Ebene z. B. als GeoJSON), Werkzeugwahl (z. B. GDAL/`ogr2ogr`) bei der Umsetzung.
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

### Daten

- `IMPLEMENTIERT` Zugriff auf Kontakte (`AddressController`): Lesen dürfen Mitglieder des Departments und Verwaltungszuständige im Scope (`DepartmentAccessGuard`), schreiben nur Mitglieder. Basisrollen (`DepartmentPermissionMatrix::BASIC_MEMBER_ROLES`: `dep-u`, `dep-l1`–`dep-l3`, `ga-u`, `ga-b`, `ga-h`) sehen `general`, `storage`, `event`, `meeting`, `event_delivery` und `event_poi` und bearbeiten nur Treffpunkte sowie Eventstandorte mit Lieferpunkten und POI; die eigene Benutzeradresse bleibt immer les- und änderbar. Gäste einer gemeinsamen Aktivität erhalten den Eventstandort als Kopie im eigenen Department (`ActivitySharedVenueService`). Test: `AddressControllerAccessTest`.
- `IMPLEMENTIERT` Department: Aktivitätsort `activity.venue_address_id`, J+S-Lieferpunkt `activity.js_delivery_address_id`, beides `Address` mit Breiten-/Längengrad; Erfassung in `components/activities/wizard/ActivityCreateWizardForm.vue` und `ActivityJsOrderModal.vue`.
- `IMPLEMENTIERT` Grossanlass: Anlassort `department_grossanlass_config.venue_address_id`; Lieferpunkt als Adresse vom Typ `event_delivery` (`Address::TYPE_EVENT_DELIVERY`); GA-Orte `department_grossanlass_place` mit Art `bauprojekt`, `anfahrt`, `lagerplatz`, `unterlager`, `poi`, `area`, Koordinaten (Position auf dem Geländeplan wird daraus berechnet, nicht gespeichert), Polygon nur für Art `area`, Bezug zu Gruppe, Unterlager, Lageradresse; Geländeplan `department_grossanlass_map` (Bild, Abmessungen, Eckkoordinaten, Deckkraft); Display-Karten `Service/Display/DisplayMapDataService.php`.

### Geocoding

- `IMPLEMENTIERT` Fünf Wege: `frontend/src/utils/geoSearch.ts` (geo.admin + Nominatim) und zusätzlich direkte Aufrufe in `MapView.vue`, `AddressModal.vue`, `contacts/ContactDetailView.vue`; im Backend `Service/Grossanlass/GrossanlassPlaceGeocoder.php` (geo.admin, für Anfragen in Wellen).

- `IMPLEMENTIERT` (Neuaufbau, Stand 2026-10-27, ungeprüft durch PO) Ausgangsschema für das Kartenobjekt: `department_grossanlass_place` hat `shape` (`point`, `line`, `polygon`) und `geometry` (WGS84-Eckpunkte von Linie oder Polygon; beim Punkt gelten `latitude`/`longitude`); `polygon` heisst jetzt `geometry`, `map_x`/`map_y` sind entfallen, auch in der API (#368, 2026-12-18): Die Orte-API liefert und nimmt nur noch `map_id` und `latitude`/`longitude`. Die Planposition rechnet das Frontend aus Koordinate und Plan-Ausrichtung (`utils/grossanlassGaMap.ts` `mapPointFromLatLng`, z. B. Helferauftrag-Blatt); das Backend nutzt dieselbe Rechnung intern (`GrossanlassPlaceService::planPosition`, z. B. für «Orte auf diesem Plan»). Neue Tabelle `department_grossanlass_place_task` (Objekt ↔ Aufgabe, n:m); Bauprojekte und Aufträge bleiben über `department_grossanlass_place_group`. Geländeplan `department_grossanlass_map`: neue Spalten `corners` (vier Ecken in WGS84) und `control_points` (Passpunkte). Offen bis zum Kartenkern (Task 3): `bounds_*` bleibt als achsparalleles Rechteck und wird von der Berechnung genutzt, solange der Plan-Einpasser fehlt; Ecken und Passpunkte werden noch nicht geschrieben oder gelesen; Linien zeichnen und die Aufgaben-Verknüpfung in der Oberfläche fehlen. Tests: `GrossanlassMapModelIntegrationTest`, `DepartmentGrossanlassPlaceGeometryTest`.

### Abweichungen vom Zielbild

- `IMPLEMENTIERT` Der Kern hängt vom GA ab: `MapView.vue` und `ActivityDualLocationMap.vue` importieren `utils/grossanlassGaMap.ts` und GA-API-Typen (`api/grossanlassLogistics`); `grossanlassGaMap.ts` mischt allgemeine Geometrie (Overlay-Grenzen, Seitenverhältnis, Klickpunkt, Polygon normalisieren) mit GA-Fachlichem (Ortsarten, Farben).
- `IMPLEMENTIERT` Vier eigene Leaflet-Instanzen; Kacheln und Grundkarten (swisstopo, Luftbild, OSM) kommen gemeinsam aus `frontend/src/utils/mapTiles.ts` (#368). Kartenaufbau, Marker und Overlay bleiben je Komponente, bis der Kartenkern (Arbeitsvorrat Task 3) umgesetzt ist.
- `IMPLEMENTIERT` Zwei Projektionen: LV95 nur in `MapView.vue`, sonst Web-Mercator.
- `IMPLEMENTIERT` Linien (Polylinien) gibt es nicht; Polygone nur für GA-Orte der Art `area`.
- `IMPLEMENTIERT` Aufgaben haben keinen eigenen Ort; Orte hängen an Gruppen bzw. Bauprojekten (`department_grossanlass_place_group`).

## Offen

- `UNKLAR` Umsetzungsplan Kartenkern und GA-Erweiterung (Reihenfolge, Abhängigkeit zum Neuaufbau: Kartenobjekte und Geokoordinaten betreffen das neue Ausgangsschema).
- `UNKLAR` Konkrete Liste der allgemeinen Ortsarten für Externe (Eingang, WC, Info, Sanität …).
