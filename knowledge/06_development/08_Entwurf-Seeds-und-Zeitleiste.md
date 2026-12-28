# 08 Entwurf Seeds und Zeitleiste

Stand 2026-10-29, Chat A. Entwurf zu Plan Task 9 (Ergänzung) und Arbeitsvorrat Task 13, inzwischen grösstenteils gebaut (Stand 2026-12-18 im Abschnitt «Ist-Stand»). Fragen: [06](./06_Offene-Fragen.md).

## Ist-Stand (gemessen)

- `IMPLEMENTIERT` Vier Szenarien in `Service/Demo/Scenario/`: `GrossanlassEventScenario` (voll: Struktur, Jobs, Prozess, Logistik), `GrossanlassCampScenario` (nur Struktur, Uhr vorläufig wie Event), `GrossanlassSetupScenario` (Einrichtung, bewusst leer), `MaterialverwaltungScenario` (normales Department, nur Struktur). Inhalt aus `backend/data/seeds/dev-demo/organisations.json` (`scenarios.*`).
- `IMPLEMENTIERT` Der Event-Inhalt besteht aus drei Seed-Diensten (`DemoGrossanlassEvent{Jobs,Process,Logistics}SeedService`, zusammen rund 3400 Zeilen), die **einen** Zustand am Ausgangspunkt herstellen (Event: 04.04.2027 16:00). Sie schreiben Zeiten fest; ein Zeitsprung erfindet nichts (`BUSINESS-CLOCK.md` §3).
- `IMPLEMENTIERT` `BusinessClock` verschiebt nur Demo-Departments (`demo_mode`) oder, ausserhalb von prod, per Entwickler-Zeitreise; in prod wirkt ein Versatz an Nicht-Demo-Departments nicht. `DepartmentClockController` setzt die Uhr, `DemoSeedLedger` hält angewendete Seed-Schlüssel fest, `DemoEventResetter` stellt das Event zurück (nur Konsole `app:demo:reset`).
- `IMPLEMENTIERT` (Stand 2026-12-18) Alle vier Szenarien haben eine Zeitleiste im Katalog (`scenarios.<key>.timeline`) und lassen sich über die Uhr vor- und zurückspulen (`DemoTimelineJump`, Rückwärts nur nach Bestätigung): Event (Organisationsphase, Shop, Bildschirme; `DemoEventRewindIntegrationTest`), Camp (Shop, Bildschirm, Ressort «Sanität», Anreise-Hinweis; Reset `DemoCampResetter`, `DemoCampTimelineIntegrationTest`), Einrichtung (Ort, Ressort, Freigabe; Reset `DemoSetupResetter`, `DemoSetupTimelineIntegrationTest`), Materialverwaltung (sieben Lager und Anlässe von März 2027 bis August 2028, vom Entwurf bis zum Abschluss; `DemoDepartmentActivitiesIntegrationTest`). Jeder Szenario-Reset vergisst zuerst die abgespielten Schritte (`DemoTimelinePlayer::forgetSteps`); bei der Einrichtung fehlte das bis 2026-12-18, sodass nach dem Knopf im Demo-Balken Ort, Ressort und Freigabe beim Vorspringen nicht mehr kamen.
- `IMPLEMENTIERT` (Stand 2026-12-27) Sprungziele der Materialverwaltung: `DemoClockEvents` leitet je Lager die Zeitpunkte aus der Zeitleiste ab, `ClockControl.vue`/`ClockEventDialog.vue` zeigen je Lager einen Knopf mit Auswahlfenster und «Nächstes Ereignis». Nur lokal und auf Develop. Startseite, Aktivitätenliste und Esswaren-Ablauf nehmen «heute» aus der Demo-Uhr (`businessToday()`).
- `GEPLANT` Camp-Inhalt laut Tabelle unten (Lagerinfrastruktur, Zelte und Küche, Materialverteilung, Transporte, Retouren) ist noch nicht als Schritte gebaut; den Knopf im Demo-Balken gibt es nur für die Einrichtung (siehe «Knopf und Hard-Reset»).

## Entwurf: Seed als Zeitleiste

1. **Schritt** = `{ at, id, aktion, parameter }` im Katalog (`scenarios.<key>.timeline`, `at` als Wandzeit). Die Aktion ruft einen echten Dienst (zum Beispiel Wunsch einreichen, Bestellung auslösen, Wareneingang buchen, Fahrt freigeben) mit einem festen Seed-Benutzer als Akteur; Codes bleiben über `DemoStableCodes` reproduzierbar.
2. **Spieler** (`DemoTimelinePlayer`, neu): `syncTo(department, T)` wendet alle Schritte mit `at <= T` an, die im `DemoSeedLedger` (`<szenario>:step:<id>`) fehlen, in Zeitfolge; die `BusinessClock` steht während eines Schritts auf dessen `at`, damit die Dienste die richtigen Zeiten schreiben.
3. **Vorwärts** springen heisst: fehlende Schritte bis T abspielen. **Rückwärts** springen heisst: Szenario zurücksetzen (`supportsReset`, nur dieses Department) und bis T neu abspielen. Der Benutzer bekommt vor dem Rückwärtssprung eine Warnung, weil eigene Änderungen im Demo-Department verloren gehen.
4. **Einhängepunkt:** `DepartmentClockController` (Sprung, Schnellwahl, Zurücksetzen) ruft den Spieler nach `BusinessClock::travelTo`. Nur wenn `supportsTravel` und das Department einem Szenario gehört; normale Departments und prod ohne Demo ändern sich nicht.
5. **Prüfung:** `app:demo:verify` bekommt je Szenario die Zusicherung «Datenstand zu T = Datenstand der Schritte bis T»; der bestehende Test «Zeitsprünge buchen nichts» wird zum Test «Sprung vor und zurück ergibt denselben Stand».

