# Smoke-E2E (Playwright)

Kurze Browser-Tests gegen die **laufende Develop-App** (nicht gegen einen Preview-Host).

## Was wird geprüft?

1. Login-Seite lädt (`/login`, Brand + Felder)
2. Optional: Login mit Test-User → URL verlässt `/login`

## Dedizierter Smoke-User

Nicht `support@…` oder Prod-Accounts verwenden.

1. Auf dem **Develop-API-Droplet** (Repo-Pfad, Backend-Container):

```bash
cd /opt/ematchef/develop   # bzw. DEVELOP_DEPLOY_PATH
# Passwort selbst wählen (stark, nur für E2E), nicht committen:
E2E_PW='…dein-geheimes-passwort…'
docker compose exec -T backend php bin/console app:ensure-e2e-user \
  --email=e2e-smoke@ematchef.ch \
  --password="$E2E_PW"
unset E2E_PW
```

(Befehl legt User an oder aktualisiert: aktiv, E-Mail verifiziert, **standardmäßig ohne Department** — erscheint nicht in der User-Suche. Optional `--department-id=…` für Membership.)

2. GitHub → Settings → Secrets and variables → Actions:

| Secret | Wert |
|--------|------|
| `E2E_BASE_URL` | `https://dev.ematchef.ch` |
| `E2E_USER_EMAIL` | `e2e-smoke@ematchef.ch` |
| `E2E_USER_PASSWORD` | dasselbe Passwort wie oben |

## Lokal

```bash
cd frontend
npm ci
npx playwright install chromium
# WSL/Ubuntu: Systembibliotheken (sonst: libasound.so.2 missing)
sudo npx playwright install-deps chromium
# oder: sudo apt-get install -y libasound2t64
export E2E_BASE_URL=https://dev.ematchef.ch
export E2E_USER_EMAIL='e2e-smoke@ematchef.ch'
export E2E_USER_PASSWORD='…'   # nie in Chat/Git pasten
npm run test:e2e
```

**Sicherheit:** E2E-Passwort nur als Env/GitHub-Secret — nie in Issues, Chat oder Git.

## Knapp laufen lassen

Lokal schreibt der Reporter eine Zeile pro Test; Traces und Screenshots entstehen nur bei Fehlern (`test-results/`, Trace ansehen mit `npx playwright show-trace <pfad>/trace.zip`). Für kurze Läufe, auch durch Agents:

```bash
npm run test:e2e:quick -- e2e/login-mfa.spec.ts   # bricht beim ersten Fehler ab
npx playwright test --grep "Scannen" --reporter=line
npx playwright test --last-failed --reporter=line # nur die zuletzt fehlgeschlagenen
```

Abläufe, die man sonst von Hand im Browser durchklickt, als Spec festhalten und danach nur noch laufen lassen. Einen neuen Ablauf aufnehmen: `npx playwright codegen https://app.ematchef.test` und den erzeugten Code in eine Spec übernehmen.

## Login mit 2FA und Scannen

Der Login-Helfer `e2e/helpers/auth.ts` meldet sich mit E-Mail und Passwort an und berechnet den Authenticator-Code (TOTP, wie `TotpService`) selbst. Demo-Konten liest er aus `backend/data/seeds/dev-demo/demo-accounts.json` (öffentliche Testwerte; `orgchef`, `suborgchef` und `superadmin` haben TOTP). Er setzt «Diesem Gerät vertrauen» nie, damit der 2FA-Schritt wiederholbar bleibt. Das Backend nimmt jeden 30-s-Schritt nur einmal an; ein zweiter Login innert 30 s wartet deshalb auf den nächsten Schritt. Der Demo-Seed setzt das TOTP-Secret nur bei Neuanlage eines Kontos; hat ein bestehendes Konto (z. B. in `mvdb`) ein anderes Secret, lehnt das Backend den berechneten Code ab. Dann ein frisch geseedetes Konto nehmen oder `E2E_USER_*` mit dem passenden Secret setzen.

