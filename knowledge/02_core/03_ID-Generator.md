# 03 ID-Generator

Wie Primärschlüssel und öffentliche Codes entstehen. Kurzfassung in [01/03](../01_architecture/03_Domaenenmodell.md) und [01/08](../01_architecture/08_Datenhaltung.md); dieses Dokument ist die Detailquelle. Öffentliche Codes und ihre Auflösung: [02](./02_Public-Codes-und-QR.md).

## Verantwortung und Grenzen

- `IMPLEMENTIERT` IDs werden in der Anwendung erzeugt, nicht von der Datenbank (`#[ORM\GeneratedValue(strategy: 'NONE')]` bzw. ohne Generator; Spalten `CHARACTER(12)` oder `CHARACTER(13)`).
- `IMPLEMENTIERT` Zentral: `backend/src/Util/IdGenerator.php` (Formate, Kollisionsprüfung, Public Codes) und `backend/src/EventListener/IdGeneratorSubscriber.php` (automatische Vergabe beim Persistieren, registriert in `backend/config/services.yaml`).
- `IMPLEMENTIERT` Erweiterung: `backend/src/Util/GrossanlassIdGenerator.php` (feste Präfixe je GA-Entität, nutzt den zentralen Generator).
- `IMPLEMENTIERT` (Neuaufbau Task 1, noch ohne Aufrufer) Neues Format: Register `Util/Id/IdRegistry.php` (142 Präfixe, Jahresregel je Entity, 18 Ausnahmen), `IdGenerator::forEntity($entity, $year)` (20 Zeichen, Crockford-Base32 klein), Jahresauflösung `Util/Id/IdYearResolver.php` (Geschäftszeit des Departments, Buchungsdatum bzw. Budgetjahr, `planned_event_start`, Aktivität `usage_start` → `planning_start` → Entstehung; Department bzw. Aktivität über übergeordnete Objekte). Umstellung von Subscriber, Aufrufern und `isValid()` folgt mit dem neuen Schema (Task 4/5).

## Formate

| Format | Aufbau | Länge | Zufall | Funktion | Kollisionsprüfung |
| --- | --- | --- | --- | --- | --- |
| Stammdaten | 12 Hex-Zeichen (klein) aus 6 Zufallsbytes | 12 | 48 Bit | `generate()` | nein (`generateUnique()`: bis 10 Versuche mit DB-Abfrage) |
| Stammdaten mit Präfix | Präfix + Hex, insgesamt 12; mind. 4 Hex, Präfix max. 8 | 12 | 4 × (12 − Präfixlänge) Bit | `generate12WithPrefix()` | `generate12UniqueWithPrefix()`: bis 10 Versuche |
| Bewegungsdaten | 2-stelliges Präfix + Jahr (4) + 7 Hex | 13 | 28 Bit je Präfix und Jahr | `generate13()` | `generate13Unique()`: bis 50 Versuche; `generate13UniqueForYear()` mit vorgegebenem Jahr |
| Public Code | Base64url ohne `=` aus mind. 10 Zufallsbytes | i. d. R. 14 (Spalte 64) | ≥ 80 Bit | `generatePublicCode()` | `generateUniquePublicCode()`: bis 20 Versuche |
| GA-Entität | GA-Präfix (2–3 Zeichen) + Hex | 12 | 36–40 Bit | `GrossanlassIdGenerator::unique()` → `generate12UniqueWithPrefix()` | ja, bis 10 Versuche |
| GA-JSON-Unter-IDs | 12 Hex ohne eigene Tabelle | 12 | 48 Bit | `GrossanlassIdGenerator::hex()` | nein |

- `IMPLEMENTIERT` `generate13()` nimmt das Jahr aus `date('Y')` (Systemzeit, nicht `BusinessClock`); `generate13UniqueForYear()` erlaubt ein fachliches Jahr (z. B. Buchungsjahr in `AccountingBookingController`, `AccountingFollowUpRecordingService`).
- `IMPLEMENTIERT` Prüffunktionen: `isValid()` akzeptiert nur 12 Hex-Zeichen (keine Präfix- oder 13er-IDs), `isValid13()` prüft das 13er-Format, `GrossanlassIdGenerator::matches()` das GA-Format je Art.
- `IMPLEMENTIERT` `generateWithPrefix()` (Präfix in Grossbuchstaben + 12 Hex, also länger als 12) hat keinen Aufrufer.

## Ablauf beim Persistieren

1. Doctrine löst `prePersist` aus; `IdGeneratorSubscriber::prePersist()` greift nur bei Objekten mit `getId()` und `setId()`.
2. Ist die ID schon gesetzt (auch durch einen Service), bleibt sie unverändert. Eine nicht initialisierte typisierte Eigenschaft gilt als leer.
3. Sonst bestimmt `IdGenerator::generateForEntity()` die Strategie über den **kurzen Klassennamen** (`getEntityIdConfig()`):
   - Liste «Transaktion» → `generate13(Präfix)`,
   - Liste «Stammdaten mit Präfix» (heute nur `Group` → `grp`) → `generate12WithPrefix()`,
   - sonst → `generate()`.
