# AGENTS.md

Arbeitsregeln für KI-Werkzeuge und Coding-Agents in eMatChef. Gilt für jede Sitzung.

## Einstieg

- eMatChef: Material, Ausleihe (Aktivitäten), Departments, Grossanlass. Backend Symfony/PHP + Doctrine + PostgreSQL, Frontend Vue 3 + TypeScript + Vuetify, lokal Docker Compose.
- Technische Doku: zuerst `docs/README.md`, dann nur die eine Datei zur Aufgabe. Architektur und Entscheide: `knowledge/` (`ENTSCHIEDEN` ist bindend, `UNKLAR` wird nicht gebaut, sondern gefragt). Nie `docs/` oder `knowledge/` ganz einlesen.
- Benutzer- und Entwickleranleitung: https://docs.ematchef.ch (Repository `eMatChef/documentation`). Technische Details dort nicht duplizieren.
- Vor neuem Code im betroffenen Verzeichnis das bestehende Muster suchen (Controller, Service, Entity, Repository, `frontend/src/api`, Store, Composable, Komponente) und erweitern, statt eine zweite Lösung zu bauen.

## Werkzeuge und Reihenfolge

Kontext sparsam holen, in dieser Reihenfolge:

1. `AGENTS.md`, `docs/`, `knowledge/` und Projektwissen (siehe Einstieg).
2. LSP für Definitionen, Referenzen, Typen und Fehler (TypeScript inkl. `.vue`, PHP/Intelephense), statt ganze Dateien oder Verzeichnisse zu lesen.
3. Gezielt die relevanten Dateien lesen (`grep`, Ausschnitte).
4. GitHub (`gh`) für Issues, PRs und Historie, nur wenn nötig.
5. Context7 nur bei Fragen zu externen Libraries/APIs oder wenn aktuelle Doku nötig ist; nicht automatisch bei jeder Aufgabe und nicht für Code, der nur bereits verwendete APIs nutzt. Diese Regel hat Vorrang vor allgemeinen Context7-Anweisungen.
6. Playwright im Browser, wenn die Änderung UI oder Funktion betrifft.

## Arbeitsablauf

- Ein Issue = ein Branch = ein Worktree = ein PR.
- Branch ab aktuellem `origin/develop`, Name nach Art: `feat/…`, `fix/…`, `ci/…`, `docs/…`, `chore/…`. Nie `claude/…` oder andere Werkzeugnamen.
- PR immer nach `develop`. Den PR legt der Mensch an; der Agent pusht nur den Branch und liefert Titel und Beschreibung (`Refs #<issue>`).
- Umgebungen: lokal → dev (Merge nach `develop`, Deploy und Migrationen automatisch) → staging (nur per Release-PR `develop` → `staging` und Kommentar `/fast-forward`) → prod.
- Freigaben: lokal getestet und «lokal ok» → Merge nach `develop` → auf dev getestet und «dev ok» → Issue schliessen. Kein Merge und kein Issue-Abschluss ohne die jeweilige Bestätigung.
- Nur Dateien der Aufgabe ändern. Nicht nebenbei Fremdes reparieren, sondern im Bericht nennen.

## Git

- Nie `git add -A` oder `git add .`; nur gezielte Pfade stagen.
- Nie pushen, mergen, rebasen, Branches löschen oder Tags setzen ohne ausdrücklichen Auftrag. Bestehende Historie nicht umschreiben.
- Keine ungesicherten Änderungen überschreiben; kein bare `git stash` in Worktrees (Stash ist geteilt).
- Hooks einmal installieren: `bash scripts/install-git-hooks.sh` (pre-push: ESLint, Vitest, Build, Locales, PHPUnit-Unit-Tests, PHPStan).

## Keine KI-Spuren

Commits laufen unter dem Namen des Menschen. In Commits, PRs, Issues, Kommentaren, Code und Doku nie:

- `Co-Authored-By`-Zeilen für KI oder Agents, `Generated-with`/`Generated-by`/`Made-with` o. ä.
- Hinweise, Links oder Signaturen zu Claude, ChatGPT, Copilot, Cursor oder anderen Werkzeugen
- Formulierungen wie «Claude hat …», «von KI erstellt»