- `e2e/login-mfa.spec.ts`: falscher Code bleibt im 2FA-Schritt, richtiger Code führt in die App. Aktiv mit `E2E_DEMO_ACCOUNTS=1` (Konto `E2E_MFA_ACCOUNT`, Standard `orgchef`) oder mit eigenem Konto über `E2E_USER_EMAIL`, `E2E_USER_PASSWORD` und `E2E_USER_TOTP_SECRET` (Base32-Secret, nur als Env).
- `e2e/scan.spec.ts`: Scannen in der Pack-Journey wie ein Hand-Scanner (Code + Enter). Ein unbekannter Code zeigt die Fehler-Karte; mit `E2E_SCAN_CODE` muss ein Material-Treffer erscheinen. Bucht nichts. Braucht `E2E_SCAN_PATH` (Pack-Seite einer Aktivität, Pfad aus der Adresszeile) und ein Konto (`E2E_DEMO_ACCOUNTS=1` mit `E2E_SCAN_ACCOUNT`, Standard `matwart`, oder `E2E_USER_*`).

Lokal gegen den zentralen Stack mit Demo-Daten:

```bash
cd frontend
E2E_BASE_URL=https://app.ematchef.test E2E_DEMO_ACCOUNTS=1 \
E2E_SCAN_PATH='/<departmentId>/dep/activities/<activityId>/pack-journey' \
npm run test:e2e:quick -- e2e/login-mfa.spec.ts e2e/scan.spec.ts
```

Nie gegen Prod: Dort gibt es keine Demo-Konten, und Fehlversuche zählen für die 2FA-Sperre (5 Fehlversuche sperren 15 min).

## Demo «Grossanlass Event 2027» (isolierte Umgebung)

`frontend/e2e/ga-event-demo.spec.ts` prüft Anlasszeitraum, Stammdaten-Zeiten, Navigation unter «Beschaffung», Budget Material & Logistik, die Schnellwahl der Demo-Uhr und dass ein Zeitsprung keine Budgetzahlen ändert. Er läuft **nur gegen eine isolierte, frisch mit `app:demo:sync --all` befüllte Umgebung** (nie gegen eine Datenbank mit von Hand veränderten Demo-Daten; die Demo-Uhr ist Datenbankzustand und der Test verstellt sie vorübergehend), aktiv nur mit `E2E_GA_DEMO=1` und dem öffentlichen Demo-Konto `ga-mw`.

Lokal ohne Eingriff in `mvdb`: Wegwerf-PostgreSQL (eigener Container, eigene Datenbank, migriert und befüllt), zweiter Backend-Container desselben Images mit `DATABASE_URL` auf diese Datenbank (Port 8083), Vite mit `VITE_API_PROXY_TARGET=http://127.0.0.1:8083` und den Hosts `app.ematchef.test` auf Port 5199; Chromium bildet die Hosts über `E2E_HOST_RESOLVER='MAP *.ematchef.test 127.0.0.1, MAP ematchef.test 127.0.0.1'` auf 127.0.0.1 ab (Playwright-Config, kein Eintrag in `/etc/hosts` nötig):

```bash
E2E_GA_DEMO=1 E2E_BASE_URL=http://app.ematchef.test:5199 \
E2E_HOST_RESOLVER='MAP *.ematchef.test 127.0.0.1, MAP ematchef.test 127.0.0.1' \
E2E_USER_EMAIL=ga-mw@demo.ematchef.ch E2E_USER_PASSWORD='<Demo-Passwort aus demo-accounts.json>' \
npx playwright test e2e/ga-event-demo.spec.ts
```