4. Der Subscriber prüft nicht auf Kollisionen; eine doppelte ID würde erst als Primärschlüsselverletzung beim `flush()` scheitern.

## Verwendung

### Department und zentrale Module

- `IMPLEMENTIERT` Die meisten Stammdaten erhalten ihre ID automatisch über den Subscriber (12 Hex).
- `IMPLEMENTIERT` Viele Bewegungs- und Historieneinträge setzen ihre 13er-ID explizit in Services und Controllern, z. B. `generate13('ba')` für Chargen (24 Stellen), `generate13Unique(…, BatchStorageAllocation::class, 'al')`, `generate13Unique(…, PrintTaskItem::class, 'pt')`, `generate13Unique(…, ActivityJsOrder::class, 'jo')`.
- `IMPLEMENTIERT` Public-Code-Einträge: ID `pc` + 10 Hex (`PublicCodeService`), Code über `generateUniquePublicCode()`.
- Aufrufzahlen (ohne `IdGenerator.php`): `generateUnique()` 122, `generate()` 59, `generate12UniqueWithPrefix()` 12.

### Grossanlass

- `IMPLEMENTIERT` GA-Services setzen IDs explizit über `GrossanlassIdGenerator::unique(Art, Entity-Klasse[, Feld])` (95 Aufrufe); der Subscriber greift dann nicht mehr. Dieselbe Funktion erzeugt die GA-Public-Codes (Feld `publicCode`, Präfixe `ga`, `pk`, `uc`).
- `IMPLEMENTIERT` 51 Präfixe, innerhalb des GA eindeutig (z. B. `gt` Aufgabe, `gh` Helfer, `ei` Einsatz, `pk` Pack, `ko` Kosten, `grp` Gruppe). Test: `tests/Util/GrossanlassIdGeneratorTest.php`.

## Datenmodell

- `IMPLEMENTIERT` (Neuaufbau Task 5, Teil «Vergabe», 2026-10-26) Neue IDs vergibt der Doctrine-Listener `EventListener/IdGeneratorSubscriber` beim Speichern (`prePersist`) über `Util/Id/EntityIdFactory` (Register + Jahresregel); Entities ausserhalb des Registers behalten ihren Schlüssel. Der frühere Subscriber war über das Tag `doctrine.event_subscriber` nie im Event-Manager registriert (deshalb setzte der Code überall selbst IDs); jetzt registriert ihn das Attribut `#[AsDoctrineListener]`, abgesichert durch `tests/Wiring/IdGeneratorListenerWiringTest.php`. Entfernt: `GrossanlassIdGenerator`, `IdGenerator::generate12*/generate13*/generateUnique*/generateForEntity`, die Befehle `TestIdGeneratorCommand` und `UpdateUserIdsCommand`, ca. 370 explizite `setId(…)`-Aufrufe und die ID-Parameter von 20 Entity-Konstruktoren. `IdGenerator::isValid()` prüft das Muster (3 Buchstaben + 17 Zeichen); `IdGenerator::generate()` bleibt nur für technische Kennungen ohne Entity (Dateinamen).
- `IMPLEMENTIERT` Regeln für Code, der die ID vor dem Speichern braucht: Entities mit Jahresregel (`event`, `created`, `booking`, `activity`) erst nach dem Setzen von Department bzw. Elternobjekt persistieren (das Jahr kommt aus dem Department); die ID eines noch nicht gespeicherten Objekts liefert `IdGenerator::idOrNull()`; Fremdschlüsselspalten, die ein neues Objekt referenzieren, werden beim Speichern nachgezogen (`User::syncProfileId`, `ExternalIdentity::syncUserId`). Unit-Tests mit gemocktem EntityManager rufen den Listener über `tests/Support/IdAssigningPersist.php` auf.
- `IMPLEMENTIERT` (Neuaufbau Task 4) Alle ID- und Fremdschlüsselspalten der Entities sind `VARCHAR(25)` (kein `columnDefinition`, keine `fixed`-Option); Prüfung: `tests/Entity/EntityIdMappingTest.php`. Reine Hash-Spalten bleiben `CHAR(64)` (`fixed`). `PublicCode.entity_id`, `PublicFoundItemMessage.batch_id`, `PrintTaskItem.entity_id` ebenfalls 25; mehrtypige Verweise (`AuditEvent.entity_id`, `DemoSeedRecord.entity_id`) und Fremdsystem-IDs (Gmail, MiData) behalten ihre Länge. Vergabe und `isValid()` folgen in Task 5.
- `IMPLEMENTIERT` (vor Task 4) ID-Spalten der Entities (Zählung der `#[ORM\Id]`-Definitionen in `backend/src/Entity/`): überwiegend `CHARACTER(12)`; 32 Entities mit `CHARACTER(13)` (z. B. `MaterialBatch`, `ActivityItem`, `ActivityPackItem`, `WorkshopTicket`, `AccountingBooking`, `AuditEvent`); wenige Entities ohne festes 12/13-Format sind nicht einzeln geprüft.
- `IMPLEMENTIERT` Fremdschlüssel übernehmen die Länge der Ziel-ID (`department_id` z. B. `CHARACTER(12) NOT NULL`).

