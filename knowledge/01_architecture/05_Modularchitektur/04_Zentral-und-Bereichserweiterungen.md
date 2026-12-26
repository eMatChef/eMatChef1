# 04 Zentral und Bereichserweiterungen

Je Modul: was zentral ist, wie das normale Department und der Grossanlass (GA) es nutzen und wo eigene Implementierungen bestehen. Technische Tiefe steht in [02_core](../../02_core/README.md), fachliche GA-Erweiterungen in [04_grossanlass](../../04_grossanlass/README.md). Stand: Code 2026-10-25, Einordnung über Importe, Entities, Routen und `.arch-index/` (keine vollständige Abhängigkeitsanalyse).

## Einordnung

| Typ | Bedeutung |
| --- | --- |
| **A – Wiederverwendung** | Department und GA nutzen denselben zentralen Code ohne eigene Variante. |
| **B – Erweiterung** | GA (oder Department) erweitert den Kern über einen vorgesehenen Punkt (Interface, Katalog, Registry, eigene Rollen) oder ergänzt fachlich eigene Objekte, die den Kern nutzen. |
| **C – eigenständig** | Eigene Implementierung ähnlicher Funktionalität. Nicht automatisch unerwünscht: die fachliche Begründung steht in der Spalte «Begründung». |

`ENTSCHIEDEN` (`AGENTS.md`) Bestehende zentrale Komponenten wiederverwenden; keine Doppelimplementierung, wenn ein zentrales Modul reicht. Abweichungen werden hier dokumentiert, nicht eigenmächtig umgebaut.

## Übersicht