`frontend/e2e/display-department.spec.ts` prüft die Layout-Engine im normalen Department mit einem Department-Konto (zum Beispiel `matwart`, Rolle `dep-mw`): Katalog nur mit Department-Bausteinen und den Vorlagen `blank`, `dep_classic`, `dep_activities`, `dep_workshop`, Infoscreen mit vorgewählter «Klassischen Ansicht» anlegen und im Editor öffnen, ohne veröffentlichte Revision bleibt die klassische Ansicht, Grossanlass-Katalog ist für dieses Konto gesperrt. Aktiv mit `E2E_DISPLAY_DEPARTMENT=1`, `E2E_NORMAL_DEPT`, `E2E_GA_DEPT`, `E2E_DEP_EMAIL` und `E2E_DEP_PASSWORD`; legt einen Infoscreen an, läuft nur gegen die isolierte Umgebung. Für `display-layout.spec.ts` und `ga-build-demo.spec.ts` ausserdem `E2E_DISPLAY_URL=http://display.ematchef.test:5199` setzen (sonst scheitert die Kopplung).

`frontend/e2e/ga-procurement-orders.spec.ts` prüft die Beschaffung vom Wunsch bis zum Wareneingang (`ga-mw`): Wunsch bündeln, Offerte, zwei Teil-Bestellungen (Offerte und telefonische Absprache ohne Offerte), bestätigte Überdeckung, Storno mit Ersatzbestellung, Teillieferung mit Gegenbuchung im Wareneingang, Material/Fahrzeuge getrennt, Mengen in Beschaffung und Bauprojekt-Fortschritt gleich sowie die Seed-Position «Bitumenschindeln» (Leihe plus Kauf). Aktiv mit `E2E_GA_PROCUREMENT=1`; der Test **schreibt** (Position «Dachlatten 30×50», Bestellungen, Eingänge) und läuft nur gegen die isolierte Wegwerf-Umgebung auf frisch synchronisierten Demo-Daten (nie `mvdb`).

`frontend/e2e/ga-procurement-takeover.spec.ts` prüft den Übernahme-Workflow (`ga-mw`): zwei Wünsche zentral kategorisieren, ähnliche Position finden und zuordnen, zweiten Wunsch in eine neue Position übernehmen, Originalnamen und Mengen bleiben erhalten. Aktiv mit `E2E_GA_TAKEOVER=1`; er **schreibt** (Zuständigkeit, Positionen) und läuft nur gegen die isolierte Wegwerf-Umgebung wie oben (nie `mvdb`).

**Achtung:** Ein Neustart des Backend-Containers der Entwicklungsumgebung führt `doctrine:migrations:migrate` gegen `mvdb` aus (Entrypoint) und würde damit neue Migrationen anwenden.

`frontend/e2e/ga-helferpool.spec.ts` prüft den Helferpool: Konto-Helfer (Elias, Fabian) und externe Helfer, Helfer erfassen mit Fähigkeiten, Führerausweis und Qualifikation (fünf Accordions), erneutes Laden, Suche, Helfer-Unterreiter in den Benutzer-Einstellungen, Verknüpfung mit einem Benutzer, Funktionswunsch aus dem Fähigkeitenkatalog im Auftragsdialog und der Hinweis auf passende Helfer bei der Zuteilung. Aktiv mit `E2E_GA_HELFERPOOL=1`; der Test **legt Helfer, eine Fähigkeit, einen Personalbedarf an und verknüpft Demo-Konten**, läuft daher **nur gegen eine isolierte, migrierte Kopie** (nie `mvdb`). Lokal: zweites Backend mit `AUTH_COOKIE_SECURE=false` (sonst bleibt die Sitzung über `http://app.ematchef.test:5199` nicht bestehen), User mit `app:ensure-e2e-user --department-id=…` und anschliessend Rolle `mw`.

`frontend/e2e/ga-order-dialog.spec.ts` prüft den `GrossanlassOrderDialog` (`ga-mw`, Bauauftrag «Bar-Tresen West»): offene Dropdowns schliessen bei Klick auf Dialogtitel, Rand und Aktionsleiste (Handler in `EDialog`), Tastatur (Pfeil/Escape) und Mausauswahl bleiben nutzbar, ein anderer `EDialog` (Wunsch bearbeiten im Bedarf-Pool) bleibt unbeeinträchtigt, und das Helferbedarf-Layout hat bei 420 px Breite keine abgeschnittenen Felder. Aktiv mit `E2E_GA_ORDERDIALOG=1`; der Test ist **rein lesend** (Aufgabenblock-Entwurf ohne Titel wird nicht gespeichert, Wunsch-Dialog wird mit «Abbrechen» verlassen). Lokal über HTTPS (`https://app.ematchef.test`, `ignoreHTTPSErrors` ist im Spec gesetzt) mit `E2E_HOST_RESOLVER` wie oben.

