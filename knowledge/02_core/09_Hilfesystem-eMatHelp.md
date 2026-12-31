# 09 Hilfesystem eMatHelp und Anwenderhilfe

Das integrierte Hilfesystem **eMatHelp** (in der App) und die öffentliche Anwenderhilfe `docs.ematchef.ch`. Beide werden bei jeder Phase des Grossanlasses mitgeführt ([Arbeitsvorrat](../06_development/03_Architektur-Arbeitsvorrat.md)).

## Zielbild

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-26) `docs.ematchef.ch` und der blaue Hilfe-Button in der App werden aktiv genutzt und sauber mitgeführt; die Hilfe wird zusammen mit der Funktionsbeschreibung erweitert.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-26) Die Hilfe richtet sich nach dem tatsächlichen Bereich: Im Grossanlass gibt es keine allgemeinen Department-Erklärungen, im Department keine GA-Erklärungen (keine Vermischung).

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-26) Das Hilfe-Modal verlinkt auf die Anwenderhilfe `docs.ematchef.ch` (Auslegung der Antwort «modal verlinken»; Bestätigung offen, ob zusätzlich die In-App-Hilfe bleibt).
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-26) Das Repository `eMatChef/documentation` wird laufend mitgepflegt, und Screenshots werden automatisch eingesetzt. Commits und Pushes in diesem Repository erfolgen nur nach ausdrücklicher Freigabe im Einzelfall.
- `GEPLANT` (nicht bestätigt) Automatische Screenshots: ein Playwright-Skript meldet sich mit Demo-Konten an den Seed-Daten an, öffnet die Seiten laut `config/gaHelp.ts` je Sprache und legt die Bilder im Repository `documentation` ab. Voraussetzung: neue Seeds und URLs des Neuaufbaus.

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-26) `docs.ematchef.ch` hat zwei Zielgruppen: Die Hilfeseiten (Bereich «Hilfe») sind für Anwender; der Bereich «Entwicklung» enthält Inhalte, die Entwickler zum Weiterentwickeln brauchen (heute die Testumgebung).

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-26) Verteilung des eMatHelp-Textes: Die Abschnitte «Wie funktioniert die Hilfe», «Hilfe passend zum Bereich» und «Mehrsprachigkeit» werden eine Anwenderseite unter «Hilfe»; die Abschnitte «Speicherorte» und «Erweiterbarkeit» werden eine Seite «eMatHelp erweitern» unter «Entwicklung» (mit korrigierten Dateinamen). Die Tiefe bleibt in `knowledge/`; die öffentlichen Seiten verweisen nicht auf `knowledge/`.
- `ENTSCHIEDEN` (Angabe PO, 2026-10-26) Production und Development laufen auf getrennten Servern.

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-26) Die Dokumentation auf `docs.ematchef.ch` wird nur noch auf Deutsch geschrieben (Hilfe und Entwicklung). Die englischen, französischen und italienischen Seiten sind entfernt (sie bleiben in der Git-Historie abrufbar). Weblate betreut nur die App-Texte; das README von `documentation` hält fest: «Weblate gilt nur für die App-UI, nicht für diese Seiten» (frühere Festlegung). Ob die Dokumentation später doch übersetzt wird, ist offen.
- `IMPLEMENTIERT` Umgesetzt auf dem lokalen Zweig `feat/ga-dev-docs` (nicht gepusht): Die Paritätsprüfung (`scripts/check-build.mjs`) erlaubt nur deutsche Seiten (Commit «ci: allow German-only pages in the language parity check»); `de/entwicklung/grossanlass-beschaffung.md` ist mit Eintrag in der deutschen Seitenleiste übernommen (Commit «docs: Grossanlass procurement takeover and bundling (German only)»); Seitenbau und `npm run check` erfolgreich. Zusätzlich Commit «docs: German only, remove the English, French and Italian pages and the language switcher»: 24 Seiten, Sprachblöcke in `.vitepress/config.ts`, `lang-paths.mjs`, Sprachumschalter-Override, Startseite mit Sprachauswahl, Sprachabschnitte in `llms.txt` und die Paritätsprüfung entfernt bzw. angepasst; README aktualisiert. Seitenbau und `npm run check` erfolgreich (54 Dateien), keine Verweise auf `/en`, `/fr`, `/it` im Ergebnis und keine Verweise darauf im Hauptprojekt.

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-26) Der Hilfe-Button in der App zeigt Hilfe, die **zur aktuellen Seite passt**, keine allgemeine oder irreführende Hilfe. Das gilt für den Grossanlass und für das normale Department.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-26) Regel: Die Hilfe (Themen und Texte in der App, Seiten auf `docs.ematchef.ch`) wird bei jeder Änderung an einer Funktion oder Seite im selben Arbeitsschritt mitaktualisiert. Vorschlag (nicht umgesetzt): als Punkt in die Definition of Done in `AGENTS.md` aufnehmen.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-26) Die beiden Hilfeseiten für `docs.ematchef.ch` (Anwenderseite «So funktioniert die Hilfe», Entwicklerseite «eMatHelp erweitern») werden auf Deutsch vorbereitet und vor jedem Commit von PO gelesen.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-28) **Drei Stufen der Hilfe**, im Department und im Grossanlass gleich: (1) Der blaue Hilfe-Button öffnet zuerst eine **Schnellhilfe zur aktuellen Seite**. (2) Unten darin führt ein Link zur **internen Hilfe** mit den interaktiven Touren. (3) Dort führt ein Link zur **externen Hilfe** auf `docs.ematchef.ch` (nach Bereich Department und Grossanlass aufgeschlüsselt, mit automatisch erzeugten Screenshots). Die **interaktive Hilfe (Touren) bleibt im Department erhalten**. Ist: Im Department führt der Button direkt auf die Touren-/Hilfeseite, im Grossanlass öffnet er das Hilfefenster mit dem Thema der Seite.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-28) Die Docs-Seiten sind nach **Bereich** getrennt (`/de/hilfe/department/…`, `/de/hilfe/grossanlass/…`) und folgen der Reihenfolge der Seitenleiste; die Screenshots entstehen automatisch (Playwright, Demo-Daten, feste Uhr) und liegen im Documentation-Repository.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-28) Docs-Seiten gibt es **beides**: eine Seitenhilfe pro App-Seite und Anleitungen nach Aufgaben. Screenshots sind **einfach** (ohne Markierungen). Die Hilfe wird **beim Entwickeln der Seiten mitgestaltet**, nicht in einem eigenen Chat nachgezogen: Wer eine Seite baut oder ändert, schreibt im selben Schritt Schnellhilfe, Docs-Seite und Screenshot. Das Gerüst (Verzeichnis der Seiten, Prüftest, Struktur der Docs, Screenshot-Lauf) kommt zuerst und kann vor dem Neuaufbau entstehen; die **Screenshots entstehen erst ganz am Schluss**, wenn alle Seiten und die Seeds stehen (Entscheid PO, 2026-10-28); bis dahin gibt es Platzhalter.

