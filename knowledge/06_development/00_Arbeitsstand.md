# 00 Arbeitsstand

Kurze Statusseite für die drei parallelen Chats. **Jeder Chat liest sie zu Beginn und führt seine Zeile am Ende jeder Task nach** (höchstens 40 Zeilen halten). Regeln und Zuständigkeiten: [05_Chat-Rollen](./05_Chat-Rollen.md). Offene Fragen an den PO: [06_Offene-Fragen](./06_Offene-Fragen.md). Stand: 2026-10-29. Sitzungsnamen (`ListAgents`): A = `ematchef-22`, B = `ematchef-d0`, C = Master (diese Sitzung). Kommunikation zwischen den Sitzungen mit `SendMessage` getestet (beide Chats haben geantwortet).

## Die drei Chats

| Chat | Aufgabe | Aktuell | Letzter Commit | Wartet auf |
| --- | --- | --- | --- | --- |
| **A Neuaufbau** | Plan Phase A bis D ([02](./02_Umsetzungsplan-Neuaufbau.md), Tasks 1 bis 10): IDs, QR, Rollen, Schema, Seeds, DB neu | Karte-Datenmodell; URL `/dep/`; `mvdb_neu` neu aufgebaut (PO-Ja im Chat A, 2026-10-29, Backend 1579 Tests grün, E2E offen); Seeds/Zeitleiste: Spieler, Katalog-Prüfung, zeitbewusstes verify, Event-Zeitleiste (Jobs, Logistik, Ketten, Chargen, Disposition, Abholung, Aufbau), Reset und Rückwärtssprung «leer bis T» (Event), Camp-Reset und -Zeitleiste, Einrichtungs-Schritte, `app:demo:advance`, Frontend-Warnung im Uhr-Control, Public-Code-Typ `offer`; offen: Department-Beispiele je Typ und Status (44), Cron-Eintrag, E2E-Smoke, Helferpool und Wunschantworten im Event-Seed | `149112ac`, URL-Umstellung im Commit `1ec88d78` von Chat B enthalten | – |
| **B GA-Umsetzung** | Plan Phase E (E0 bis E4), Arbeitsvorrat [04_grossanlass/12](../04_grossanlass/12_Umsetzungsstand-und-Plan.md) | B4 Abschluss und Archivierung (ohne PDF, Verkäufe/Zahlungen) und B6 CSV-Export umgesetzt; B3 Shop (Backend, Verwaltung, öffentlicher Shop, Übergabe/Erlös, Vorschau) umgesetzt, Public-Code-Typ offer (A, im Code noch nicht vorhanden) und Webserver (Frage 36) offen, danach B1 Infoscreen; E3 a bis c, A17, A16, A15 (Selbsterfassung, Einmalzugang, Fremdtool-Schlüssel), A12 (Postfach, Firmenvorschlag), Entscheide 13, 17, 20 umgesetzt; PHPStan grün; Firmenvorschlag in der Oberfläche, Wächtertest Schreibrouten (A19 teilweise); offen: Rollenmatrix je Modul, Playwright angemeldet (Frage 28), Einmalzugang-Reste (Frage 29), E4; eigene Test-DB val_chat_b | `86cfc083` | – |
| **C Architektur und Doku** | `knowledge/`, Konzepte, Entscheide mit dem PO, Department-Dokumentation, Hilfekonzept; kein Produktcode | GA (01 bis 13) und Department (01 bis 10) beschrieben; Hilfekonzept (drei Stufen) festgelegt; Chat-Organisation | `8003dfb3` | PO-Prüfung der Dokumente |

## Stand zum Neustart (2026-10-30, Abend)

- Alles committet, kein Push; Arbeitsbäume `eMatChef` (Zweig `feat/neuaufbau`, letzter Commit `9171c2a2`) und `documentation` (`feat/ga-dev-docs`, `cbae8b3`) sauber. `mvdb_neu` ist neu aufgebaut und mit allen vier Seed-Szenarien synchron; Sicherungen in `../sicherungen-mvdb_neu/`.
- Fertig seit dem Neuaufbau: Seeds mit Zeitleiste und Rückwärtssprung («leer bis T»), Infoscreens im Seed, Department-Editor freigeschaltet, zentraler PDF-Dienst mit Berichten, Wasserzeichen und Ablage, Shop-Subdomain `shop.ematchef.test` mit Startseite, angemeldete E2E-Läufe grün.
- Die Master-Kontrolle (Cron alle 2 h) ist beendet; neu starten nur auf Anweisung des PO.
- Offen beim PO: Ordnernamen Uploads/Rapportfotos, J+S-Entwurf lesen (Frage 3), Google-Konto (Frage 7), Mockup-Urteil zu den Event-Bildschirmen, Hilfetexte-Verbesserungen, Sichtprüfung der Szenarien (Frage 39).
- Nächste Arbeit: Verbesserungen aus den PO-Rückmeldungen; Übersetzungen im Februar 2027 über Weblate; Worktree-Umstellung ([07](./07_Worktree-Plan.md)) nach dem Neuaufbau; Push erst mit PO-Freigabe.

## Abhängigkeiten

- Chat B baut E1 bis E4 auf dem neuen Schema von Chat A. Das echte Erfassen von GA-Daten (Ziel 2026-11-08) hängt am Abschluss des Neuaufbaus (Task 10).
- Das Hilfe-Gerüst E0 ist unabhängig vom Neuaufbau und darf früher beginnen.
- Screenshots der Hilfe entstehen erst am Schluss, wenn alle Seiten und die Seeds stehen.

## Bekannte Stolpersteine

- 2026-10-29: Chat B hat mit `git add -a` die Task-10-Änderungen von A in den Commit `1ec88d78` («every member connects their own mailbox», 83 Dateien) mitgenommen. Kein Umschreiben der Historie ohne PO. Regel verschärft: nie `git add -a` oder `git commit -a`, immer Pfade angeben.
- Alle Chats arbeiten im selben Arbeitsbaum und Zweig `feat/neuaufbau`: **nur eigene Pfade stagen und mit Pfadangabe committen** (`git commit -m … -- <Pfade>`), gestagte Migrationsumbenennungen in `backend/migrations-archive/` nicht anfassen.
- Das Repository `documentation` (lokal, Zweig `feat/ga-dev-docs`) wird von Chat B und C genutzt; vor Änderungen `git status` prüfen, nie pushen.
- Ungeprüfte Dokumente: `04_grossanlass/` und `03_department/` sind noch nicht vom PO gelesen; Chat B baut nichts, was dort `UNKLAR` heisst.