`frontend/e2e/ga-logistics-dispatch.spec.ts` prüft die Logistik-Disposition (`/ga/logistics/dispatch`, `ga-mw`): die Seite lädt `GET …/grossanlass/logistics/dispatch`, zeigt keinen Prototyp-/Demo-Hinweis, die Zähler entsprechen den API-Daten, jeder Bedarf lässt sich im Dialog lesen und es treten keine Konsolen-/API-Fehler auf. Zusätzlich legt der Spec einen Tourentwurf an, ändert Stopps und Fahrzeug/Chauffeur, prüft die Konflikterkennung, bestätigt (ohne Freigabe in `/ga/tasks`) und löscht die Tour wieder. Aktiv mit `E2E_GA_DISPATCH=1`; der Test **schreibt** (Tour wird am Ende gelöscht) und läuft nur gegen die isolierte, frisch synchronisierte Umgebung.

`frontend/e2e/ga-logistics-flow.spec.ts` prüft die GA-Logistik zusammenhängend auf dem Demo-Seed (`ga-mw` und Chauffeur `ga-lw`): Seed-Stufen, Fahrzeugwunsch `site_use` ist nicht überführbar, Transportwunsch wird in der Disposition genau einmal und nicht freigegeben überführt, beide Aufgabenansichten (`/ga/tasks`, `/ga/tasks/all`) zeigen nur Freigegebenes, vollständiger QR-Ablauf (falscher Ziel-QR abgewiesen, Pack übernehmen, am Ziel abliefern). Gescannt wird mit dem Scan-Feld in «Mein Ressort» (`/ga/my-unit`). **Reproduzierbar:** `scripts/e2e-ga-logistics.sh` führt nacheinander `ga-logistics-dispatch`, `ga-logistics-flow` und `ga-logistics-execution` aus und räumt danach auf; `mvdb` und die Dev-Datenbank werden nicht berührt. Ablauf: frische Wegwerf-Datenbank, zweites Backend (:8083, migriert beim Start), `app:demo:sync --all`, Demo-Uhr der Abteilung auf 31.05.2027 16:00 UTC (erst nach dem Schritt «aufbau» bestehen alle erwarteten Fahrten), `app:demo:advance`, fertiger Frontend-Build auf :5199. Kein Vite-Dev-Server: Der lädt nach einem frischen `npm ci` mitten im Test neu, sobald er weitere Abhängigkeiten findet. Der Build braucht rund 4 GB freien Arbeitsspeicher. Die Aktivierung (`E2E_GA_FLOW=1`, `E2E_GA_DISPATCH=1`, `E2E_GA_EXECUTION=1`) und die Wartezeit `E2E_EXPECT_TIMEOUT` (Millisekunden, sonst 15 s) setzt das Skript.

`frontend/e2e/ga-logistics-execution.spec.ts` prüft Phase 3 (`ga-mw`): Demo mit freigegebenen und nicht freigegebenen Fahrten, «Alle Aufgaben» und «Meine Einsätze» zeigen nur Freigegebenes bzw. nur eigene Fahrten, Planung → Transporte ohne Freigabeaktion (Tour, Link, Änderungswunsch), Ablehnung mit Begründung in der Disposition, Freigabe zurücknehmen und erteilen, Ablieferung ohne QR mit Begründung und Tourabschluss. Aktiv mit `E2E_GA_EXECUTION=1`; der Test **schreibt** und läuft nur gegen die isolierte, frisch synchronisierte Wegwerf-Umgebung (nie `mvdb`).