Alternative (nicht empfohlen): alle Abfragen nach Gültigkeit filtern. Das ändert jede Abfrage und jede Tabelle mit Zeitbezug.

## Schritte je Szenario

| Szenario | Basis (vor dem ersten Schritt) | Schritte (Auszug, mit Zeitpunkt aus dem Katalog) |
| --- | --- | --- |
| Grossanlass Event | Struktur, Mitglieder, Ressorts, Stammdaten | Wünsche einreichen, Pläne bestätigen, Bestellungen, Wareneingang, Packen, Transporte, Aufbau, Event, Rückbau, Weiterverkauf |
| Grossanlass Camp | Struktur, Gruppen, Mitglieder | Lagerinfrastruktur, Zelte und Küche, Materialverteilung, Transporte, Retouren |
| Grossanlass Einrichtung | Struktur ohne Freigabe | Stammdaten ergänzen, Ressorts, Mitglieder, Freigabe (kein Material) |
| Normales Department | Struktur, Lager, Gruppen | Aktivität anlegen, Material buchen, Ausgabe, Rückgabe, Werkstatt, Inventur |

## Betroffene Dateien (per Code gemessen)

- Neu: `Service/Demo/Scenario/DemoTimelinePlayer.php` und `DemoTimelineStep.php`; `timeline`-Abschnitt im Katalog.
- Geändert: `DepartmentClockController`, `DemoScenarioInterface` (Zeitleiste lesen), `DemoEventResetter` und `DemoSetupResetter` (Reset je Szenario), `DemoScenarioRunner`, die drei Event-Seed-Dienste (Zustand am Ausgangspunkt wird zur Basis plus Schritte), Camp- und Material-Szenario (Inhalt ergänzen), `DemoVerifyCommand`.
- Tests: `DemoSharedOrganisationEventIntegrationTest` (Sprung-Test), neuer Zeitleisten-Test je Szenario.

## Offene Fragen

1. **Wie weit vor den Ausgangspunkt?** Der Event-Seed liefert heute den Zustand vom 04.04.2027. Optionen: (a) Basis = Zustand am Ausgangspunkt, davor sieht man nur die Struktur; (b) die drei Seed-Dienste werden in echte Schritte vor dem Ausgangspunkt zerlegt (grosser Umbau, 3400 Zeilen). Empfehlung: (a) zuerst, (b) nur für die Abschnitte, die der PO später vorführen will.
2. **Rückwärtssprung löscht eigene Änderungen im Demo-Department.** Empfehlung: Warnung mit Bestätigung; kein Zwischenspeichern.
3. **Reihenfolge:** Die Seeds laufen auf der neuen Datenbank; der Neuaufbau (Plan Task 10) bleibt beim PO. Bis dahin kann der Entwurf an `neuaufbau_test` und einer temporären Datenbank erprobt werden.

## Entscheid des Masters (2026-10-29)

Der Entwurf entspricht dem Wunsch des PO (Zeit nur an Seed-Departments, nur sehen, was zu diesem Zeitpunkt geschieht) und `knowledge/`. Freigegeben mit diesen Festlegungen:

1. **Weit vor dem Ausgangspunkt:** Option (a) für Aufbau, Event und Rückbau; **zusätzlich die Organisationsphase als echte Schritte** (Planung, Wünsche, Beschaffung, Helferpool, Disposition), weil sie als Erste produktiv wird (Ziel 2026-11-08) und der PO daran alle Abläufe mit der Uhr testen will. Das ist der Teil von (b), der nicht optional ist; die übrigen Abschnitte bleiben (a).
2. **Rückwärtssprung:** Warnung mit Bestätigung, kein Zwischenspeichern.
3. **Reihenfolge:** Spieler, Ledger und Tests zuerst auf `neuaufbau_test` oder einer temporären Datenbank; Seeds für Einrichtung und normales Department vor Camp und Event. Die Seeds laufen produktiv erst nach dem DB-Neuaufbau.
4. **Risiko beachten:** Ein Sprung spielt Schritte synchron ab; bei vielen Schritten Dauer messen und bei Bedarf als Hintergrundauftrag mit Fortschrittsanzeige ausführen.
5. **Hilfe:** Die Seiten, die den Zeitsprung bedienen, bekommen Schnellhilfe und Docs-Seite im selben Schritt.

## Entscheide des PO zur Zeitleiste (2026-10-29)

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-29) **Die Uhr läuft ab dem eingestellten Zeitpunkt weiter** (Versatz, nicht eingefroren). Die Schnellwahl-Knöpfe («6 Monate vor dem Anlass», «2 Monate vor dem Anlass», «im Aufbau», «während des Anlasses», «Rückbau» usw.) müssen sinnvoll sein: Vor dem Anlass sieht man nur die **Planung**, danach Aufgaben, Offerten und Beschaffung; **während des Anlasses** die Aufträge, Helfer und deren Aufgaben. Man soll so **alles durchspielen** können.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-29) **Demodaten werden beim Verlassen gelöscht bzw. auf den Seed zurückgesetzt.** (Gilt für Seed-Departments; was «Verlassen» genau heisst — Abmelden, Department wechseln, Inaktivität — legt Chat A im Entwurf fest.)
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-29) **Datenbank:** Der Neuaufbau von `mvdb_neu` darf wie vorgesehen ausgeführt werden; `mvdb` bleibt unangetastet.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-29) Die Seeds müssen die **Organisationsebene** abdecken (Organisation und Suborganisation mit ihren Admin-Kontexten), und die bereits auf docs.ematchef.ch (Testumgebung) veröffentlichten **Logins müssen funktionieren** (`demo-source.json`, `demo-accounts.json`; Seite «Testumgebung» wird nach dem Neuaufbau angepasst, Arbeitsvorrat Task 11).
- `UNKLAR` Auslöser, wenn die Zeit von selbst weiterläuft: Schritte, deren Zeitpunkt erreicht wird, müssen abgespielt werden, ohne dass ein Seitenaufruf schreibt (Seed-Konzept: «Browser-Reload: nur Daten laden, nie schreiben»). Vorschlag: ein Hintergrundlauf (Takt) nur für Seed-Departments. Entwurf durch Chat A.

