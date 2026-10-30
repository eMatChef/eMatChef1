# 06 Offene Fragen an den PO

Zentrale Liste. Die Chats tragen hier Fragen ein; der PO beantwortet sie einmal. Nach der Antwort wird sie in das Moduldokument übernommen und die Zeile gestrichen. Format je Frage: Nr, Chat, Thema, Optionen mit Empfehlung, Quelle.

| Nr | Chat | Frage | Optionen (Empfehlung zuerst) | Quelle |
| --- | --- | --- | --- | --- |
| 3 | C | J+S-Ablauf im Department: Entwurf aus dem Code steht in 03/04 (8 Schritte); PO prüft und ergänzt, was der Coach sieht und wer beim Bundesamt auslöst | Entwurf lesen, Abweichungen nennen | [03/04](../03_department/04_Aktivitaeten.md) |
| 7 | B (PO: später, 2026-10-30: Konto it@ematchef.ch existiert, Zugang wird gesucht) | A20: Gmail im Produktivbetrieb: Das Google-Konto gehört jedem Benutzer selbst (entschieden); offen ist die Freigabe des OAuth-Clients der App durch Google (Mail-Zugriff verlangt in der Regel eine Prüfung; bis dahin nur Testbenutzer) und wer das App-Konto bei Google verwaltet. Outlook 365 weglassen? | PO nennt den Zuständigen für das Google-Konto der App; Outlook zunächst weglassen; Mail/Anruf-Knöpfe und Kontaktprotokoll funktionieren auch ohne Gmail | [04/05](../04_grossanlass/05_Materialbedarf-und-Beschaffung.md) |

| 39 | A | Nicht geprüft: E2E-Smoke nach dem Neuaufbau von `mvdb_neu`. Die Playwright-Specs `ga-event-demo` und `ga-build-demo` melden «skipped» (Voraussetzung unbekannt); die Anmeldung ist über die API geprüft, eine Sichtprüfung der vier Szenarien im Browser steht aus | Voraussetzung der Specs klären (Umgebungsvariable?) und den Lauf nachholen; Sichtprüfung der vier Szenarien durch den PO bei der Abnahme. Empfehlung: ja | [02](./02_Umsetzungsplan-Neuaufbau.md) Task 10 |

| 43 | C | PDF-Berichte werden alle abgelegt (Versionen), die letzte Version im Dokumentenbaum des Anlasses: Wie lange bleiben alte Versionen, wer darf löschen, und wie ist der Dokumentenbaum im Grossanlass gegliedert? | Alte Versionen bleiben bis zur Archivierung des Anlasses, löschen darf nur ga-mw/ga-dc; Baum: Ordner «Berichte» mit Unterordnern Abschluss, Zwischenstand, Aufträge | [02_core/10](../02_core/10_PDF-Erzeugung.md) |