`frontend/e2e/ga-tasks.spec.ts` prüft die GA-Aufgaben (`/ga/tasks` = Meine Einsätze, `/ga/tasks/all` = Alle Aufgaben): echte API-Daten, keine Konsolen-/API-Fehler, Aufgabe anlegen, zuweisen, starten, fertig melden, abnehmen. Aktiv mit `E2E_GA_TASKS=1` und Demo-Konto `ga-mw` (optional `E2E_DEPARTMENT_ID`); der Test legt eine Demo-Aufgabe an und löscht sie am Ende wieder. Lokal über `https://app.ematchef.test` mit `E2E_HOST_RESOLVER` wie oben; der Vite-Dev-Server liefert gelegentlich einzelne Module nicht aus, der Test wiederholt sich daher bis zu dreimal.

`frontend/e2e/ga-tasks-trips.spec.ts` prüft die Fahraufträge in `/ga/tasks` (`ga-mw`, **rein lesend**): Filter «Fahrten»/«Arbeiten», Kachelanzahl und Status-Chips entsprechen den **freigegebenen** Einsätzen (`released`) mit `delivery=trip` aus der Übersicht-API; nicht freigegebene Fahrten erscheinen nicht, Kachel und bestehender Fahrauftragsdialog nennen dieselbe Uhrzeit, die Transportansicht lädt ohne API-Fehler. Aktiv mit `E2E_GA_TASKS=1`; die Seed-Fahrten liegen in der Demo-Abteilung `old-Demo Grossanlass` (`E2E_DEPARTMENT_ID=7aa39b221bab`), die Event-Abteilung enthält keine Fahrten.

`frontend/e2e/ga-task-checklist.spec.ts` prüft Phase 2.1 der GA-Aufgaben (`ga-mw`): Checkliste anlegen, umsortieren und abhaken, Aufgabe mit Begründung blockieren (Starten, Fertig melden und Abhaken gesperrt), Blockierung aufheben, fertig melden, mit Begründung zurückgeben, erneut melden und abnehmen. Aktiv mit `E2E_GA_TASKS=1` (wie `ga-tasks.spec.ts`); der Test legt eine Demo-Aufgabe an und löscht sie am Ende wieder. Die dabei erzeugten Nachrichten (Fertigmeldung/Abnahme) haben den Betreff «… E2E …» und lassen sich nicht per API löschen. Setzt man `E2E_CLEANUP_INBOX_CMD`, führen `ga-tasks`, `ga-task-checklist` und `ga-task-dependencies` den Befehl nach dem Lauf aus (`frontend/e2e/helpers/inboxCleanup.ts`), z. B. `docker compose exec -T db psql -U mvuser mvdb -c "DELETE FROM inbox_message WHERE subject LIKE '%E2E %'"`; ohne die Variable bleibt die Bereinigung manuell.

`frontend/e2e/ga-task-dependencies.spec.ts` prüft Phase 2.3 (`ga-mw`): Abhängigkeit zwischen zwei Aufgaben anlegen, «Wartet auf …», Start/Fertig melden gesperrt, vorzeitige Freigabe mit Begründung; der Server lehnt Start, Zyklus und Löschen mit Abhängigkeit ab. Aktiv mit `E2E_GA_TASKS=1`; die zwei Demo-Aufgaben samt Abhängigkeiten werden am Ende entfernt

`frontend/e2e/ga-task-dependency-modes.spec.ts` prüft die Art «gleichzeitig» (`ga-mw`): keine Startsperre, Zeitkonflikt (`schedule.conflict`), Anzeige an beiden Aufgaben (`incoming`), Art-Wechsel inkl. Zyklusprüfung und keine Freigabe bei «gleichzeitig», sowie im Bauauftrag-Dialog den Button «Abhängigkeit hinzufügen» mit Aufgabenwahl über Bauaufträge hinweg. Aktiv mit `E2E_GA_TASKS=1`; die zwei Demo-Bauaufträge samt Aufgaben und Verknüpfungen werden am Ende gelöscht (Verknüpfungen bleiben als Protokollzeile mit `removed_at`).