## Ergänzung Chat A (2026-10-29): Umsetzungsstand und Festlegungen zu den Antworten des PO

- `IMPLEMENTIERT` (Stand 2026-10-29, ungeprüft durch PO) Gerüst in `Service/Demo/Scenario/`: `DemoTimelineStep`, `DemoTimelineAction` (Tag `app.demo_timeline_action`), `DemoTimelinePlan`, `DemoTimelinePlayer` (`steps`, `plan`, `syncTo`, `forgetSteps`). Test: `DemoTimelinePlayerIntegrationTest` (Reihenfolge, Uhr auf Schrittzeit, kein doppeltes Anwenden, Rückwärts braucht Reset, danach Neuabspielen). Noch nicht angebunden: Katalog-Prüfung des Abschnitts `timeline`, `DepartmentClockController`, Aktionen, Hintergrundlauf.
- `VORSCHLAG` «Verlassen» (Antwort PO 2): technisch **Abmelden und Department-Wechsel** setzen das Szenario auf den Seed zurück; Inaktivität nur als Zeitüberschreitung des Demo-Zugangs (Wert offen, Frage an den PO). Reset läuft über `DemoScenarioRunner::reset` samt `forgetSteps`. Gilt nur für Seed-Departments.
- `VORSCHLAG` Zeit läuft weiter (Antwort PO 1 und 5): Ein Seitenaufruf schreibt nie. Ein Befehl `app:demo:advance` (Scheduler, nur Seed-Departments mit Uhr) ruft `syncTo(Szenario, Department, Department-Zeit jetzt)` auf; erreichte Schritte werden dort abgespielt. Beim Zeitsprung per Schnellwahl ruft der Controller denselben Spieler synchron auf. Schnellwahl-Zeitpunkte bleiben die Katalogwerte; jeder braucht Schritte, die den gewünschten Stand zeigen (vor Anlass Planung, Aufgaben, Offerten, Beschaffung; im Anlass Aufträge, Helfer, Aufgaben).

## Korrektur: kein automatisches Zurücksetzen (Entscheid PO, 2026-10-29)

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-29) **Kein automatisches Zurücksetzen** beim Verlassen, und kein Auslöser nach Zeit oder Gerät. Die Frage 10 in [06](./06_Offene-Fragen.md) entfällt; die frühere Festlegung «Demodaten werden beim Verlassen zurückgesetzt» gilt nicht mehr.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-29) Im **gelben Banner** (Demo-Hinweis oben; Ort im Frontend ist noch zu bestimmen, Kandidaten `TopHeader.vue`, `ClockControl.vue`) gibt es einen **Knopf «Auf den Demo-Seed zurücksetzen»**.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-29) Das Zurücksetzen betrifft nur **Seed-Daten** (vom Seed verwaltete Einträge, `DemoSeedLedger`/`ManagedSeedApplier`). Legt ein Benutzer in der Demo-Organisation ein **eigenes Grossanlass- oder Department** an, **bleibt dieses bestehen**, bis ein **Admin einen Hard-Reset** ausführt, der auch solche Einträge entfernt.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-29) Ein Hard-Reset darf nur ein Admin auslösen (Rechte und Ablauf legt Chat A im Entwurf fest; destruktiv, daher vorher Freigabe des PO für die Ausführung in einer Umgebung).

## Ergänzung Chat A: Knopf und Hard-Reset (Entwurf, 2026-10-29)

- `IMPLEMENTIERT` Der Knopf existiert schon: `frontend/src/components/common/DemoResetControl.vue` im gelben Balken, Backend `DemoResetController`/`DemoResetService` (Status, Vorschau mit Plan-Hash, Ausführung mit Szenario-Bestätigung; Umgebungsschutz `DemoEnvironmentGuard`). Heute ist nur `grossanlass-setup` freigegeben (`DemoResetService::SUPPORTED`, Stand 2026-12-18); der Dialog zeigt den Plan der Einrichtung (Gruppen, Orte, Adressen, Beitrittsanfragen) und müsste für Camp und Event einen eigenen Plan bekommen. Kein neuer Ort im Frontend nötig.
- `VORSCHLAG` Umsetzung: `SUPPORTED` wächst mit jedem Szenario, dessen Resetter die Zeitleiste kennt. Jeder Resetter stellt Seed-Daten und Uhr (`BusinessClock::reset`) wieder her und ruft danach `DemoTimelinePlayer::forgetSteps`; die Zeitleiste spielt dann bis zur Ausgangszeit neu ab. Zurückgesetzt wird nur, was im Ledger steht; Fremdes bleibt (bestehendes Verhalten der Resetter).
- `VORSCHLAG` Hard-Reset: nur Konsolenbefehl `app:demo:hard-reset <szenario|all>`, Standard ist Vorschau (Plan und Plan-Hash), Ausführung nur mit `--execute --plan-hash=… --confirm=<szenario>`. Rechte: wer Konsolenzugriff auf die Umgebung hat (kein Knopf in der Oberfläche; die Administration löst ihn bei Bedarf über die Betreuung aus). Entfernt zusätzlich alle Grossanlass- und Departments in der Demo-Organisation ohne Ledger-Eintrag samt ihrer Daten (`DemoGrossanlassWipeService`-Weg), nie ausserhalb der Demo-Organisation, nie in Umgebungen, die `DemoEnvironmentGuard` sperrt. Pro Umgebung vorher Freigabe des PO. Offen für den PO: soll der Hard-Reset später auch als Knopf für Superadmins erscheinen?

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-29) Der **Hard-Reset** der Demo bleibt ein **Konsolenbefehl** (Vorschau, Plan-Hash, Bestätigung); kein Knopf für Superadmins.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-29) **Ja zum Neuaufbau von `mvdb_neu`** (nur `mvdb_neu`, `mvdb` bleibt), unter den vereinbarten Bedingungen: Tests grün, Integritäts-Check grün, geprüfte Sicherung.