- `ENTSCHIEDEN` (Entscheid PO, 2026-12-08) **In der App kurz und sachlich, auf `docs.ematchef.ch` ausführlich.** `docs.ematchef.ch` bleibt öffentlich, auch der Bereich «Entwicklung».
- `ENTSCHIEDEN` (Entscheid PO, 2026-12-08) **Hilfe bearbeiten:** Ein Org- oder Suborg-Chef setzt beim Benutzer das Recht «Hilfe bearbeiten». Änderungen gelten für alle Organisationen und sind sofort sichtbar. «Bearbeiten» auf `docs.ematchef.ch` öffnet den Editor in der App. Alles bleibt über Weblate übersetzbar; bearbeitet wird nur Deutsch. Änderungen gehen als PR mit Auto-Merge nach `develop`.
- `ENTSCHIEDEN` (Entscheid PO, 2026-12-14) **Alle Seiten von `docs.ematchef.ch` kommen aus der App** (Weg A, ersetzt den Entscheid «Dokumentation nur Deutsch» vom 2026-10-26): Die Doku-Seiten stehen in `frontend/src/locales/help/<lang>.json` (`pages.<gruppe>.<seite>.title|description|body`, Gruppen `start`, `guides`, `dev`), werden in der App unter *Hilfe bearbeiten → Doku-Seiten* bearbeitet, hinzugefügt und entfernt (nur Deutsch, gleiches Recht und gleicher Sync wie die Seitenhilfe) und in Weblate «Hilfe» übersetzt. Der Docs-Build (`scripts/gen-help-docs.mjs`) erzeugt alle Sprachen mit deutschem Fallback; die Slugs sind in allen Sprachen deutsch, nur die Ordner sind lokalisiert. Lesen bleibt öffentlich, «Bearbeiten» führt über den normalen eMatChef-Login in den Editor. Dynamische Teile stehen als eigene Zeile `[[demo-konten]]`/`[[demo-totp]]` im Text.
- `ENTSCHIEDEN` (Entscheid PO, 2026-12-14) **Menü von `docs.ematchef.ch`:** Die Seitenhilfe (Department, Grossanlass) steht oben in der Seitenleiste. Reihenfolge der Bereiche und Seiten sowie eingeklappte Bereiche legt der Superadmin in der App fest (*Hilfe bearbeiten → Doku-Seiten → Menü festlegen*); gespeichert in `frontend/src/config/docsMenu.json`, gleicher Sync wie die Hilfetexte, nicht in Weblate.
- `IMPLEMENTIERT` (2026-12-08, Branch `feat/hilfe-bearbeiten`) Umsetzung:
  - Recht: Profilrolle `ROLE_HELPEDITOR` (wie `ROLE_WEBADMIN` ein Zusatzrecht), gesetzt über `PATCH /api/users/{id}/admin` (`help_editor`) nur durch Org-/Suborg-Chefs und Superadmins; Superadmins dürfen immer bearbeiten.
  - Quelle: Kurzhilfe in `frontend/src/locales/de.json` (`help.quick.topics.*`, `grossanlass.help.topics.*`), ausführlicher Teil in `frontend/src/locales/help/de.json` (`<bereich>.<thema>`, Markdown). Weblate: neue Komponente «Hilfe» mit Maske `frontend/src/locales/help/*.json` (Basis `de.json`, json-nested); Stubs für en, fr, it, ch-rm.
  - Speichern: Tabelle `help_text_edit` (Verlauf mit Revision, Autor, Ausgangstext `base`), `POST /api/help-texts/edits`, Verlauf `GET /api/help-texts/history`; `HelpTextEditService` lässt nur Hilfeschlüssel zu und in der Kurzhilfe keine Zeichen `{ } @ | $ < >`.
  - Sofort sichtbar: `GET /api/public/help-texts/edits` liefert je Text die letzte Fassung und die Stände, auf denen sie aufbaut (`accepted`); die App (`useHelpTextEdits`) legt sie über den ausgelieferten Text, solange dieser einer dieser Stände ist. Bringt ein Release den Text oder ändert die Entwicklung ihn selbst, gilt der ausgelieferte Text.
  - Ins Repo: Workflow `.github/workflows/help-edits-sync.yml` (stündlich) holt die Fassungen von der Produktions-API (`vars.HELP_EDITS_URL`), übernimmt sie mit `scripts/apply-help-edits.mjs` (gleiche Regel, Konflikte als Warnung) und bringt sie über den PR `chore/help-edits` nach `develop`. `scripts/merge-automation-pr.sh` startet dafür die CI, mergt bei Erfolg und stösst die Develop-Deployments an, wie bei «Weblate integrate develop».
  - Editor: Route `/{id}/help/bearbeiten/{department|grossanlass}/{thema}`, Einstieg ohne Department `/hilfe-bearbeiten/…` (Ziel von «Bearbeiten» auf `docs.ematchef.ch`); Stift in beiden Schnellhilfen.
  - Editor ist WYSIWYG (Wunsch PO 2026-12-08): die Kurzhilfe erscheint als Nachbau des Hilfe-Fensters und wird direkt im Text bearbeitet; Punkte (`p1`, `p2`, …) und häufige Fragen (`faq.<id>`) lassen sich hinzufügen und entfernen. Deutsch gibt die Abschnitte vor (andere Sprachen fallen pro Text auf Deutsch zurück); leerer Text = entfernt, das Sync-Skript löscht den Schlüssel dann aus `de.json`. Die Fragen-Liste steht nicht mehr in `config/gaHelp.ts`, sondern nur noch in den Texten. Die ausführliche Hilfe bearbeitet ein Tiptap-Editor mit `@tiptap/markdown` und speichert weiterhin Markdown.
  - Docs: `scripts/gen-help-docs.mjs` hängt den ausführlichen Teil (HTML entschärft, `v-pre`) und den Link «Diese Hilfe bearbeiten» an; das Repository `documentation` erzeugt die Seitenhilfe beim Build aus `develop` (`npm run help:fetch`) und baut alle 3 Stunden neu.

