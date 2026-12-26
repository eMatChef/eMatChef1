# BusinessClock im Demo-System

**Stand:** 8. Oktober 2026. Konzeptsicht auf die BusinessClock als **allgemeine Department-Funktion**. Technische Details (Auflösung, Datenmodell, REST-API, Frontend, migrierte Stellen, Seed-/Reset-Commands) stehen **nur** in [../grossanlass/business-clock.md](../grossanlass/business-clock.md) und werden hier nicht kopiert. Bei Abweichungen gilt jene Datei bzw. der Code.

Übersicht: [README.md](./README.md) · Marken **IST / TEILWEISE / SOLL / OFFEN** wie dort.

## 1. Grundsatz

| Department | Zeit | Marke |
| --- | --- | --- |
| Normales Department | reale Zeit | **IST** |
| Demo-Department | reale Zeit plus isolierter Demo-Offset | **IST** |

Die Clock gehört zum **Department**, nicht zum Grossanlass. Die Uhr läuft nach einem Zeitsprung weiter (Offset statt eingefrorener Zeit). Es gibt keinen globalen Offset; mehrere Demo-Departments sind unabhängig.

## 2. Fachzeit vs. reale Systemzeit

| Begriff | Verwendet für |
| --- | --- |
| **Reale Systemzeit** | JWT, OAuth, Sessions, TOTP, Token-Ablauf, Rate-Limits, technische Security, Audit (`created_at`/`updated_at`). Läuft **nie** über die BusinessClock. |
| **Fachzeit (BusinessClock)** | zeitabhängige Fachlogik: heute/morgen/überfällig, Planungsfenster, Fristen, laufende und kommende Vorgänge, zeitabhängige Übersichten |

Sicherheitsrelevante Zeiten bleiben immer reale Systemzeit (**IST**).

## 3. Verändert keine Daten