`frontend/e2e/ga-order-acceptance.spec.ts` prüft Phase 2.4 (`ga-mw`): Gesamtabnahme eines Bauauftrags im Bauauftrag-Dialog (melden, mit Begründung zurückweisen – Einzelaufgaben bleiben erledigt –, erneut melden, abnehmen, Schutz der Aufgaben, Widerruf). Aktiv mit `E2E_GA_TASKS=1`; das Spec legt einen eigenen Demo-Auftrag mit zwei Aufgaben unter «Bauten» an (`E2E_ORDER_PARENT_ID` überschreibbar) und löscht ihn am Ende wieder.

`frontend/e2e/ga-order-archive.spec.ts` prüft das Archivieren von Bauaufträgen (`ga-mw`): ein Bauauftrag ohne Arbeit lässt sich löschen, mit Arbeit nicht (409); archivieren mit Begründung, aus der Auftragsliste ausgeblendet, über «Archivierte anzeigen» auffindbar, nicht mehr bearbeitbar, wiederherstellen. Aktiv mit `E2E_GA_TASKS=1`; die Demo-Aufträge werden am Ende gelöscht, bleiben sonst archiviert.

`frontend/e2e/ga-procurement-categorize.spec.ts` prüft den Bedarf-Pool (`/ga/procurement/demand`): eine einzige Liste, Auswahl über mehrere Suchen, «Auswahl anzeigen», Massenkategorisierung inkl. ausgefilterter Wünsche und Überschreibungsbestätigung. Aktiv mit `E2E_GA_CATEGORIZE=1` und dem Demo-Konto `ga-mw`; der Test **setzt Kategorien** der Materialwünsche, sie müssen danach zurückgesetzt werden (`category_id` auf NULL), daher nur gegen eine Wegwerf-Umgebung. Lokal über HTTPS (`https://ematchef.test` via nginx; über HTTP wird das Auth-Cookie nicht übernommen) mit `ignoreHTTPSErrors`.

`frontend/e2e/ga-build-demo.spec.ts` prüft die Aufbau-Demo (Preset «Aufbau», 31.05.2027 14:00, `ga-mw`): freigegebene Aufgaben in «Alle Aufgaben», Aufgabe starten, Fahrten-Kacheln und -Dialog, Freigabe der Verteilfahrt zurücknehmen und erteilen; zweiter Test mit gekoppeltem Infoscreen: Uhr = GA-Fachzeit, Fertigmeldung erscheint im Feed ohne Neuladen, Zeitsprung «Während Event» wird übernommen. Aktiv mit `E2E_GA_BUILD=1`, `E2E_DISPLAY_URL` und dem Demo-Konto `ga-mw`; der Test **schreibt** und läuft nur gegen eine frisch mit `app:demo:sync --scenario=grossanlass-event` befüllte Wegwerf-Umgebung mit eigenem Upload-Verzeichnis (nie `mvdb`). Der dritte Test springt durch alle sechs Schnellwahlen (Sprünge ändern keinen Aufgaben- oder Tourstatus) und bearbeitet je eine Aufgabe für Durchführung, Abbau (inkl. Tour für den Rücktransport) und Abschluss (inkl. Werkstattfälle). Gedacht für eine frische Datenbank; die Schritte sind wiederholbar.

## CI

Workflow **E2E Smoke** (`.github/workflows/e2e-smoke.yml`):

- Läuft auf Push/PR zu `develop` / `prod`
- Installiert Chromium und führt `npm run test:e2e` aus
- Fehlt Login-Secret → nur öffentlicher Login-Seiten-Test
- Auf **Staging** und **Prod** ist der Playwright-Job in `ci.yml` **Pflicht** für «CI ok».
- Auf **Develop** ist er nur Signal (`continue-on-error`): ein hängender Droplet darf Merges nicht blockieren. CD aktualisiert Develop unabhängig.

## Preview-Deploy

Pro-PR-URLs (`pr-N.…`) sind **noch nicht** eingerichtet (braucht Host/DNS). Smokes laufen gegen Develop.

## Infoscreen-Layouts (Editor, Veröffentlichung, Kopplung)

