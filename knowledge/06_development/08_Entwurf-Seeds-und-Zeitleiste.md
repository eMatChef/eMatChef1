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