## Ist (Stand Code 2026-10-26)

### eMatHelp in der App

| Teil | Ort | Funktion |
| --- | --- | --- |
| Hilfe-Button | `frontend/src/components/layout/AppLayout.vue` (`help-shortcut-btn`, `useHelpShortcut`) | blauer Hilfe-Button auf den Seiten |
| Seite → Hilfethema | `frontend/src/config/gaHelp.ts` (`GA_HELP_TOPICS`, 19 Themen in den Gruppen `start`, `setup`, `planning`, `procurement`, `material`, `guest`; Ersatzthema `overview`) | ordnet Routen einem Kapitel zu; `gaHelpTopicIdForRoute` |
| Modal | `frontend/src/components/grossanlass/GrossanlassHelpModal.vue` | kurze Erklärung zur aktuellen Seite und aufklappbare häufige Fragen, ohne Seitenwechsel; Link zur ausführlichen Hilfe |
| Hover-Hilfe | `frontend/src/components/grossanlass/GrossanlassHelpHint.vue` | Info-Symbole an komplexen Feldern (z. B. `GrossanlassWishEnoughOnHandField.vue`) |
| Ausführliche GA-Hilfe | `frontend/src/views/grossanlass/GrossanlassHilfeView.vue`, Route `/:departmentId/help/ga/:topic?` | Kapitel je Thema |
| Department-Hilfe | `frontend/src/views/HelpView.vue`, `frontend/src/views/help/HelpDokumentationView.vue`, Route `help` | bestehende Hilfe für normale Departments |
| Texte | `frontend/src/locales/*.json`, Namespace `grossanlass.help.topics.<id>.faq.<faqId>.q|a` | mehrsprachig, mit Sprachvarianten der Jugendverbände (Pfadi, Cevi, Jubla); Pflege über Weblate |
| Tests | `GrossanlassHelpHint.spec.ts`, `gaHelp.spec.ts` | |