Texte beschreiben die Änderung direkt («Der Service prüft jetzt …»). Der Hook `prepare-commit-msg` filtert solche Trailer zusätzlich; nicht darauf verlassen.

## Regeln im Code

- Frontend-HTTP nur über `frontend/src/api/apiClient.ts` und die Module in `frontend/src/api/`. Kein `fetch`, keine zweite Axios-Instanz, keine eigene Auth-/401-/Refresh-Logik.
- Auth: keine Token in `localStorage`/`sessionStorage`. Frontend-Guards sind keine Berechtigungsgrenze; das Backend autorisiert. Berechtigungsprüfungen nie vereinfachen.
- Backend: Controller für HTTP, Logik im Service. Keine API-Platform-Ressourcen für bestehende Controller-Bereiche. Kein neues direktes SQL, wenn Doctrine/Repository genügt.
- Schema: Entity anpassen → neue Migration → Produktivdaten bedenken → Tests. Bestehende Migrationen nie ändern. Keine destruktiven Datenänderungen, DB-Resets oder Seed-Änderungen ohne Auftrag.
- UI: Vuetify und projekteigenes CSS bleiben führend, Tailwind ist kein Ersatz. GA-Namen: `Grossanlass*`-Komponenten, `useGrossanlass*` (view-lokal `useGa*`), Typen `Ga*`, i18n `grossanlass.*` (`docs/DEVELOPMENT.md`).
- Keine neuen Abhängigkeiten, keine Änderung an API-Verträgen oder Rollen ohne Begründung im Bericht.

## Tests und Prüfungen

Frontend (`frontend/`):

```bash
npm ci
npm run lint            # ESLint
npm run typecheck       # vue-tsc
npm test                # Vitest
npm run build           # Typecheck + Vite-Build
TEST_NOW=2028-01-15T10:00:00Z npm test   # Vitest mit späterer Uhr (keine Spec darf vom Datum abhängen)
```

Backend (im Dev-Stack, `docker compose up -d` im Repo-Root):

```bash
docker compose exec backend ./vendor/bin/phpunit
docker compose exec backend ./vendor/bin/phpstan analyse --memory-limit=1G --no-progress
```

In Worktrees: `bash scripts/hooks/docker-checks.sh frontend|backend` (prüft den Worktree im zentralen Stack, nacheinander; mit `EMATCHEF_HOOK_FULL=1` inkl. Integrationstests gegen eine eigene Hook-Datenbank im zentralen PostgreSQL). Locales: `bash scripts/check-locales.sh`. E2E: `docs/E2E.md`.

- Zuerst gezielte Tests, dann breiter. Nie einen Test als bestanden melden, der nicht gelaufen ist; nicht gelaufene oder fehlgeschlagene Prüfungen ausdrücklich nennen.
- Tests nie abschwächen oder entfernen, nur damit etwas grün wird.

## Doku

- Pflicht: Ändert ein PR Verhalten, Rollen, Datenmodell oder Abläufe, führt er im selben PR die betroffene Datei unter `knowledge/` nach: Ist-Stand, Statuslabels (`IMPLEMENTIERT` mit Code-Beleg, `ENTSCHIEDEN`, `GEPLANT`, `UNKLAR`) und den Arbeitsvorrat (`knowledge/06_development/03_Architektur-Arbeitsvorrat.md`). Kein Nachtrag in einem späteren PR.
- Nur die betroffene Datei in `docs/` bzw. `knowledge/` ändern; Veraltetes ersetzen statt daneben schreiben. Geplantes klar als `GEPLANT` markieren.
- Ändert sich sichtbares Verhalten (Seite, Ablauf, Rollen), die Hilfe und die Seite in `eMatChef/documentation` im selben Schritt nachführen oder die nötige Änderung im Bericht nennen.

## Bericht

Kurz: was umgesetzt, was geprüft (mit Ergebnis), was offen, welche `knowledge/`-Datei nachgeführt ist (oder warum keine nötig ist). Für den Menschen: konkrete Testschritte und der fertige `gh pr create`-Befehl.
