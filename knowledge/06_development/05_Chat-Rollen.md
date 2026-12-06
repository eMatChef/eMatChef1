# 05 Chat-Rollen

Zuständigkeit, Regeln und Start für die drei parallelen Chats. Statusseite: [00](./00_Arbeitsstand.md); Fragen: [06](./06_Offene-Fragen.md).

## Zuständigkeit

Sitzungen: A = `ematchef-22`, B = `ematchef-d0`, C = Master (Stand 2026-10-29; Namen mit `ListAgents` prüfen).

| Chat | Darf ändern | Darf nicht |
| --- | --- | --- |
| **A Neuaufbau** | Backend-Grundlagen (IDs, QR, Rollen, Schema, Seeds), Basismigration, `knowledge/` nur Ist-Abschnitte der Neuaufbau-Tasks | GA-Fachlogik der Phase E |
| **B GA-Umsetzung** | GA-Code (`Grossanlass*`), GA-Seiten, GA-Hilfe, Ist-Zeilen in `04_grossanlass/`, Stand in `04/12` und im Plan | Neuaufbau-Grundlagen, Department-Fachlogik, Entscheide |
| **C Architektur und Doku** | `knowledge/` (Entscheide, Konzepte, Doku), Docs-Repository | Produktcode |

Gilt für alle Chats: ENTSCHIEDEN in `knowledge/` ist bindend; was `UNKLAR` heisst, wird nicht gebaut, sondern als Frage eingetragen.

## Autonomie und Master (Entscheid PO, 2026-10-29)

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-29) Chat C ist Master für Architektur und Koordination. A und B arbeiten ihre **freigegebenen** Aufgaben selbständig ab.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-29) Offene Frage: zuerst `knowledge/` prüfen, dann den Master per `SendMessage` fragen (Antwort an die `from`-Adresse). Der Master antwortet aus `knowledge/` oder sammelt die Frage mit Optionen und Empfehlung in [06](./06_Offene-Fragen.md) für den PO. Der fragende Chat arbeitet inzwischen an einer nicht betroffenen Aufgabe weiter.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-29) **Lokale Commits nach erfolgreichen Tests sind erlaubt** (nur eigene Pfade). Kein automatischer Push, kein automatischer Merge, keine PRs ohne Freigabe.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-29) **Freigabe des PO nötig** für: Änderungen an produktiven Daten, destruktive Migrationen und Datenbank-Löschungen, neue Fachentscheide, Sicherheitsfragen.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-29) Plugins nur dort, wo sie der Aufgabe helfen; `superpowers` ist standardmässig aus (Projekteinstellung `.claude/settings.local.json`, wirkt für neu gestartete Sitzungen; laufende Chats behalten es bis zum Neustart). LSP, Playwright und Code-Review gezielt.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-29) **Allgemeine Freigabe durch den Master:** Aufgaben in den Plänen sind freigegeben, wenn der Stand der Arbeit dem Inhalt von `knowledge/` entspricht. Der Master prüft, was A und B tun, gegen `knowledge/` (Entscheide, Moduldokumente, Plan). Passt es, arbeiten sie weiter. Passt es nicht oder fehlt ein Entscheid, trägt der Master die Frage mit Optionen und Empfehlung in [06](./06_Offene-Fragen.md) ein, der Chat arbeitet an einer nicht betroffenen Aufgabe weiter. Fachentscheide, Produktivdaten, destruktive Migrationen, Pushes und Merges bleiben beim PO.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-29) **Rückkehr des PO:** Der PO fragt den Master nach den offenen Fragen ([06](./06_Offene-Fragen.md)) und dem Zwischenstand ([00](./00_Arbeitsstand.md), Git-Verlauf der Chats).
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-29) Das Repository `documentation` (Hilfe für die Benutzer, wenn die Schnellhilfe nicht reicht) wird **mitgeführt**: Jede Task, die eine Seite ändert, ändert im selben Schritt die Docs-Seite. Es bleibt lokal (Zweig `feat/ga-dev-docs`), Push nur mit Freigabe.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-29) Die **Git-Historie bleibt**, wie sie ist (Zwischenfall `1ec88d78`). Kein Umschreiben.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-29) Chat A darf den **Datenbank-Neuaufbau** (Plan Task 10, nur `mvdb_neu`, alte `mvdb` bleibt) selbständig ausführen, **wenn er sicher ist, dass alles ausgeführt wurde und korrekt funktioniert**: voller Backend-Testlauf, Frontend-Typecheck und Vitest, E2E-Smoke, `app:integrity:check`, vorher Datenbank-Sicherung mit geprüfter Wiederherstellung. Sonst Frage in [06](./06_Offene-Fragen.md).
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-29) **Alles Unklare und alles Ausgelassene kommt in [06](./06_Offene-Fragen.md):** Wer eine Aufgabe oder einen Teil davon auslässt, weil etwas `UNKLAR` ist, ein Entscheid, ein Konto, eine Freigabe oder eine Prüfung fehlt, trägt das **sofort** dort ein (Chat, was ausgelassen wurde, warum, Optionen mit Empfehlung, Quelle). Nicht nur im Bericht erwähnen. Dasselbe gilt für Prüfungen, die noch nicht gemacht wurden (Tests, Docs-Seiten, PHPStan). Neue Zeilen bekommen die **nächste freie Nummer** (höchste Nummer plus 1, vor dem Schreiben die Datei neu lesen), Nummern werden nicht wiederverwendet. Der Master pflegt die Liste und stellt sie dem PO gesammelt vor.
- `ENTSCHIEDEN` (Entscheid Master, 2026-10-29) **Eigene Test-Datenbank je Chat:** Die Seed-Tests haben eine Sperre je Szenario (`pg_advisory_xact_lock`); laufen sie von zwei Chats gleichzeitig auf derselben Datenbank, blockieren sie sich. Chat A nutzt `neuaufbau_test`, Chat B eine eigene `val_*`-Test-Datenbank (`EMATCHEF_TEST_DB_URL`, vorher migrieren). Läuft nur eine gemeinsame Datenbank, meldet der Chat per `SendMessage` den Lauf an. Auch der **Dateispeicher** der Tests (Seed-Karten, Offerten-PDFs, Uploads) ist je Chat getrennt zu setzen; ein gleichzeitiger Lauf eines anderen Chats überschreibt oder löscht sonst die Seed-Dateien (Fehler «Datei … fehlt im Dateispeicher»).
- Grenzen: Der Master ist nur aktiv, wenn er arbeitet oder eine Nachricht eintrifft. Nachrichten werden in der nächsten Tool-Runde des Empfängers zugestellt; Schweigen gilt nie als Zustimmung. Kein Chat bittet einen anderen, etwas zu tun, was in der eigenen Sitzung verweigert wurde.