- `IMPLEMENTIERT` Seiten ohne eigenes Kapitel zeigen das Ersatzthema `overview`.
- `IMPLEMENTIERT` Touren und Onboarding sind eigene, bestehende Funktionen (`config/onboardingTours.ts`) und nicht Teil von eMatHelp.

### Abdeckung der Seitenhilfe (Messung 2026-10-26)

- `IMPLEMENTIERT` Grossanlass: Von 54 benannten GA-Routen sind 18 einem eigenen Hilfethema zugeordnet; 36 fallen auf das allgemeine Ersatzthema `overview` zurück (u. a. Helferpool, Disposition, Material Ausgabe/Packen/Rückbau/Weiterverkauf, Displays, Budget, Benutzer-Einstellungen, Werkstatt, Planung Konflikte/Belegung/Transporte).
- `IMPLEMENTIERT` Normales Department: Der Hilfe-Button (`composables/useHelpShortcut.ts`) führt immer auf `/{id}/dep/help/tours` oder `/{id}/dep/help/department`, unabhängig von der aktuellen Seite; eine seitenspezifische Hilfe gibt es dort nicht.

### Öffentliche Anwenderhilfe

- `IMPLEMENTIERT` `docs.ematchef.ch` ist eine VitePress-Seite ohne Login in Deutsch, Englisch, Französisch und Italienisch. Quelle ist das öffentliche Repository `github.com/eMatChef/documentation` (Zweig `main`, letzter Stand 2026-10-07; Workflows `ci.yml`, `deploy.yml`).
- `IMPLEMENTIERT` Inhalt auf GitHub (`origin/main`, Stand 2026-10-26): Startseite, Hilfeseiten «Aktivität anlegen», «Externe Ausleihe», «Touren und Hilfe» sowie «Testumgebung» (Entwicklung), je in vier Sprachen; Grossanlass-Hilfe für Anwender gibt es dort nicht.
- `IMPLEMENTIERT` Lokaler Klon `~/projekte/eMatChef_app/documentation` weicht von GitHub ab. `origin/main` wurde mit neuen Hashes neu geschrieben (Force-Update): 4 frühe Commits vom 2026-10-06 (Migration, CI, Sprachumschalter) liegen dort in einer Fassung ohne KI-Hinweise vor; die alten Fassungen mit KI-Hinweis stehen noch im lokalen Verlauf (a6ae9a5-Vorgänger, de6c6ef, 996f3a6, a7862a6). Dazu gibt es 8 Commits vom 2026-10-08/09, die nur lokal existieren (ohne KI-Hinweis): Entwicklungsseiten zu Grossanlass-Einrichtung, Materialfluss (Verfügbarkeit, Gast-Reservierung), Demo-Seed-Befehle, Testumgebung (Rollen, Kontexte, Primär-Department), Rollen- und Szenariomatrix der `ga-*`-Demo-Konten; ausserdem die nicht verfolgte Datei `de/entwicklung/grossanlass-beschaffung.md`. Auf GitHub sind dagegen 2 neue Commits vom 2026-10-07 (E-Mail-Anzeige der Demo-Konten), die lokal fehlen. Ein einfacher Push ist deshalb nicht möglich und würde die alten Fassungen mit KI-Hinweis wieder einführen.
- `IMPLEMENTIERT` Das README des Hauptprojekts verweist für Dokumentation auf `docs.ematchef.ch`; das GitHub-Wiki verweist dorthin.

