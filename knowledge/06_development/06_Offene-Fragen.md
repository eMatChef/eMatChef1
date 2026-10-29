# 06 Offene Fragen an den PO

Zentrale Liste. Die Chats tragen hier Fragen ein; der PO beantwortet sie einmal. Nach der Antwort wird sie in das Moduldokument übernommen und die Zeile gestrichen. Format je Frage: Nr, Chat, Thema, Optionen mit Empfehlung, Quelle.

| Nr | Chat | Frage | Optionen (Empfehlung zuerst) | Quelle |
| --- | --- | --- | --- | --- |
| 1 | C | Umfang des PDF-Exports beim Abschluss des Grossanlasses (Gliederung, Detailtiefe) | Kurzform mit Kosten; Vollform mit allen Aufträgen und Material | [04/13](../04_grossanlass/13_Abschluss-und-Archivierung.md) |
| 2 | C | Ob Verkaufsangebote ein anderes Ende haben dürfen als das Shop-Fenster | beschlossen: nicht länger; Ausnahmen offen | [04/10](../04_grossanlass/10_Rueckbau-und-Weiterverkauf.md) |
| 3 | C | J+S-Ablauf im Department Schritt für Schritt (Ergänzung des PO) | Ablauf aus dem Code aufschreiben lassen | [03/04](../03_department/04_Aktivitaeten.md) |
| 4 | C | Braucht das Department Archiv, Jahresabschluss oder Export des Bestands? | nein (Department bleibt, wie es ist) | [03/10](../03_department/10_Abschluss.md) |
| 5 | C | Planungsrunden und Formulare für die Organisationsphase | «müssen wir schauen» | [04/02](../04_grossanlass/02_Planung-und-Fragerunden.md) |
| 6 | C | Personendaten im Shop: Prüfung durch den PO | PO übernimmt | [04/10](../04_grossanlass/10_Rueckbau-und-Weiterverkauf.md) |
| 7 | B (PO: später anschauen, 2026-10-29) | A20: Gmail im Produktivbetrieb: Das Google-Konto gehört jedem Benutzer selbst (entschieden); offen ist die Freigabe des OAuth-Clients der App durch Google (Mail-Zugriff verlangt in der Regel eine Prüfung; bis dahin nur Testbenutzer) und wer das App-Konto bei Google verwaltet. Outlook 365 weglassen? | PO nennt den Zuständigen für das Google-Konto der App; Outlook zunächst weglassen; Mail/Anruf-Knöpfe und Kontaktprotokoll funktionieren auch ohne Gmail | [04/05](../04_grossanlass/05_Materialbedarf-und-Beschaffung.md) |
| 8 | B | Docs-Seiten im Documentation-Repo: PHPStan ist grün (2026-10-29, Stand nach E3 c); die Seiten sind lokal erzeugt und gebaut (`scripts/gen-help-docs.mjs`), aber nicht committet, weil der PO die Texte vorher liest | PO liest `help.quick.topics` und `grossanlass.help.topics` (de) und gibt den Commit im Documentation-Repo frei | [05](./05_Chat-Rollen.md) |
| 16 | B (PO) | Übersetzungen: neue Texte (Wizard, Beschaffung, Hilfekapitel, Stammdaten) nur de und en; fr, it und Varianten fehlen | Übersetzung in einem Durchgang am Schluss; Empfehlung: ja | [AGENTS.md](../../AGENTS.md) |
| 24 | A (PO) | Neuaufbau `mvdb_neu`: das Ja des PO liegt im Chat A nur als Weitergabe des Masters vor; ausserdem fehlen Sicherung mit geprüfter Wiederherstellung, E2E-Smoke, voller Backend-Lauf auf sauberem `HEAD` (Chat B hat uncommittete Änderungen im selben Arbeitsbaum) und `app:integrity:check` nach den letzten Änderungen | Empfehlung: PO schreibt sein Ja direkt in Chat A; Chat B committet vorher; danach alle Bedingungen abarbeiten, dann erst löschen | [02](./02_Umsetzungsplan-Neuaufbau.md) Task 10 |
| 25 | B | A19 nur teilweise: `doctrine:schema:validate` — Mapping in Ordnung, die Test-Datenbank weicht nur durch zwei Indizes ab (`uniq_ga_skill_dept_name`, `uniq_ga_ext_source_name`, nicht aus d… (Text vom Master gekürzt wiederhergestellt, B ergänzt Optionen und Empfehlung) | B ergänzt | [04/12](../04_grossanlass/12_Umsetzungsstand-und-Plan.md) |
| 26 | B | A18 (Seeds) nicht bearbeitet: liegt bei A (Seeds-Ergänzung, Demo-Zeitleiste) | A liefert; B ergänzt nur GA-Fachdaten auf Anfrage | [02](./02_Umsetzungsplan-Neuaufbau.md) |
