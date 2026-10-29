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
| 13 | B | Fahrten mit Material: Welches Fahrzeug gilt als «gesichert»? Eine Materialfahrt ist heute keinem Fahrzeugbedarf zugeordnet | Fahrzeug an der Tour (Fahrzeug der Tour muss Zusage oder Bestellung haben); oder Fahrzeugbedarf an der Materialfahrt wählen | [04/08](../04_grossanlass/08_Transporte-und-Disposition.md) |
| 7 | B | A20: Gmail im Produktivbetrieb (welches Google-Konto ist das Anlass-Postfach, wer erneuert Tokens, sind OAuth-Client und Scopes eingerichtet) und ob Outlook 365 gebraucht wird; bisher ausgelassen, braucht echte Konten | PO nennt Konto und Zuständigen; Outlook zunächst weglassen | [04/05](../04_grossanlass/05_Materialbedarf-und-Beschaffung.md) |
| 8 | B | Docs-Seiten im Documentation-Repo: PHPStan ist grün (2026-10-29, Stand nach E3 c); die Seiten sind lokal erzeugt und gebaut (`scripts/gen-help-docs.mjs`), aber nicht committet, weil der PO die Texte vorher liest | PO liest `help.quick.topics` und `grossanlass.help.topics` (de) und gibt den Commit im Documentation-Repo frei | [05](./05_Chat-Rollen.md) |
| 14 | B | Nicht geprüft: Browser und Playwright für alle bisherigen Durchgänge (E0 bis E3); Screenshots für die Docs erst am Schluss | Nach E3 ein Playwright-Lauf (`HELP_SCREENSHOTS=1`) mit Demo-Daten; Empfehlung: ja | [04/12](../04_grossanlass/12_Umsetzungsstand-und-Plan.md) |
| 15 | B | A12-Reste ausgelassen: Firmenkategorien mit Anfragevorschlag, Kontaktprotokoll Mail/Anruf als eigene Felder, «Anfrage als Zusammenfassung» (heute: Kanalnotiz und Kategorien an der Anfrage vorhanden) | Zuerst Ist-Stand aus dem Code beschreiben (C), dann gezielt ergänzen; Empfehlung: bestehende `asked_via`/Kategorien nutzen | [04/05](../04_grossanlass/05_Materialbedarf-und-Beschaffung.md) |
| 16 | B | Übersetzungen: neue Texte (Wizard, Beschaffung, Hilfekapitel, Stammdaten) nur de und en; fr, it und Varianten fehlen | Übersetzung in einem Durchgang am Schluss; Empfehlung: ja | [AGENTS.md](../../AGENTS.md) |
| 17 | B | Mailbox pro Person: Verbinden-Knopf erscheint nur auf den Seiten, die eine Rolle ohnehin sieht; Freigabe-Knopf bei Bestellungen über der Freigrenze erscheint für alle, das Backend lehnt Nicht-Freigabepersonen ab | Persönlicher Einstieg (Profil) für alle Rollen; Knopf nur für die Freigabeperson; Empfehlung: beides | [04/05](../04_grossanlass/05_Materialbedarf-und-Beschaffung.md) |
| 18 | B | Demo-Daten: Bestellungen ohne Offerte in `mvdb_neu` haben keinen Grund (Spalte neu) | Beim nächsten Demo-Reset füllt der Seed den Grund; nichts tun | [04/05](../04_grossanlass/05_Materialbedarf-und-Beschaffung.md) |