## Invarianten

- Eine einmal vergebene ID ändert sich nie; IDs erscheinen nie in öffentlichen QR-URLs ([02](./02_Public-Codes-und-QR.md#invarianten)).
- Spaltenlänge und Format müssen zusammenpassen: Entities mit `CHARACTER(13)` müssen ihre ID explizit im 13er-Format setzen oder in der Transaktionsliste stehen; sonst würde der Subscriber 12 Zeichen in eine 13er-Spalte schreiben.
- Präfixe sind kein globaler Typ-Schlüssel: dasselbe Präfix kommt in verschiedenen Formaten vor (`pk` = `ActivityPackItem` 13-stellig und GA-Pack 12-stellig; `pc` = `PublicCode`-ID 12-stellig und `ActivityPackContainer` 13-stellig). Der Typ einer ID ergibt sich aus der Tabelle, nicht aus dem Präfix.
- Neue Entity mit gleichem Kurznamen wie ein Eintrag der Transaktionsliste erhält automatisch das 13er-Format.

### Neue Entity

1. Stammdaten: ID-Spalte `CHARACTER(12)`, Strategie `NONE`, Subscriber vergibt die ID.
2. Bewegungsdaten: `CHARACTER(13)`, ID explizit mit `generate13Unique()` (eigenes, im Kontext eindeutiges Präfix) setzen.
3. Grossanlass: Präfix in `GrossanlassIdGenerator` ergänzen und `unique()` verwenden.

## Fehlerfälle und Risiken

| Fall | Verhalten |
| --- | --- |
| Kollision mit DB-Prüfung | neuer Versuch; nach 10/20/50 Versuchen `RuntimeException` |
| Kollision ohne DB-Prüfung (Subscriber, `generate13()`) | Primärschlüsselverletzung beim Speichern |
| Präfix zu lang (`generate12WithPrefix`) | `InvalidArgumentException` |
| Präfix nicht 2 Zeichen (`generate13`) | `InvalidArgumentException` |
| Public Code mit < 10 Bytes | `InvalidArgumentException` |

- `IMPLEMENTIERT` Rechnerisches Risiko: 13er-IDs haben je Präfix und Jahr 2^28 ≈ 268 Mio. Werte. Ohne DB-Prüfung (`generate13()`, u. a. für Chargen `ba`) liegt die Kollisionswahrscheinlichkeit bei n IDs pro Jahr bei etwa n² / 5,4 × 10^8 (1 000 IDs ≈ 0,2 %, 10 000 IDs ≈ 17 %). Eine Kollision führt zu einem fehlgeschlagenen Speichern, nicht zu Datenvermischung. Tatsächliche Mengen pro Jahr sind nicht erhoben.

## Tests

Am 2026-10-26 ausgeführt, grün: `tests/Util/Id/IdRegistryTest.php` (jede Entity in Register oder Ausnahmen, Präfixe eindeutig und nach Bereichsschema, reservierte Präfixe frei), `IdGeneratorV2Test.php` (Länge 20, Jahr in der ID, 1 Mio. IDs ohne Duplikat), `IdYearResolverTest.php` (Jahresregeln inkl. Demo-Uhr und Fallback Aktivität), `IdYearResolverReachabilityTest.php` (alle Entities mit Regel «Anlass»/«Aktivität» erreichen ihre Quelle).

Der frühere Test `tests/Util/GrossanlassIdGeneratorTest.php` und der Befehl `TestIdGeneratorCommand` sind mit dem alten Generator entfallen (Ersatz: `tests/Util/Id/*`, `tests/EventListener/IdGeneratorSubscriberTest.php`).

Lücken: keine Tests für `IdGenerator` (Formate, Längen, Kollisionswiederholung, Public-Code-Entropie) und `IdGeneratorSubscriber` (Strategiewahl, gesetzte IDs bleiben).

## Entscheidungen und Geplantes

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-25) IDs werden zentral generiert; längere Formate mit ungefähr 20 Zeichen werden geprüft; bei Chargen bleibt das zeitbezogene ID-Format erhalten. Zielbild, Umsetzung offen (eigenes Architekturthema).
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-25) Formatfamilie «Typ-Präfix + Zufall»: Präfix je Entity-Typ eindeutig (Register), danach Zufall in Base32 (Kleinbuchstaben, ohne verwechselbare Zeichen); Chargen mit Präfix + Jahr + Zufall. Da keine produktiven Daten bestehen, werden bestehende IDs nicht übernommen (Neuaufbau).
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-25) Generierte IDs haben 20 Zeichen; die Datenbankspalten erhalten Reserve statt fester Länge (Vorschlag: `VARCHAR(25)`, keine `CHARACTER(n)`-Auffüllung). Validierung prüft das Muster, nicht eine feste Länge.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-25) Überall, wo ein Jahr fachlich feststeht (Department und Grossanlass), enthält die ID das Jahr: u. a. Rechnungen, Historien, Bewegungen, Buchungen, Werkstatt.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-26) Einordnung:

| Mit Jahr | Typen (heutige Entity) |
| --- | --- |
| Material & Lager | Chargen (`MaterialBatch`), Material-/Chargen-Historie (`MaterialHistory`), Lagerzuordnung einer Charge (`BatchStorageAllocation`) |
| Aktivitäten | Historie, Positionen, Pack-/Rückgabepositionen, Schadensmeldungen, Überschuss, Nachschubwunsch, Fahrzeug, Packbehälter, Transporttouren, J+S-Bestellung (`Activity*`) |
| Werkstatt | Ticket und Historie (`WorkshopTicket`, `WorkshopTicketHistory`) |
| Buchhaltung | Buchungen, Budgetzeilen, Belege (`AccountingBooking`, `AccountingBudgetLine`) |
| Lieferanten, Druck, Fundsachen | Lieferungen und Positionen (`SupplierDelivery*`), Druckaufträge (`PrintTaskItem`), Fundmeldungen (`PublicFoundItemMessage`) |
| Sicherheit, Protokolle | `AuditEvent`, `SecurityAlertEvent`, `AdminJoinRequestEvent` |
| Grossanlass | Anfragen, Offerten, Bestellungen, Zusagen/Chargen (`DepartmentGrossanlassCommitment`), Bewegungen (`…ChargeMovement`), Kosten, Einsätze, Änderungswünsche, Protokolle (`…TaskEvent`, `…OrderEvent`, `…TourEvent`, `…DispatchEvent`, `…StaffingLog`, `…OrderArchiveLog`), externe Abrufe (`…ExternalRun`, `…ExternalPayload`, `…ExternalChange`) |

| Ohne Jahr (Stammdaten) | Typen |
| --- | --- |
| Organisation, Department, Benutzer, Profil, Gruppen, Rollen | Kernobjekte |
| Material, Vorlagen, Kombos und Optionen, Zubehör (`MaterialCombo*`, `MaterialRelatedAccessory` – heute 13-stellig) | Stammdaten |
| Lagerorte, Regale, Fächer, Adressen, GA-Orte, Karten | Stammdaten |
| Kostenstellen und Regeln (`AccountingCostCenter*` – heute 13-stellig) | Stammdaten (`ENTSCHIEDEN`, Entscheid PO 2026-10-25) |

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-25) Jahr in der ID gemischt: fachliches Jahr, wo es eindeutig feststeht und sich nicht ändert (Buchungen: Buchungsjahr; Grossanlass: Anlassjahr), sonst Entstehungsjahr nach Geschäftszeit (Historien, Protokolle, Chargen, Werkstatt). Die Regel je Typ wird im Präfix-Register festgehalten.
- `IMPLEMENTIERT` Verfügbare Quellen: Anlassjahr aus `department_grossanlass_config.planned_event_start` (Pflicht beim Anlegen, `GrossanlassDepartmentCreateService`); Geschäftszeit aus `Service/Clock/BusinessClock::now($department)` (berücksichtigt Demo-Uhr); Buchungsjahr heute über `IdGenerator::generate13UniqueForYear()`. Der heutige Generator nimmt sonst `date('Y')` (Systemzeit), nicht die Geschäftszeit.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-25) Präfixe sind englisch; ein dokumentiertes Register hält fest, welches Präfix welchen Typ bezeichnet (in diesem Dokument, gespiegelt im Code mit Test).

### Präfixe heute ausserhalb des Grossanlasses (Stand Code 2026-10-25)