- `IMPLEMENTIERT` Bereich «Entwicklung» (Seite `de/entwicklung/testumgebung`, in vier Sprachen): Umgebungen (Production, Staging, Development, Local mit URLs und Mail-Anbietern; die Seite deckt nur Development und Staging ab), Demo-Konten mit Rollenkürzeln und Gruppen, Zwei-Faktor-Login (TOTP) der Admin-Demo-Konten, Test-E-Mails (Mailtrap). Demo-Konten stammen aus `demo-source.json` und den Skripten `scripts/fetch-demo-accounts.mjs` bzw. `demo-accounts-validate.mjs` im Repository `documentation`; im Hauptprojekt aus `backend/data/seeds/dev-demo/demo-accounts.json`, `backend/src/Util/DemoAccounts.php`, `CreateRoleUsersCommand`.
- `IMPLEMENTIERT` Die Seite nennt Rollenkürzel (u. a. `sa`, `org`, `sub`, `mw`, `dc`, `l1`–`l3`, `u`), URLs und Befehle (`app:create-role-users`, `app:dev-demo:reset`). Nach dem Neuaufbau (Rollen `dep-`/`ga-`, Seeds, URLs `/dep/`) ist sie nicht mehr richtig und wird mitgeführt ([Arbeitsvorrat](../06_development/03_Architektur-Arbeitsvorrat.md)).
- `IMPLEMENTIERT` Die Seite zeigt ein gemeinsames Demo-Passwort und TOTP-Schlüssel der Admin-Demo-Konten öffentlich. Das ist vertretbar, weil Production und Development auf getrennten Servern laufen und die Seite nur Development und Staging beschreibt; Staging ist in der Angabe nicht genannt und bleibt zu bestätigen.

## Abweichungen zur mitgelieferten Beschreibung von eMatHelp (Entwurf PO, 2026-10-26)

| Beschreibung | Code |
| --- | --- |
| `useGaHelp.ts` (Hilfe-Logik) | existiert nicht |
| `GaHelpModal.vue` | heisst `GrossanlassHelpModal.vue` |
| `GaHelpHint.vue` | heisst `GrossanlassHelpHint.vue` |
| Namespace `gaHelp.*` | `grossanlass.help.*` |
| Register `utils/gaHelp.ts` | `config/gaHelp.ts` |
| «Technische Dokumentation: `docs/grossanlass/README.md`» | historische Quelle; massgeblich ist `knowledge/` |

## Offen

- `IMPLEMENTIERT` Zusammenführung vorbereitet (2026-10-26): Zweig `feat/ga-dev-docs` im lokalen Klon, ab `origin/main`, mit den 8 lokalen GA-Commits ohne Konflikte und ohne KI-Hinweise; Seitenbau (`npm run build:nofetch`) erfolgreich. Nicht gepusht; der lokale `main` und die nicht verfolgte Datei `de/entwicklung/grossanlass-beschaffung.md` sind unverändert. Offen: Freigabe zum Pushen.
- `UNKLAR` Ob die Beschreibung von eMatHelp (Entwurf PO) als Hilfeseite auf `docs.ematchef.ch` erscheinen soll; vorher Namen korrigieren.