Die BusinessClock verändert keine historischen Datenbankzustände. Ein Zeitsprung erfindet insbesondere keine Materialbewegung, keine Rückgabe und keine Aufgabenerledigung. Die Unterscheidung gespeichert / berechnet / geplant steht in [SEED-KONZEPT.md §5](./SEED-KONZEPT.md#5-zeitstrahl).

## 4. Zeitreise

- **IST:** Header-Popover (`ClockControl.vue`), nur bei `can_travel = true`, für jedes Department. Berechtigung serverseitig: Department-Mitglied und (Demo-Modus oder Kernel ≠ prod). Normales Department: keine Zeitreise. Details: [business-clock.md](../grossanlass/business-clock.md).
- **IST (Event 2027):** Das Szenario `grossanlass-event` hat einen festen Ausgangspunkt aus dem Katalog (04.04.2027 16:00, `grossanlass.clockOrigin`, lokale Veranstaltungszeit). Der Seed setzt ihn **einmalig** bei der Erstinitialisierung (Ledger-Eintrag `grossanlass-event:clock`) und verstellt eine danach vom Benutzer gesetzte Uhr nie. Das Popover bietet eine **Schnellwahl** (`presets` aus `GET /api/departments/{id}/clock`; im Event feste Zeitpunkte aus der Department-Einstellung `demo_clock_presets`, mitten in Aufbau, Event und Abbau; ohne Einstellung aus Anlasszeitraum und Fixen Daten abgeleitet) und nutzt dieselben Datum-/Zeitfelder (`EDateField`, `ETimeField`) wie die GA-Stammdaten. Sprünge werden auf der Wandzeit gerechnet (kein Sommerzeitversatz). Details: [SEED-KONZEPT.md §7.13](./SEED-KONZEPT.md#713-gemeinsame-demo-organisation-und-event-inhalt-ist-katalog-20261010).
- **IST (Event 2027, Zeitsprünge):** Ein Zeitsprung (Schnellwahl, Eingabe, ±1 h/±1 Tag, Zurücksetzen) ändert nur die Uhr des Departments und löst nichts aus: keine Bestellung, keine Bestandsbuchung, keine Materialbewegung. `DemoSharedOrganisationEventIntegrationTest::testProcurementFlowToTheSiteRunsThroughTheServicesAndClockJumpsBookNothing` springt durch alle Schnellwahl-Zeitpunkte und vergleicht den Datenstand. Der Anlasszeitraum (19.05.2027 13:00 – 23.06.2027 12:00) und die drei Phasen sind feste Wandzeiten und werden nie aus der Uhr berechnet.
- **IST:** Zurücksetzen stellt den Ausgangspunkt des Szenarios her (nicht Offset 0), sofern ein Resolver existiert; sonst reale Zeit. Ein Szenario liefert seinen Ausgangspunkt über `ClockOriginResolverInterface`.
- **TEILWEISE:** Normales Demo-Department hat Offset, aber keinen Resolver ([scenarios/DEPARTMENT.md](./scenarios/DEPARTMENT.md)).
- **IST (Phase 1):** `ScenarioClockOriginResolver` liefert den Ausgangspunkt für Departments mit `demo_scenario_key`; Event und Camp delegieren vorläufig an den bisherigen Grossanlass-Ausgangspunkt, Materialverwaltung hat noch keinen. `GrossanlassClockOriginResolver` gilt nur noch für Departments ohne Schlüssel (bestehende Demo-Departments unverändert). Der Offset wird von keinem neuen Code gesetzt oder überschrieben.
- **SOLL (Seed-Architektur):** Jedes der drei Demo-Szenarien (`materialverwaltung`, `grossanlass-event`, `grossanlass-camp`) hat eine **eigene** Uhr am eigenen Department mit eigenem Ausgangspunkt. Der heutige `GrossanlassClockOriginResolver` (gilt für jedes Grossanlass-Department gleich) wird durch einen Resolver ersetzt, der pro Szenario-Schlüssel delegiert ([SEED-KONZEPT.md §7.2](./SEED-KONZEPT.md#72-szenario-interface)). Seed-Sync setzt den Offset nur bei fehlendem Offset und verstellt nie eine laufende Uhr; Szenario-Reset setzt die Uhr auf den Ausgangspunkt; Clock-Reset im Header ändert **nur** die Zeit ([SEED-KONZEPT.md §7.6–§7.7](./SEED-KONZEPT.md#76-sync-semantik)).
- **Bekannte Eigenschaft (IST):** Die Demo-Uhr läuft nach dem Setzen in Echtzeit weiter und überholt den Seed-Zeitstrahl (Befund P14 in [SEED-KONZEPT.md §3.1](./SEED-KONZEPT.md#31-ist-probleme)); Clock-Reset stellt den Ausgangspunkt wieder her.
- **SOLL:** Phasen-Schnellsprünge im Header (z. B. «Aufbau», «Anlassbetrieb», «Rückbau») über denselben `PUT …/clock`, sobald der Zeitstrahl ([SEED-KONZEPT.md §5](./SEED-KONZEPT.md#5-zeitstrahl)) existiert.
- **IST (Zeitleiste, Stand 2026-10-29, ungeprüft durch PO):** Hat das Szenario des Seed-Departments eine Zeitleiste (alle vier Szenarien: Event, Camp, Einrichtung, Materialverwaltung), spielt ein Sprung vorwärts die fehlenden Schritte bis zum Zielzeitpunkt über die echten Dienste ab (`DemoTimelineJump`, `DepartmentClockController`). Ein Sprung hinter bereits abgespielte Schritte (auch «Zurücksetzen» der Uhr) antwortet mit 409 und `rewind_required`; das Frontend zeigt eine Warnung, erst nach Bestätigung (`confirm_rewind`) wird das Szenario auf den Seed zurückgesetzt und bis zum Ziel neu abgespielt, eigene Änderungen im Demo-Department gehen verloren. Erreichte Schritte bei von selbst laufender Uhr spielt der Befehl `app:demo:advance` ab (Scheduler-Eintrag offen), nie ein Seitenaufruf.
- **Bekannte Einschränkung (IST):** Eine Zeitreise remountet die aktuelle Route; ungespeicherte Formulare können verloren gehen.

## 5. Abdeckung der Fachlogik

| Aspekt | Marke |
| --- | --- |
| Migrierte Stellen (Planungsrunde, Beschaffungs-Fortschritt, Übersicht, Fahrkarte, Wunsch-Zeitraum, Pack-Freigabe) | **IST**, nur Grossanlass-Services |
| Zeitabhängige Logik ausserhalb Grossanlass (Aktivitäten, Ausleihe-Fristen, Inventur, Wartungsfälligkeit, Werkstatt-Erinnerungen, Retouren-Fälligkeit) | **SOLL**, je Stelle gegen den Code zu prüfen |
| Commands/Jobs mit Department-Kontext (z. B. `WorkshopOrderRemindersCommand`) | **SOLL**; Kontext muss explizit übergeben werden, sonst reale Zeit |

**OFFEN (Frage 8):** Welche Services normaler Departments sind zeitabhängig und migrieren auf die BusinessClock? Siehe [scenarios/DEPARTMENT.md](./scenarios/DEPARTMENT.md#8-offene-fragen).

## 6. Zeitzonen

**IST:** Demo- und Grossanlass-Zeiten sind **naive Wandzeit** (`YYYY-MM-DDTHH:mm:ss` ohne Zeitzone), wie `starts_at` und `planned_event_start`. Die API liefert `now` und `real_now` in dieser Form; der Header zeigt sie unverändert an, damit er mit den Backend-Vergleichen übereinstimmt. Der Offset ist die Differenz Zielzeit − reale Zeit (±5 Jahre). Ein `PUT` mit expliziter Zeitzone oder Offset im String (z. B. `…+00:00`) wird als absoluter Zeitpunkt gelesen; ohne Angabe gilt die PHP-Standardzeitzone des Servers, in der auch `real_now` formatiert wird.

**OFFEN (Frage 9):** Zeitzonen für öffentliche Seiten und Jobs sind nicht entschieden.
