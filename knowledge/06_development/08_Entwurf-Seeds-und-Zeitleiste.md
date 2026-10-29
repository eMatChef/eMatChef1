# 08 Entwurf Seeds und Zeitleiste

Stand 2026-10-29, Chat A. Entwurf zu Plan Task 9 (Ergänzung) und Arbeitsvorrat Task 13; **nichts davon ist gebaut**, Freigabe durch den Master offen. Fragen: [06](./06_Offene-Fragen.md).

## Ist-Stand (gemessen)

- `IMPLEMENTIERT` Vier Szenarien in `Service/Demo/Scenario/`: `GrossanlassEventScenario` (voll: Struktur, Jobs, Prozess, Logistik), `GrossanlassCampScenario` (nur Struktur, Uhr vorläufig wie Event), `GrossanlassSetupScenario` (Einrichtung, bewusst leer), `MaterialverwaltungScenario` (normales Department, nur Struktur). Inhalt aus `backend/data/seeds/dev-demo/organisations.json` (`scenarios.*`).
- `IMPLEMENTIERT` Der Event-Inhalt besteht aus drei Seed-Diensten (`DemoGrossanlassEvent{Jobs,Process,Logistics}SeedService`, zusammen rund 3400 Zeilen), die **einen** Zustand am Ausgangspunkt herstellen (Event: 04.04.2027 16:00). Sie schreiben Zeiten fest; ein Zeitsprung erfindet nichts (`BUSINESS-CLOCK.md` §3).
- `IMPLEMENTIERT` `BusinessClock` verschiebt nur Demo-Departments (`demo_mode`) oder, ausserhalb von prod, per Entwickler-Zeitreise; in prod wirkt ein Versatz an Nicht-Demo-Departments nicht. `DepartmentClockController` setzt die Uhr, `DemoSeedLedger` hält angewendete Seed-Schlüssel fest, `DemoEventResetter` stellt das Event zurück (nur Konsole `app:demo:reset`).
- `UNKLAR` Camp, Einrichtung und normales Department haben keine Prozessdaten und keine Zeitleiste; die Rollen `dep-`/`ga-`, IDs und QR laufen über den Katalog, `app:demo:verify` ist die Prüfung.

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

- `IMPLEMENTIERT` Der Knopf existiert schon: `frontend/src/components/common/DemoResetControl.vue` im gelben Balken, Backend `DemoResetController`/`DemoResetService` (Status, Vorschau mit Plan-Hash, Ausführung mit Szenario-Bestätigung; Umgebungsschutz `DemoEnvironmentGuard`). Heute ist nur `grossanlass-setup` freigegeben (`DemoResetService::SUPPORTED`). Kein neuer Ort im Frontend nötig.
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

Schnellwahl Camp: 5 Monate vorher 2027-02-12, 2 Monate vorher 2027-05-12, Aufbau 2027-07-14, Lagerbetrieb 2027-07-24, Abbau 2027-07-31 14:00, 2 Monate danach 2027-10-02. Das Camp hat noch keinen Reset (`supportsReset` false): ein Rückwärtssprung wird nach der Rückfrage mit einer Fehlermeldung verweigert.
