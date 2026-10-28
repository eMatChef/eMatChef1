# 05 Chat-Rollen

Zuständigkeit, Regeln und Start für die drei parallelen Chats. Statusseite: [00](./00_Arbeitsstand.md); Fragen: [06](./06_Offene-Fragen.md).

## Zuständigkeit

| Chat | Darf ändern | Darf nicht |
| --- | --- | --- |
| **A Neuaufbau** | Backend-Grundlagen (IDs, QR, Rollen, Schema, Seeds), Basismigration, `knowledge/` nur Ist-Abschnitte der Neuaufbau-Tasks | GA-Fachlogik der Phase E |
| **B GA-Umsetzung** | GA-Code (`Grossanlass*`), GA-Seiten, GA-Hilfe, Ist-Zeilen in `04_grossanlass/`, Stand in `04/12` und im Plan | Neuaufbau-Grundlagen, Department-Fachlogik, Entscheide |
| **C Architektur und Doku** | `knowledge/` (Entscheide, Konzepte, Doku), Docs-Repository | Produktcode |

Gilt für alle Chats: ENTSCHIEDEN in `knowledge/` ist bindend; was `UNKLAR` heisst, wird nicht gebaut, sondern als Frage eingetragen.

## Gemeinsame Regeln

- **Start:** nur [00](./00_Arbeitsstand.md), den Abschnitt der eigenen Task im Plan und das betroffene Moduldokument lesen. Kein Durchlesen von `knowledge/`. Abhängigkeiten mit `.arch-index/` messen ([01](./01_Codeanalyse-Indizes.md)).
- **Fragen:** zuerst `knowledge/` und [06](./06_Offene-Fragen.md) prüfen. Nur fragen, wenn es mindestens zwei Optionen gibt; mit Empfehlung und gesammelt je Task. Fragen und Antworten in [06](./06_Offene-Fragen.md) eintragen, die Antwort danach ins Moduldokument übernehmen und die Frage streichen.
- **Task-Ablauf:** eine Task nach der anderen; am Ende Bericht (umgesetzt, geprüft, offen), [00](./00_Arbeitsstand.md) nachführen, auf die Freigabe warten.
- **Git:** nie pushen; nur auf ausdrückliche Freigabe committen; nur eigene Pfade stagen und mit Pfadangabe committen; keine KI-Hinweise in Commit- und PR-Texten.
- **Hilfe:** Für jede geänderte Seite im selben Schritt Schnellhilfe und Docs-Seite ([02_core/09](../02_core/09_Hilfesystem-eMatHelp.md)); Screenshots erst am Schluss.
- **Kontext sparen:** pro Task ein frischer Chat oder `/compact` bei etwa 60 % Füllung; grosse Suchen als Unterauftrag; Plugins nur laden, wo nötig (Entwurf und Planung `superpowers`, Umsetzung Playwright und LSP).

## Start eines neuen Chats

Zwei Zeilen genügen: «Lies `knowledge/06_development/05_Chat-Rollen.md` und `00_Arbeitsstand.md`. Rolle: A, B oder C.»