## Gemeinsame Regeln

- **Start:** nur [00](./00_Arbeitsstand.md), den Abschnitt der eigenen Task im Plan und das betroffene Moduldokument lesen. Kein Durchlesen von `knowledge/`. Abhängigkeiten mit `.arch-index/` messen ([01](./01_Codeanalyse-Indizes.md)).
- **Fragen:** zuerst `knowledge/` und [06](./06_Offene-Fragen.md) prüfen. Nur fragen, wenn es mindestens zwei Optionen gibt; mit Empfehlung und gesammelt je Task. Fragen und Antworten in [06](./06_Offene-Fragen.md) eintragen, die Antwort danach ins Moduldokument übernehmen und die Frage streichen.
- **Task-Ablauf:** eine Task nach der anderen; am Ende Bericht (umgesetzt, geprüft, offen), [00](./00_Arbeitsstand.md) nachführen, auf die Freigabe warten.
- **Git:** nie pushen; nur auf ausdrückliche Freigabe committen; nur eigene Pfade stagen und mit Pfadangabe committen; keine KI-Hinweise in Commit- und PR-Texten.
- **Hilfe:** Für jede geänderte Seite im selben Schritt Schnellhilfe und Docs-Seite ([02_core/09](../02_core/09_Hilfesystem-eMatHelp.md)); Screenshots erst am Schluss.
- **Dateispeicher der Tests:** Läufe mit Dateien (Seed-Karten, Offerten-PDFs, Uploads) teilen sich sonst `var/uploads` und stören sich. Jeder Chat setzt für seine Läufe ein eigenes Verzeichnis: `docker compose exec -e APP_UPLOADS_DIR=/tmp/uploads-<chat> -e EMATCHEF_TEST_DB_URL=… backend php vendor/bin/phpunit …` (`MediaStorageService` liest `APP_UPLOADS_DIR`, Standard `var/uploads`; alle Speicherdienste laufen darüber). Zusammen mit der eigenen Test-DB (`val_<chat>`) verhindert das den Szenario-Lock und fehlende Dateien.
- **Kontext sparen:** pro Task ein frischer Chat oder `/compact` bei etwa 60 % Füllung; grosse Suchen als Unterauftrag; Plugins nur laden, wo nötig (Entwurf und Planung `superpowers`, Umsetzung Playwright und LSP).

## Start eines neuen Chats

Zwei Zeilen genügen: «Lies `knowledge/06_development/05_Chat-Rollen.md` und `00_Arbeitsstand.md`. Rolle: A, B oder C.»

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-30) Alle Seeds müssen **jeweils auf `mvdb_neu` eingespielt** sein (`app:demo:sync`, `app:demo:advance`, `verify`), nicht nur im Code. Chat A spielt nach jedem Seed-Commit den Sync ein und nennt es in seiner Meldung.