- `IMPLEMENTIERT` Kein System: die meisten Department-Entities haben gar kein Präfix (12 Hex, z. B. Organisation, Department, Benutzer, Profil, Material, Aktivität, Adresse, Kategorie, Lagerorte).
- `IMPLEMENTIERT` 12 Zeichen mit Präfix: `grp` Gruppe, `pc` Public-Code-Eintrag, `pf` Nachricht (`InboxMessage`), `dpr` Display-Pairing.
- `IMPLEMENTIERT` 13 Zeichen mit 2-stelligem Präfix und Jahr: `ba` Charge, `hi` Material-Historie, `al` Lagerzuordnung, `ai` Aktivitätsposition, `ah` Aktivitäts-Historie, `pk` Packposition, `ri` Rückgabeposition, `ir` Schadensmeldung, `av` Aktivitätsfahrzeug, `ps` Pack-Sitzung, `rw` Nachschubwunsch, `sr` Überschussmeldung, `tt`/`ti` Transporttour/-position, `pc` Packbehälter, `pi` Packbehälter-Position, `jo`/`ji` J+S-Bestellung/-Position, `cc` Kombo-Komponente, `op`/`og` Kombo-Option/-Gruppe, `dt` Options-Delta, `ra` Zubehör, `pt` Druckauftrag, `wt`/`wh` Werkstatt-Ticket/-Historie, `ae` Audit-Ereignis, `se` Sicherheitsereignis, `kb` Buchung, `bg` Budgetzeile, `ks` Kostenstelle, `kr` Kostenstellen-Regel.
- `IMPLEMENTIERT` Mängel: Sprache gemischt (`ks`, `kr`, `kb` deutsch); `pc` doppelt (Public-Code 12-stellig, Packbehälter 13-stellig); `pk` doppelt (Packposition, GA-Pack); Stammdaten (Kombos, Zubehör, Kostenstellen) im Jahresformat.

### Präfix-Register (Entscheid PO, 2026-10-26)

`ENTSCHIEDEN` (Entscheid PO, 2026-10-25) Bereich + Typ, englisch, 3 Kleinbuchstaben; erstes Zeichen = Bereich: `o` organisation, `m` material and storage, `a` activity, `w` workshop, `f` finance, `g` Grossanlass, `p` public/print/display, `s` system/security, `x` supplier. `ENTSCHIEDEN` (Entscheid PO, 2026-10-26) Die Zuordnung je Entity und die Jahresregel gelten wie unten aufgeführt. Jahr: `nein` = Stammdaten; `Entstehung` = Entstehungsjahr nach Geschäftszeit; `Buchung` = Buchungsjahr; `Anlass` = Anlassjahr des Grossanlasses; `Aktivität` = Jahr, in dem die Aktivität stattfindet. Geprüft: 142 Präfixe eindeutig, mit 18 Ausnahmen alle 160 Entities abgedeckt. Reserviert (nicht neu vergeben): `gac`, `gcf`, `gma`, `gpf` (siehe Ausnahmen).