| Modul | Zentraler Kern | Department | Grossanlass | Typ | Detail |
| --- | --- | --- | --- | --- | --- |
| Benutzer, Rollen, Zugriff | `Membership`, `MembershipRoleCatalog`, `DepartmentPermissionMatrix`, `GroupAccessService`, `DepartmentAccessGuard`, `AdminCapabilityChecker` | Rollen `dep-mw`/`dep-dc`/`dep-l1`–`dep-l3`/`dep-u`, Guard bzw. direkte Membership-Prüfung | GA-Rollen im selben Katalog, Regeln in `GrossanlassAccessRoles` / `GrossanlassAccessService`, Einrichtungssperre | **B** | [02_core/01](../../02_core/01_Benutzer-Rollen-und-Zugriffspruefung.md) |
| Public Codes / QR | Tabelle `public_code`, `PublicCodeService`, `/api/public/lookup`, Frontend `/i/…` | Material+Charge, Aktivität, Werkstatt, Lager (intern) | GA-Orte, Packs, Benutzerkarten mit **eigener** Spalte `public_code` und eigenen Resolvern; Lookup-Routen im zentralen Controller | **C** (Codes), **A** (Lookup-Controller, Routing) | [02_core/02](../../02_core/02_Public-Codes-und-QR.md) |
| ID-Generator | `Util/IdGenerator`, `EventListener/IdGeneratorSubscriber` | automatisch beim `prePersist` | `Util/GrossanlassIdGenerator` (Präfixe), setzt IDs explizit über den zentralen Generator | **B** | [02_core/03](../../02_core/03_ID-Generator.md) |
| Adressen | `Address`, `components/AddressModal.vue`, `AddressForm.vue` | Lager, Kontakte, Aktivitäten, Material | GA-Stammdaten, Standorte-Einstellungen, Offerten-Dialog nutzen `AddressModal` | **A** | folgt (02_core/04) |
| GA-Orte | – | – | `DepartmentGrossanlassPlace` (Bauprojekt, Unterlager, Lagerplatz, Anfahrt, POI, Fläche) | **C** | Begründung: frühere Festlegung «nicht `Address.event_poi`, Lagerplatz nicht als Event-Ort» (`docs/grossanlass/bauprojekt-ort-helfer.md` §7) |
| Karte | `components/MapView.vue` (Leaflet, swisstopo), `utils/geoSearch.ts` (geo.admin, Nominatim) | Adressen, Kontakte, Lagereinstellungen | Event-Ort/Bauprojekt über `ActivityDualLocationMap` (auch Display-Widget `GrossanlassMapWidget`) | **A/B** | [02_core/04](../../02_core/04_Karte-und-Adressen.md) |
| Karte (GA-eigen) | – | – | `GrossanlassInquiryMap.vue`, `GrossanlassPlacePreviewMap.vue` (eigene Leaflet-Instanzen), Geländeplan `DepartmentGrossanlassMap` + `GrossanlassSiteMap.vue` | **C** | Begründung nicht dokumentiert; swisstopo-Kachelkonfiguration steht in vier Komponenten Zielbild: siehe [02_core/04](../../02_core/04_Karte-und-Adressen.md) (Kern + GA-Erweiterung, Geocoding über Backend-Dienst). |
| Geocoding | `utils/geoSearch.ts` (Frontend) | Adresssuche | `GrossanlassPlaceGeocoder` (Backend, geo.admin) für Anfragen in Wellen | **C** | Begründung teilweise: Server-Batch für viele Anfragen (`GrossanlassInquiryService`, «nicht alle 750 in einem Request») Zielbild: siehe [02_core/04](../../02_core/04_Karte-und-Adressen.md) (Kern + GA-Erweiterung, Geocoding über Backend-Dienst). |
| Infoscreen | `Service/Display/`, `DepartmentDisplay*`, Widget-Registry, Pairing | Department-Displays | GA-Widget in der zentralen Registry; `views/grossanlass/displays/*` als Prototyp mit Demo-State | **B** / **C (Prototyp)** | folgt (02_core/05) |
| Material / Bestand | `MaterialItem`, `MaterialBatch`, Lager-Zuordnung | Kern | Chargen `department_grossanlass_commitment` als eigenes Bestandsmodell | **C** | `UNKLAR`: README §10 (Chargen) vs. `UI-MOCKUP-ABGLEICH.md` §7 (Department-Material wiederverwenden), siehe [04_grossanlass/05](../../04_grossanlass/05_Materialbedarf-und-Beschaffung.md#offen) |
| Nachrichten | `InboxMessageService` | Einladungen, Werkstatt, Direktnachrichten | von 4 GA-Services genutzt | **A** | folgt (02_core/08) |
| E-Mail | `Service/Mail/` (`AppMailer`) | Systemmails | Gmail/Outlook-Postfach für Partnerkorrespondenz (`GrossanlassGmail*`, `Mailbox/`) | **B** | anderer Zweck (Postfach eines Dritten statt Systemversand) |
| Geschäftszeit | `Service/Clock/BusinessClock` + `ClockOriginResolverInterface` | Standard | `GrossanlassClockOriginResolver` | **B** | folgt (02_core/06) |
| Aufgaben | kein gemeinsamer Kern | `InventoryTask`, `PrintTask` (andere Zwecke) | GA-Aufgaben (`DepartmentGrossanlassTask`) | – | keine Doppelung: unterschiedliche Fachobjekte |
| Transport | – | `ActivityTransportTour` (Materialreise) | GA-Tour (`DepartmentGrossanlassTour`) | **C** | Begründung: frühere Festlegung «unabhängig und unverändert» (`docs/grossanlass/logistik-disposition.md`) |

## Bestätigte Zielbilder

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-25) Karten erhalten einen gemeinsamen technischen Kern; der Grossanlass bekommt eine wiederverwendbare GA-Erweiterung für seine besonderen Kartenfunktionen.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-25) Der Grossanlass ist ein Department mit eigenem Materialbestand. Eigentum, Herkunft, interne Ausleihe zwischen Departments, Preise, Reparaturhistorie, Rückgabe und Verkauf müssen nachvollziehbar sein.
- Rollen, QR und IDs: siehe [02_core/01](../../02_core/01_Benutzer-Rollen-und-Zugriffspruefung.md#entscheidungen-und-geplantes), [02](../../02_core/02_Public-Codes-und-QR.md#entscheidungen-und-geplantes), [03](../../02_core/03_ID-Generator.md#entscheidungen-und-geplantes).

Alle Zielbilder sind noch nicht umgesetzt; jedes wird als eigenes Architekturthema erarbeitet.

## Was zentral geändert werden muss

- Neue Department- oder GA-Rolle: `MembershipRoleCatalog`, `Entity/Membership.php`, `DepartmentPermissionMatrix`, Labels in `locales/*.json`; GA-Rechte zusätzlich in `GrossanlassAccessRoles` ([02_core/01](../../02_core/01_Benutzer-Rollen-und-Zugriffspruefung.md#erweiterung)).
- Neuer öffentlicher Code-Typ (Zielbild nach Neuaufbau): neuer Typ in der zentralen Tabelle und Ansicht in der zentralen Auflösung; URL-Format und Codeformat bleiben gleich ([02_core/02](../../02_core/02_Public-Codes-und-QR.md#invarianten)).
- Neue Entity: ID-Strategie gemäss [02_core/03](../../02_core/03_ID-Generator.md#neue-entity); GA-Entities mit Präfix in `GrossanlassIdGenerator`.
- Ausschliesslich im Fachmodul: GA-Rechte je Aktion, GA-Orte, Chargen, Touren, Helferpool.

## Offen

- `UNKLAR` Ob die eigenständigen GA-Karten und der Backend-Geocoder fachlich nötig sind oder auf `MapView`/`geoSearch` zurückgeführt werden sollen (kein Umbau ohne Entscheid PO).
- Material: ein Bestandsmodell für Department und Grossanlass ist entschieden ([02_core/07](../../02_core/07_Material-Bestand-und-Chargen.md)); die Zeile «Material / Bestand» beschreibt den Ist-Stand.
- `UNKLAR` Vollständigkeit der Einordnung: Medien, Druck, Kalender, Benutzerkarten, Onboarding sind nicht eingeordnet.