## Entscheide des Masters zu den Fragen von Chat A (2026-10-29)

- `ENTSCHIEDEN` (Entscheid Master, 2026-10-29) **Auslöser fürs Abspielen** erreichter Schritte: Befehl `app:demo:advance` im Scheduler, nur für Seed-Departments mit Uhr; schreibt nie bei einem Seitenaufruf.
- `ENTSCHIEDEN` (Entscheid Master, 2026-10-29) **Reihenfolge der Zeitleisten:** Einrichtung, normales Department, Camp, Event. Für Department und Camp feste Daten im Katalog (`clockOrigin`) wie beim Event (2027); A wählt plausible Daten und führt sie hier auf, der PO sieht sie bei der Abnahme.
- `ENTSCHIEDEN` (Entscheid Master, 2026-10-29) **Nächste Aufgaben in dieser Reihenfolge, mit Messung:** Anbindung an `DepartmentClockController` (Sprung, Schnellwahl, Rückwärts mit Warnung), Dauer eines Sprungs messen (bei langer Dauer Hintergrundauftrag), Reset-Knopf mit `forgetSteps` für weitere Szenarien, E2E-Smoke der Zeitsprünge.

- `ENTSCHIEDEN` (Entscheid Master, 2026-10-29) Die Hilfe zur Uhr (Zeitsprung, Schnellwahl, Rückwärts mit Warnung, Reset) steht in der Docs-Seite «Testumgebung» (Arbeitsvorrat Task 11); die Uhr ist ein Bauteil der Kopfzeile und keine eigene Seite, daher keine eigene Schnellhilfe-Seite.

## Feste Daten der Szenarien (Chat A, Stand 2026-10-29, ungeprüft durch PO)

Alle Zeiten sind lokale Wandzeit und stehen im Katalog (`backend/data/seeds/dev-demo/organisations.json`), nie aus dem heutigen Datum berechnet.

| Szenario | Uhr beginnt | Anlasszeitraum | Zeitleiste (Schritte) |
| --- | --- | --- | --- |
| Normales Department | 2027-03-01 09:00 (`clockOrigin`) | – | noch keine, wartet auf Entscheid PO (Frage 31 = c) |
| Grossanlass Event | 2027-04-04 16:00 | 2027-05-19 13:00 bis 2027-06-23 12:00 (Aufbau bis 06-04, Durchführung bis 06-06, Abbau bis 06-23) | noch keine Schritte; Organisationsphase als Nächstes |
| Grossanlass Camp | 2027-05-12 09:00 | 2027-07-12 08:00 bis 2027-08-02 17:00 (Aufbau bis 07-17 10:00, Lagerbetrieb bis 07-31 12:00, Abbau bis 08-02) | 2027-05-20 Ressort «Sanität» mit Leitung `camp-bereich`; 2027-06-15 Anreise-Hinweis in den Notizen |
| Grossanlass Einrichtung | Anlassbeginn minus 5 Tage, 09:00 (relativ, kein festes Datum) | relativ zum Seed-Tag | +1 h Ort, +2 h Ressort mit Leitung, +1 Tag Freigabe (`after_origin`) |

Schnellwahl Camp: 5 Monate vorher 2027-02-12, 2 Monate vorher 2027-05-12, Aufbau 2027-07-14, Lagerbetrieb 2027-07-24, Abbau 2027-07-31 14:00, 2 Monate danach 2027-10-02. Das Camp hat einen Reset (`DemoCampResetter`: löscht Gruppen ausserhalb des Katalogs, Bildschirme, Shop-Angebote und Inbox, Uhr auf den Ausgangspunkt); ein Rückwärtssprung setzt nach der Rückfrage zurück und spielt bis zum Ziel neu ab. Die Tabelle oben ist der Stand vom 2026-10-29; heute stehen im Katalog zusätzlich der Shop (05-01) und der Bildschirm «Lagerübersicht» (05-12).

## Event: Aufteilung der Organisationsphase in Schritte (Entwurf, nur gelesen, Chat A, 2026-10-29)

`ENTWURF` Gemessen an `DemoGrossanlassEvent{Jobs,Process,Logistics}SeedService` (Stand HEAD, B hat `…ProcessSeedService.php` uncommittet in Arbeit, nichts geändert). Heute stellt der Sync den Zustand **nach** der Organisationsphase her und die Aufbauabschnitte (Disposition, Abholung, Aufbau) gleich mit. Die Daten im Seed tragen schon echte Zeitpunkte (Anfragen `asked_at` 2027-03-02 bis 03-24, Bestellungen 03-15 bis 04-01), das Gerüst dafür steht also.