| Präfix | Bedeutung (en) | Entity | Jahr |
| --- | --- | --- | --- |
| `act` | activity | `Activity` | Aktivität |
| `ahi` | activity history | `ActivityHistory` | Entstehung |
| `aip` | activity item | `ActivityItem` | Aktivität |
| `air` | issue report | `ActivityIssueReport` | Entstehung |
| `aji` | J+S order item | `ActivityJsOrderItem` | Aktivität |
| `ajo` | J+S order | `ActivityJsOrder` | Aktivität |
| `apb` | pack container item | `ActivityPackContainerItem` | Aktivität |
| `apc` | pack container | `ActivityPackContainer` | Aktivität |
| `api` | pack item | `ActivityPackItem` | Aktivität |
| `aps` | pack session presence | `ActivityPackSessionPresence` | Entstehung |
| `ari` | return item | `ActivityReturnItem` | Aktivität |
| `arw` | replenishment wish | `ActivityReplenishmentWish` | Aktivität |
| `asr` | surplus report | `ActivitySurplusReport` | Entstehung |
| `ati` | transport tour item | `ActivityTransportTourItem` | Aktivität |
| `att` | transport tour | `ActivityTransportTour` | Aktivität |
| `ave` | activity vehicle | `ActivityVehicle` | Aktivität |
| `faf` | acquisition follow-up | `AccountingAcquisitionFollowUp` | Entstehung |
| `fbk` | booking | `AccountingBooking` | Buchung |
| `fbl` | budget line | `AccountingBudgetLine` | Buchung |
| `fcc` | cost centre | `AccountingCostCenter` | nein |
| `fcr` | cost centre rule | `AccountingCostCenterRule` | nein |
| `gbu` | budget | `DepartmentGrossanlassBudget` | Anlass |
| `gch` | charge (commitment) | `DepartmentGrossanlassCommitment` | Anlass |
| `gco` | cost | `DepartmentGrossanlassCost` | Anlass |
| `gcr` | change request | `DepartmentGrossanlassChangeRequest` | Anlass |
| `gde` | dispatch event | `DepartmentGrossanlassDispatchEvent` | Entstehung |
| `gdy` | dependency | `DepartmentGrossanlassDependency` | nein |
| `gei` | allocation (Einsatz) | `DepartmentGrossanlassEinsatz` | Anlass |
| `gff` | form field | `ActivityGrossanlassRoundFormField` | nein |
| `ggs` | group share | `DepartmentGrossanlassGroupShare` | nein |
| `gha` | helper availability | `DepartmentGrossanlassHelperAvailability` | nein |
| `ghe` | helper | `DepartmentGrossanlassHelper` | nein |
| `gin` | inquiry | `DepartmentGrossanlassInquiry` | Anlass |
| `gmp` | map | `DepartmentGrossanlassMap` | nein |
| `gmu` | unmatched mail | `DepartmentGrossanlassGmailUnmatched` | Entstehung |
| `gmv` | charge movement | `DepartmentGrossanlassChargeMovement` | Anlass |
| `goe` | order event | `DepartmentGrossanlassOrderEvent` | Entstehung |
| `gol` | order archive log | `DepartmentGrossanlassOrderArchiveLog` | Entstehung |
| `gpa` | participant | `DepartmentGrossanlassParticipant` | nein |
| `gpc` | procurement category | `ActivityGrossanlassProcurementCategory` | nein |
| `gpi` | pack line | `DepartmentGrossanlassPackLine` | Anlass |
| `gpk` | pack | `DepartmentGrossanlassPack` | Anlass |
| `gpl` | place | `DepartmentGrossanlassPlace` | nein |
| `gpn` | procurement need line | `ActivityGrossanlassProcurementLine` | Anlass |
| `gpo` | purchase order | `ActivityGrossanlassProcurementOrder` | Anlass |
| `gqu` | quote | `ActivityGrossanlassProcurementQuote` | Anlass |
| `grd` | planning round | `ActivityGrossanlassRound` | nein |
| `grf` | round form | `ActivityGrossanlassRoundForm` | nein |
| `gsa` | staffing assignment | `DepartmentGrossanlassStaffingAssignment` | nein |
| `gsc` | sub camp | `DepartmentGrossanlassUnterlager` | nein |
| `gsh` | guest share | `DepartmentGrossanlassGuestShare` | Anlass |
| `gsk` | skill | `DepartmentGrossanlassSkill` | nein |
| `gsl` | staffing log | `DepartmentGrossanlassStaffingLog` | Entstehung |
| `gsn` | staffing need | `DepartmentGrossanlassStaffingNeed` | nein |
| `gst` | tour stop | `DepartmentGrossanlassTourStop` | Anlass |
| `gte` | task event | `DepartmentGrossanlassTaskEvent` | Entstehung |
| `gti` | tour item | `DepartmentGrossanlassTourItem` | Anlass |
| `gtk` | task | `DepartmentGrossanlassTask` | nein |
| `gto` | tour | `DepartmentGrossanlassTour` | Anlass |
| `gtp` | task step | `DepartmentGrossanlassTaskStep` | nein |
| `gtv` | tour event | `DepartmentGrossanlassTourEvent` | Entstehung |
| `gvn` | vehicle need | `DepartmentGrossanlassVehicleNeed` | Anlass |
| `gwc` | workshop case | `DepartmentGrossanlassWorkshopCase` | Anlass |
| `gwl` | wish line | `ActivityGrossanlassWishLine` | nein |
| `gwr` | wish response | `ActivityGrossanlassWishResponse` | nein |
| `gwv` | wish response value | `ActivityGrossanlassWishResponseValue` | nein |
| `gxc` | external change | `DepartmentGrossanlassExternalChange` | Entstehung |
| `gxe` | external record | `DepartmentGrossanlassExternalRecord` | nein |
| `gxp` | external payload | `DepartmentGrossanlassExternalPayload` | Entstehung |
| `gxr` | external run | `DepartmentGrossanlassExternalRun` | Entstehung |
| `gxs` | external source | `DepartmentGrossanlassExternalSource` | nein |
| `mal` | storage allocation | `BatchStorageAllocation` | Entstehung |
| `mba` | batch | `MaterialBatch` | Entstehung |
| `mca` | category | `Category` | nein |
| `mcc` | combo component | `MaterialComboComponent` | nein |
| `mcd` | combo option delta | `MaterialComboOptionDelta` | nein |
| `mcg` | combo option group | `MaterialComboOptionGroup` | nein |
| `mco` | combo option | `MaterialComboOption` | nein |
| `mhi` | material history | `MaterialHistory` | Entstehung |
| `min` | inventory task | `InventoryTask` | Entstehung |
| `mit` | material item | `MaterialItem` | nein |
| `mra` | related accessory | `MaterialRelatedAccessory` | nein |
| `mrk` | storage rack | `StorageRack` | nein |
| `msl` | storage slot | `StorageSlot` | nein |
| `mta` | template accessory | `MaterialTemplateRelatedAccessory` | nein |
| `mtc` | template component | `MaterialTemplateComponent` | nein |
| `mtd` | template option delta | `MaterialTemplateOptionDelta` | nein |
| `mtg` | template option group | `MaterialTemplateOptionGroup` | nein |
| `mto` | template option | `MaterialTemplateOption` | nein |
| `mtp` | material template | `MaterialTemplate` | nein |
| `mve` | department vehicle | `DepartmentVehicle` | nein |
| `oad` | address | `Address` | nein |
| `oae` | admin join request event | `AdminJoinRequestEvent` | Entstehung |
| `oaj` | admin join request | `AdminJoinRequest` | Entstehung |
| `ocp` | calendar period | `DepartmentCalendarPeriod` | nein |
| `odp` | department | `Department` | nein |
| `oea` | email alias | `UserEmailAlias` | nein |
| `oei` | external identity | `ExternalIdentity` | nein |
| `oes` | external structure identity | `ExternalStructureIdentity` | nein |
| `ogr` | group | `Group` | nein |
| `ojr` | join request | `JoinRequest` | Entstehung |
| `omc` | MiData membership candidate | `MiDataMembershipCandidate` | nein |
| `omo` | MiData onboarding | `MiDataDepartmentOnboarding` | nein |
| `opr` | profile | `Profile` | nein |
| `org` | organisation | `Organisation` | nein |
| `ost` | department setting | `DepartmentSetting` | nein |
| `ous` | user | `User` | nein |
| `pdb` | display block | `DepartmentDisplayBlock` | nein |
| `pdd` | display device | `DepartmentDisplayDevice` | nein |
| `pdm` | print device model | `PrintDeviceModel` | nein |
| `pdr` | display layout revision | `DepartmentDisplayLayoutRevision` | Entstehung |
| `pds` | display screen | `DepartmentDisplayScreen` | nein |
| `pfm` | found item message | `PublicFoundItemMessage` | Entstehung |
| `ply` | print layout | `PrintLayout` | nein |
| `pme` | print media | `PrintMedia` | nein |
| `ppc` | public code entry | `PublicCode` | nein |
| `ppq` | pairing request | `DisplayPairingRequest` | nein |
| `ppr` | print preset | `DepartmentPrintPreset` | nein |
| `ppt` | print task item | `PrintTaskItem` | Entstehung |
| `sae` | audit event | `AuditEvent` | Entstehung |
| `sds` | demo seed record | `DemoSeedRecord` | nein |
| `sim` | inbox message | `InboxMessage` | Entstehung |
| `smc` | MFA challenge | `MfaChallenge` | nein |
| `sob` | onboarding sandbox | `OnboardingSandboxState` | nein |
| `src` | recovery code | `UserRecoveryCode` | nein |
| `sse` | security alert | `SecurityAlertEvent` | Entstehung |
| `std` | trusted device | `TrustedDevice` | nein |
| `sto` | TOTP secret | `UserTotp` | nein |
| `wdr` | department repair template | `DepartmentRepairTemplate` | nein |
| `whi` | workshop ticket history | `WorkshopTicketHistory` | Entstehung |
| `wrt` | repair template | `RepairTemplate` | nein |
| `wtk` | workshop ticket | `WorkshopTicket` | Entstehung |
| `xci` | catalogue item | `SupplierCatalogItem` | nein |
| `xco` | supplier company | `SupplierCompany` | nein |
| `xdi` | delivery line | `SupplierDeliveryLine` | Entstehung |
| `xdl` | supplier delivery | `SupplierDelivery` | Entstehung |
| `xmc` | supplier template component | `SupplierMaterialTemplateComponent` | nein |
| `xmd` | supplier option delta | `SupplierMaterialTemplateOptionDelta` | nein |
| `xmg` | supplier option group | `SupplierMaterialTemplateOptionGroup` | nein |
| `xmo` | supplier template option | `SupplierMaterialTemplateOption` | nein |
| `xmt` | supplier template | `SupplierMaterialTemplate` | nein |
| `xrt` | supplier repair template | `SupplierRepairTemplate` | nein |