`frontend/e2e/display-map.spec.ts` prüft das Infoscreen-Karten-Widget (`ga_site_map`) rein im Frontend: Punkte, Fläche, Geländeplan und Beschriftungen an den Koordinaten der Testdaten (`src/test-fixtures/displayMapData.json`, nur über `/dev/display-template/<id>?map=fixture`), Konfiguration (Beschriftungen, Objektarten, Plan, Bauprojekt-Filter, fester/automatischer Ausschnitt), Leerzustand ohne Daten, Anpassung an Layoutzone, TV-/LED-Wall-Format und Grössenänderung, Baubüro-Layout im Rotationswechsel sowie dass die Anzeige passiv ist (keine Buttons, Links, Zoom, Popups, kein Ziehen). Braucht kein Backend und keine Anmeldung: `E2E_DISPLAY_MAP=1 E2E_BASE_URL=http://localhost:5173 npx playwright test e2e/display-map.spec.ts`.

`frontend/e2e/display-studio.spec.ts` (aktiv mit `E2E_DISPLAY_STUDIO=1`, gleiche isolierte Umgebung und Variablen wie `display-layout.spec.ts`) prüft das Infoscreen-Studio: Öffnen im neuen Tab ohne Sidebar/Header und ohne Seiten-Scrollen, Bibliothek (Kategorien, Suche, Klick und Drag-and-drop, Demo als Standard), Zoom/Einpassen/Rasterlinien, Mehrfachauswahl, Gruppieren/Öffnen/Auflösen mit Kollisionsschutz und Undo, eigene Bausteine (speichern, unabhängige Kopie, umbenennen, löschen), Demo/Live-Umschalter (Live zeigt echte GA-Daten, nichts wird veröffentlicht) sowie die Karte in einer Gruppe samt Einzelbearbeitung. `display-layout.spec.ts` prüft zusätzlich, dass veröffentlichte Anzeigen standardmässig Live-Widgets zeigen und der ausdrücklich veröffentlichte Demomodus die Kennzeichnung «Demo-Daten» trägt.

`frontend/e2e/display-rotation.spec.ts` (`E2E_DISPLAY_STUDIO=1`, gleiche Umgebung) prüft die Editor-Beschriftungen (nur bei Hover/Auswahl, ausserhalb der Fläche, nie in der Vorschau), die Einzelbearbeitung (Zentrierung, Zoom, Wiederherstellung), alte Rotationen (unverändert beim Öffnen), Rotationsseiten (erstellen, gestalten, sortieren, duplizieren, löschen, unabhängige Raster), Bereichsrotation mit Seitendauern, Rotation als eigenen Baustein und eine Vollbildrotation.

`frontend/e2e/display-layout.spec.ts` prüft den Weg Infoscreen ohne Gerät erstellen → Vorlage/leeres Layout im Editor ändern (Drag-and-drop, Skalieren) → Vorschau für TV und LED-Wall → Entwurf speichern (Gerät unverändert) → veröffentlichen (Gerät übernimmt die Revision) → «Bildschirm hinzufügen» mit Display-Adresse und Anleitung → passive Anzeige ohne Bedienelemente und Zonenrotation; zusätzlich, dass normale Departments die bisherige Konfiguration behalten. Er legt Infoscreens und ein Gerät an und läuft deshalb **nur gegen eine isolierte, frisch migrierte Datenbank** (nie `mvdb`), aktiv mit `E2E_DISPLAY_LAYOUT=1`. Benötigt ein Grossanlass-Department (`E2E_GA_DEPT`), optional ein normales (`E2E_NORMAL_DEPT`) und ein fremdes ohne Mitgliedschaft des Users (`E2E_FOREIGN_DEPT`, prüft die Department-Isolation der API), einen Verwaltungs-User (`app:ensure-e2e-user` mit anschliessend Rolle `dc`, `E2E_USER_EMAIL`/`E2E_USER_PASSWORD`), die App-URL als `E2E_BASE_URL` und die Display-URL als `E2E_DISPLAY_URL`; die Hosts werden wie oben über `E2E_HOST_RESOLVER` abgebildet.