**Vorschlag:** Der Sync legt nur noch Struktur und Uhr an (Katalog-Organisation, Ausgangspunkt 2027-04-04 16:00). Alles andere läuft als Schritt `event.seed` mit Parameter `part`, der die bestehende Seed-Methode genau dieses Abschnitts aufruft (ledger-geführt, idempotent). Die Aktion ist neu, die Methoden bleiben; nur `DemoGrossanlassEventJobsSeedService::syncScenario` wird in fünf Teilmethoden zerlegt.

| Zeitpunkt | `part` | Inhalt (Methode) | Abhängig von |
| --- | --- | --- | --- |
| 2027-01-11 09:00 | `jobs.structure` | Planungsrunde öffnen, Bereiche, Gewerke, Orte (`Jobs::syncScenario`, Gruppen- und Ortsteil) | Katalog-Struktur |
| 2027-01-18 09:00 | `jobs.wishes` | Materialwünsche (`managedWish`) | `jobs.structure` |
| 2027-02-01 09:00 | `jobs.tasks` | Aufgaben (`taskCatalog`) | `jobs.structure` |
| 2027-02-15 09:00 | `jobs.vehicle_needs` | Fahrzeugbedarfe | `jobs.structure` |
| 2027-02-22 09:00 | `logistics` | Fahrkarten, Orte, Karte (`Logistics::syncScenario`, `Process::syncScenario` Kartenteil) | `jobs.structure` |
| 2027-02-22 10:00 | `jobs.procurement` | Beschaffungszeilen und Kosten | `jobs.structure` |
| 2027-03-02 bis 03-24 | `process.inquiry.<n>` | je Anfrage ein Schritt zum `asked_at` (Anfrage, Antwort, Offerte als PDF; sieben Anfragen) | `jobs.procurement` |
| 2027-03-15 bis 04-01 | `process.order.<n>` | je Bestellung ein Schritt zum `ordered_at` (Anzahl noch zu zählen) | zugehörige Anfrage |
| 2027-04-01 13:00 | `process.charge_bindings` | Chargen-Bindung (`syncChargeProcurementBindings`) | Bestellungen |
| 2027-05-17 08:00 | `process.disposition` | Tour und Freigabe (`syncDisposition`) | `logistics`, Bestellungen |
| 2027-05-18 08:00 | `process.planned_pickup` | Tour «Materialabholung Aufbau» (`syncPlannedPickup`) | `process.disposition` |
| 2027-05-31 14:00 | `process.build_phase` | Checklisten, Verteilfahrt, Fahrauftrag (`syncBuildPhase`, `syncReadyTransport`) | `process.disposition` |

Folgen und Risiken:

- `Sync` ohne Schritte hat bei Zeitpunkt 04-04 noch nichts von alldem: Der Spieler wendet beim Seed-Lauf zuerst alle Schritte bis zum Ausgangspunkt an, damit der Zustand bei 04-04 dem heutigen entspricht (Aufbauabschnitte kommen erst später und fehlen dort bewusst: heute zeigen sie schon einen Stand «nach Aufbau», der am 04-04 nicht stimmt).
- `verify()` und die Ledger-Prüfung des Katalogs (`expectedSeedKeys`) sind heute zeitlos: fehlende Schlüssel gelten als Verstoss. Sie müssen auf angewendete Schritte schauen (neue Anforderung, trifft `DemoOrganisationSeeder`).
- `DemoEventResetter` muss die Ledger-Einträge der Schritte entfernen (`DemoTimelinePlayer::forgetSteps`) und die von Schritten angelegten Zeilen löschen; heute löscht er nur Seed-Werte, Fremdes bleibt. Test: Zustand zum Zeitpunkt T ist nach Rückwärtssprung und Neuabspielen derselbe.
- Betroffene Tests: `DemoSharedOrganisationEventIntegrationTest`, `DemoOrganisationSeedIntegrationTest`, die Zeitsprung-Tests (springen durch alle Schnellwahl-Zeitpunkte und vergleichen den Datenstand: bleibt gültig, weil ein Sprung jetzt Schritte anwendet; die Aussage «Zeitsprünge buchen nichts» ändert sich in «Zeitsprünge spielen nur die Seed-Schritte»).
- **Lücken:** Ein **Helferpool** ist im Event-Seed nicht angelegt (kein Helfer-Datensatz in den drei Diensten), ebenso keine **Wünsche der Ressorts als Antworten** nach Runden. Der PO will daran den Organisationsablauf testen; die Schritte dafür gibt es noch nicht und brauchen die E3/E4-Dienste von B.
- Reihenfolge der Umsetzung (nach Freigabe von B): (1) Aktion und Zerlegung von `Jobs::syncScenario`, (2) zeitbewusstes `verify`, (3) Anfragen/Bestellungen als Schritte, (4) Aufbauabschnitte, (5) Helferpool und Wunschantworten.

## Entscheide des Masters zur Event-Aufteilung und zu den Logins (2026-10-29)