| Ohne eigenes Präfix | Grund |
| --- | --- |
| `ActivityGrossanlassConfig` | Schlüssel = Fremdschlüssel `activity_id` (1:1); Präfix `gac` reserviert |
| `ActivityGrossanlassProcurementFinance` | Schlüssel = Fremdschlüssel `department_id` (1:1); Präfix `gpf` reserviert |
| `DepartmentGrossanlassConfig` | Schlüssel = Fremdschlüssel `department_id` (1:1); Präfix `gcf` reserviert |
| `DepartmentGrossanlassGmailAccount` | Schlüssel = Fremdschlüssel `department_id` (1:1); Präfix `gma` reserviert |
| `ActivityGrossanlassProcurementLineWish` | zusammengesetzter Schlüssel |
| `DepartmentGrossanlassBudgetArea` | zusammengesetzter Schlüssel |
| `DepartmentGrossanlassGroupHelperNeed` | zusammengesetzter Schlüssel |
| `DepartmentGrossanlassMailTemplate` | zusammengesetzter Schlüssel |
| `DepartmentGrossanlassPlaceGroup` | zusammengesetzter Schlüssel |
| `DepartmentGrossanlassTaskHelperNeed` | zusammengesetzter Schlüssel |
| `DepartmentGrossanlassUserCard` | zusammengesetzter Schlüssel |
| `GroupMembership` | zusammengesetzter Schlüssel |
| `Membership` | zusammengesetzter Schlüssel |
| `RefreshToken` | Bundle-Entity (gesdinet) |
| `SitePage` | Schlüssel = Slug |
| `SupplierMembership` | zusammengesetzter Schlüssel |
| `UserDriveLicense` | Schlüssel = user_id (1:1) |
| `UserSession` | UUID (Sitzungs-ID im JWT) |

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-26) Entities, deren einziger Primärschlüssel zugleich Fremdschlüssel einer 1:1-Beziehung ist, erhalten keine eigene ID; ihr Schlüssel folgt dem Format des übergeordneten Datensatzes.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-26) Jahr «Aktivität»: Jahr von `usage_start`, sonst `planning_start`, sonst Entstehungsjahr nach Geschäftszeit; beim Anlegen festgeschrieben, spätere Datumsänderungen ändern die ID nicht.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-25) Aktivitäten und ihre fachlichen Einträge (Positionen, Pack-/Rückgabe, J+S-Bestellung, Behälter, Touren, Fahrzeuge, Nachschub) tragen das Jahr, in dem die Aktivität stattfindet. Historie, Schadensmeldung, Überschussmeldung und Pack-Sitzung bleiben nach der allgemeinen Regel beim Entstehungsjahr.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-25) GA-Planungsobjekte (Runden, Wünsche, Aufgaben `gtk`, Helfer, Personalbedarf, Orte, Karten) sind Stammdaten des Anlasses und tragen kein Jahr.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-25) Die 295 Migrationen werden durch ein neues Ausgangsschema (aus den Entities, mit neuen Spaltentypen) ersetzt; alte Migrationen werden archiviert, alle Datenbanken neu aufgebaut.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-25) Die Seeds und Demodaten für Grossanlass und Department werden auf das neue ID- und Rollenformat umgestellt und bleiben erhalten; sie sind die Grundlage für den Neuaufbau.
- `IMPLEMENTIERT` Ausgangslage Seeds: Szenarien finden ihr Department über `department.demo_scenario_key`, nicht über feste IDs (`Service/Demo/Scenario/DemoScenarioIdentity.php`); IDs der Seed-Daten sind zufällig. Reproduzierbare QR-Codes erzeugt `Service/Demo/DemoStableCodes.php` (Hash aus Szenario und Seed-Schlüssel; GA-Codes 12 Zeichen mit Präfix, Lager-QR 14 Zeichen Base64url) – abhängig vom QR-Format ([02](./02_Public-Codes-und-QR.md)). Umfang: `Service/Demo/` (Szenarien, Organisation-Seeder, Ledger `DemoSeedRecord`), `Service/Bootstrap/Demo*`, Befehle `Demo*Command` (zusammen gut 6 000 Zeilen in Seedern und Szenarien).
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-26) Die Zuordnung je Typ zu fachlichem Jahr oder Entstehungsjahr ist mit der Spalte «Jahr» des Präfix-Registers festgelegt.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-25) Dimensionierungsziel: ca. 6 Organisationen mit je ca. 900 Departments (≈ 5 400), je Department ca. 150 Materialien (≈ 810 000) und ca. 80 Aktivitäten (≈ 432 000), dazu ca. 10 Grossanlässe.
- `IMPLEMENTIERT` (Berechnung 2026-10-25) Kollisionswahrscheinlichkeit nach Geburtstagsformel: heutiges Chargenformat (28 Bit je Präfix und Jahr) bei 1 Mio. Chargen pro Jahr ≈ 100 % (praktisch sicher Kollisionen); heutige Stammdaten (48 Bit) bei 10 Mio. IDs ≈ 16 %; neues Format Chargen (65 Bit je Jahr) bei 10 Mio. pro Jahr ≈ 1,4 × 10⁻⁶; neues Format Stammdaten (85 Bit) bei 100 Mio. IDs ≈ 1,3 × 10⁻¹⁰.

- `IMPLEMENTIERT` (Klassenkommentare) 12-stellige Stammdaten-IDs, 13-stellige Bewegungs-IDs mit Jahr, GA-IDs «immer 12 Zeichen über den zentralen IdGenerator mit festem Präfix pro Entitätstyp». Eine ausdrückliche PO-Entscheidung dazu ist nicht dokumentiert.

## Offen

- `UNKLAR` Bereinigung der Transaktionsliste: 17 der 27 Einträge haben keine Entity (z. B. `Order`, `Loan`, `Event`, `MaterialStockLedger`); 22 Entities mit 13er-ID stehen nicht in der Liste und setzen ihre ID explizit. Ob die Liste bereinigt oder vervollständigt werden soll, ist nicht entschieden (keine Änderung bestehender IDs).
- `UNKLAR` Ob `generate13()` ohne DB-Prüfung für Chargen (`ba`) bei den erwarteten Mengen ausreicht.
- `UNKLAR` Nicht genutzte Funktion `generateWithPrefix()`.