- `ENTSCHIEDEN` (Entscheid Master, 2026-10-29) Die **Aufteilung der Organisationsphase** in zwölf Schritt-Gruppen ist freigegeben. Umsetzung in der genannten Reihenfolge, **nach dem Seed-Fix von Chat B**: (1) Aktion `event.seed` und Zerlegung von `Jobs::syncScenario`, (2) zeitbewusstes `verify` und Ledger-Prüfung, (3) Anfragen und Bestellungen als Schritte, (4) Aufbauabschnitte, (5) Helferpool und Wunschantworten nach Abstimmung mit B.
- `ENTSCHIEDEN` (Entscheid Master, 2026-10-29) **Logins:** Konten für die vier fehlenden Rollen (`ga-archiveviewer`, `ga-b`, `ga-hv`, `ga-subhv`) werden im Katalog und in `demo-accounts.json` ergänzt (Variante a), damit sich die Rechtematrix im Demo prüfen lässt; die Einrichtung bekommt einen Admin-Kontext (Organisationschef), damit die Organisationsebene durchspielbar ist. Die Docs-Seite «Testumgebung» folgt nach dem Merge auf `develop` (Arbeitsvorrat Task 11).

## Vorbereitung Neuaufbau `mvdb_neu` (Chat A, 2026-10-29): nichts gelöscht, wartet auf das Ja des PO im Chat A

Stand der Bedingungen:

| Bedingung | Stand |
| --- | --- |
| Sicherung `mvdb_neu` mit geprüfter Wiederherstellung | erledigt: `pg_dump -Fc` (665 KB, ausserhalb des Repos unter `/tmp/claude-1000/backup/`), Wiederherstellung auf temporärer Datenbank `val_restorecheck`, Zeilenzahlen gleich (department 8, membership 44, user 24, profile 24, public_code 54, demo_seed_record 451, Migrationen 1); temporäre Datenbank wieder entfernt |
| `app:integrity:check` | «Integrität OK» (2026-10-29) |
| Voller Backend-Lauf auf `neuaufbau_test` | läuft (Ergebnis folgt); bekannt rot durch Chat B: `IdRegistryTest` (neue Entities `gac`, api key, helper access nicht im Register), `DemoSetupResetIntegrationTest` (neue Tabellen nicht eingeordnet), `DemoBuildPhaseIntegrationTest` |
| Frontend Typecheck und Vitest | zuletzt grün (777 Tests, 2026-10-29) |
| E2E-Smoke (`frontend/e2e/`) | noch nicht ausgeführt |

Schrittplan (jeder Schritt erst nach dem Ja des PO im Chat A; die alte `mvdb` wird nie berührt):

1. Vor dem Löschen eine frische Sicherung von `mvdb_neu` (`pg_dump -Fc`) und Zeilenzahlen notieren.
2. Backend-Container anhalten (kein Zugriff auf `mvdb_neu` während des Neuaufbaus), `DROP DATABASE mvdb_neu`, `CREATE DATABASE mvdb_neu`.
3. `doctrine:migrations:migrate` (Basismigration `Version20261026120000`); `doctrine:schema:validate` muss bis auf die zwei bekannten `lower(name)`-Indizes sauber sein.
4. `app:demo:sync --all`, danach `app:demo:verify --all` und `app:integrity:check`.
5. Superadmin und Demo-Konten (`app:create-role-users` bzw. Demo-Sync), Anmeldung mit `superadmin`, `ga-mw`, `matwart` im Browser prüfen.
6. E2E-Smoke und Sichtprüfung der vier Szenarien; Ergebnis in den Plan Task 10 eintragen.
7. Rückweg: Wiederherstellung aus der Sicherung (`pg_restore` in eine leere `mvdb_neu`), falls ein Schritt scheitert.

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-29) **Normales Department: keine Zeitleiste.** Stattdessen zeigt der Department-Seed **für jeden Typ und jeden Status einer Aktivität** ein Beispiel (Typen `activity`, `external`, `camp`, `event`; Status von `draft` bis `cancelled`, wo der Typ den Status kennt), damit man alle Zustände sieht. Chat A baut das als festen Datenstand in den Department-Seed (Zuständigkeit A, nach dem Event).

- `IMPLEMENTIERT` (gemessen 2026-10-29, Chat A, vor Beginn) Aktivitätsstatus in `Activity::ALL_STATUSES`: `draft, submitted, approved, packing, packed, transport_out, at_event, transport_back, returned, storing, completed, cancelled`. Das Transport-Gerüst (`transport_out`, `transport_back`) gilt nur für Typen mit Logistik-Ablauf (`camp`, `event`: `Activity::usesLogisticsWorkflow`); die anderen Typen (`activity`, `external`) gehen von `packed` direkt zu `at_event` und von `at_event` zu `returned`. Daraus ergeben sich je Typ 10 (`activity`, `external`) bzw. 12 (`camp`, `event`) Zustände, zusammen **44 Beispiel-Aktivitäten** im Department-Seed. Bauweise: ledger-geführte feste Datensätze mit festen Codes (`DemoStableCodes`), Zustände über die vorhandene Statusfolge (`STATUS_TRANSITIONS`) hergestellt, nie durch Setzen am Feld vorbei. Beginn nach dem Event-Schritt 1.

- `ENTSCHIEDEN` (Entscheid Master, 2026-10-29) **Reset-Modus «leer bis T»** (löscht nur Seed-Zeilen laut Ledger, spielt dann bis T neu ab) ist **Pflicht**, nicht optional: Ohne ihn zeigt «6 Monate vor dem Anlass» nicht den früheren Stand (Wunsch des PO). Reihenfolge: zuerst Schritt 3 (Anfragen und Bestellungen als Schritte, Abtrennung von `syncScenario` des Process-Dienstes), danach der Reset-Modus für das Event, dann das zeitbewusste `verify`.

## Event: Schritt 3 gebaut, Entwurf Reset «leer bis T» (Chat A, 2026-10-29)

`IMPLEMENTIERT` (ungeprüft durch PO) Event-Zeitleiste im Katalog mit 27 Schritten zwischen 2027-01-11 und 2027-04-02: `jobs.*` (fünf Teile), `logistics`, `process.base` (Mailvorlagen, Karte), je Beschaffungskette `process.chain.<kette>.<anfrage|offerte|bestellung>` (holz, lader, naegel, lieferwagen, transporter, lastwagen) mit den Zeitpunkten aus den Daten des Seeds (Anfragen 03-02 bis 03-24, Offerten 03-04 bis 03-25, Bestellung Holz 04-01), `process.flows` (03-09), `process.draft` (03-26), `process.einsaetze` (04-02). Der Sync spielt sie bis zum Ausgangspunkt 2027-04-04 ab. Noch nicht Schritte (laufen weiter direkt im Sync): Chargen-Bindung, Disposition, geplante Abholung, Aufbau (`syncChargeProcurementBindings`, `syncDisposition`, `syncPlannedPickup`, `syncReadyTransport`, `syncBuildPhase`).

`ENTWURF` **Reset «leer bis T»** (Pflicht, Master 2026-10-29). Ein Rückwärtssprung vor 2027-04-04 muss die Inhalte der später liegenden Schritte entfernen. Das ist ein Löschvorgang in einem Demo-Department und nach Art von `DemoSetupResetter` zu bauen, nicht als Rohlöschung (`DemoGrossanlassWipeService` ist veraltet gegenüber dem Schema und würde an neuen Fremdschlüsseln scheitern):

1. **Inventar** aller Tabellen mit Department-Bezug (`departmentScopedTables()`, vom Schema-Test auf Vollständigkeit geprüft). Jede Tabelle ist BEHALTEN (Mitgliedschaft, GA-Konfiguration, Kalender, Benutzerkarten, Kostenstellen, Kategorien, Einstellungen, Ledger, Audit), INHALT (wird vollständig gelöscht: Wünsche, Antworten, Beschaffung, Offerten, Bestellungen, Anfragen, Zusagen, Kosten, Aufgaben, Fahrzeugbedarfe, Einsätze, Packen, Touren, Bewegungen …) oder ledger-selektiv (Gruppen, Orte, Adressen: nur was zu einem Schritt-Schlüssel gehört, also `bauprojekt`, `ort`, `wunsch`; die Struktur aus dem Katalog bleibt). Unbekannte Tabellen mit Daten sind **blockierend** (nichts wird verändert, der Grund wird gemeldet).
2. **Fremdbezüge** auf zu löschende Zeilen werden vorher geprüft (wie `foreignReferences` im Setup-Reset); alles oder nichts in einer Transaktion unter dem Szenario-Lock.
3. Danach Ledger-Einträge ohne Zeile löschen, `DemoTimelinePlayer::forgetSteps`, Katalog-Sync für die Struktur (ohne Schritte) und `syncTo(T)`.
4. **Umgebungsschutz:** nur wo `DemoEnvironmentGuard::destructiveDenial()` es erlaubt (lokal; Develop nur mit Schalter; nie Staging und Production). Rückwärtssprung braucht wie bisher die Bestätigung des Benutzers (`confirm_rewind`).
5. **Tests:** Sprung auf 2027-01-12 zeigt nur die Struktur, 03-05 zeigt Wünsche und die Holz-Anfrage ohne Offerte, 04-04 den heutigen Stand; Vorwärts-Rückwärts-Vorwärts ergibt denselben Datenstand; eine manuell angelegte Zeile in einer INHALT-Tabelle geht beim Rückwärtssprung verloren (dokumentiert), eine Zeile in einer unbekannten Tabelle blockiert.

Aufwand: gross (rund 40 Tabellen einzuordnen, mit Fremdschlüsselprüfung) und riskant, weil es Daten löscht. Ich beginne mit dem Inventar (nur lesend: Welche Tabellen entstehen durch die Schritte, welche Fremdschlüssel hängen daran) und lege die Einordnung vor, bevor die erste Löschung gebaut wird.

## Inventar für den Reset «leer bis T» (nur gelesen, Chat A, 2026-10-29, Stand `mvdb_neu`, Event-Department)

Gemessen mit `information_schema` (81 Tabellen mit einer Department-Spalte, 34 davon mit Zeilen im Event), den Fremdschlüsseln (66 weitere Tabellen hängen indirekt daran, zum Beispiel Wunschzeilen über die Runde, Offerten und Bestellungen über die Beschaffungsposition, Packzeilen über das Pack, Tourhalte über die Tour) und den Seed-Schlüssel-Familien im Ledger (347 Einträge). Vorschlag zur Einordnung:

| Einordnung | Tabellen / Seed-Familien | Verhalten |
| --- | --- | --- |
| **BEHALTEN** (Struktur aus dem Katalog, Seed-Grundausstattung) | `department`, Organisation, `membership` (11), `group` mit Familie `group` (13 Katalog-Ressorts) und `group_membership` (Familie `groupmember`), `adminscope`, `department_grossanlass_config` (`config`, `stammdaten`), `address` (venue, delivery, storage), `department_grossanlass_participant`, `department_calendar_period` (`phase`), `department_grossanlass_budget`/`budget_area`, `department_grossanlass_user_card` für Mitglieder, `accounting_cost_center` und `_rule`, `category`, `activity` (Hauptaktivität), `department_setting`, `audit_event`, `demo_seed_record` | nie gelöscht |
| **INHALT je Schritt** (wird gelöscht, wenn der Schritt nach T liegt) | `jobs.structure`: `group` Familie `bauprojekt` (27), Orte `ort` (21); `jobs.wishes`: Runde, Formular, `activity_grossanlass_wish_line` (`wunsch`, 60), Antworten, `…_procurement_line_wish`; `jobs.tasks`: `department_grossanlass_task` (27) mit Schritten, Ereignissen, Helferbedarf, `place_task`; `jobs.vehicle_needs`: `…_vehicle_need` (10); `logistics`: `department_vehicle` (3), Lagerplatz/Regal/Fach samt Public Code, Fahrerkarten (3); `jobs.procurement`: `activity_grossanlass_procurement_line` (`beschaffung`), `…_order`, `…_quote`, `department_grossanlass_cost` (`kosten`); `process.*`: Ablaufketten (`ablauf`: Position, Offerte, Bestellung, Anfrage, Zusage), `process.base` (Karte, Orte `ort-karte`, Mailvorlagen), Einsätze (`einsatz`, 13), Touren (5), Packaufträge (9), Werkstattfälle (`werkstatt`, 2), Chargen/Zusagen (`charge`, `charge-binding`) | je Schritt gelöscht, in umgekehrter Abhängigkeitsfolge, nur Zeilen im Department |
| **BLOCKIEREND** (Standard für alles Unbekannte) | jede Tabelle mit Department-Bezug, die weder oben steht noch leer ist (heute leer im Event: Buchungen, Werkstatt-Tickets, Material, Posteingang, Beitrittsanfragen, Gmail, externe Quellen, Helferzugang, Angebote und Reservierungen …) | Reset bricht ab, ohne etwas zu löschen; Test dazu |

Lücke, die zuerst zu schliessen ist: Die Teile **Chargen-Bindung, Disposition, geplante Abholung, Aufbau (`syncChargeProcurementBindings`, `syncDisposition`, `syncPlannedPickup`, `syncReadyTransport`, `syncBuildPhase`) laufen noch direkt im Sync** und nicht als Zeitleisten-Schritte. Sie würden nach einem Rückwärtssprung wieder auf fehlende Ketten treffen. Sie werden deshalb vor dem Reset zu Schritten (04-01 13:00, 05-17 08:00, 05-18 08:00, 05-31 14:00). Reihenfolge damit: (a) Aufbau-Teile als Schritte, (b) Reset «leer bis T», (c) zeitbewusstes `verify`.

- `ENTSCHIEDEN` (Entscheid Master, 2026-10-29) Inventar für den Reset «leer bis T» geprüft und freigegeben (Standard für Unbekanntes ist blockierend). Reihenfolge: (1) zeitbewusstes `verify` (A), (2) B stellt seine Seed-Tests auf «zum Zeitpunkt springen, dann prüfen» um, (3) Aufbau-Teile als Schritte (04-01, 05-17, 05-18, 05-31), (4) Reset «leer bis T», erste echte Löschung nur auf `neuaufbau_test` oder einer temporären Datenbank.

## Infoscreens im Seed (Plan, Chat A, 2026-10-30)

`GEPLANT` Grundlage: [02_core/05](../02_core/05_Infoscreen-Engine.md) (Ist) und der Entscheid PO 2026-10-30, die Mock-Seite `GrossanlassDisplaysView.vue` bleibe, bis die Seeds Infoscreens in dieser Art enthalten (Seite am 2026-12-26 entfernt).

- **Schritt `ga.display.create`** (neue Aktion, Dienste `DepartmentDisplayScreenService::create` und `DisplayLayoutService::initialize`/`publish`, Konto `ga-mw`, das `DISPLAYS_MANAGE` hat): legt einen Bildschirm an, übernimmt eine offizielle Vorlage (`ga_materiallager`, `ga_baubuero`, `ga_projekt`, `ga_disposition`) in den Entwurf und veröffentlicht sie. Ledger-Schlüssel `<szenario>:infoscreen:<name>`; der Rewind löscht sie über den Reset (Tabellen `department_display_screen`, `…_layout_revision`, `…_device` kämen in die Einordnung des Event-Löschdienstes).
- **Zeitpunkte Event:** Bildschirme erscheinen ab Februar 2027 (Entscheid PO: der Infoscreen wird ab Februar gebraucht): zum Beispiel Materiallager 2027-02-22, Baubüro und Disposition 2027-03-02, Projekt 2027-04-02. Ein Demo-Gerät mit fester Freigabe braucht eine feste Kennung (Kopplung läuft sonst über QR); Vorschlag: nur Bildschirme anlegen, die Kopplung bleibt ein Handgriff des Benutzers.
- **`IMPLEMENTIERT` (2026-10-30, ungeprüft durch PO)** Seed-Bildschirme: Event vier (Materiallager 02-23, Baubüro 03-02, Disposition 03-30, Projekt 04-02) und Camp einer («Lagerübersicht», 06-01) als Zeitleisten-Schritt `ga.display.create` (Vorlage übernehmen, veröffentlichen); Department drei beim Sync (Aktivitäten und Werkstatt mit veröffentlichtem Layout aus `dep_activities`/`dep_workshop`, «Übersicht» klassisch). Entscheid PO 2026-10-30: Department-Layouts, sobald Chat B den Editor dort freigeschaltet hat; B hat ihn freigeschaltet (`f369b8c9`, `a905c774`). Reset und Rückwärtssprung (Event, Camp) löschen Revisionen, Geräte und Bildschirme der Zeitleiste.
- **Abhängigkeiten:** Der Event-Löschdienst (`DemoEventContentPurger`) muss die drei Display-Tabellen als Inhalt führen, sonst blockiert ein vorhandener Bildschirm den Rückwärtssprung; Beispiel-Layouts brauchen die GA-Daten (Schritte vom Januar bis März), damit die Live-Widgets etwas zeigen.
