# 07 Worktree-Plan

Plan für die Umstellung von einem gemeinsamen Arbeitsbaum auf Git-Worktrees, **nach Abschluss des Neuaufbaus**. Heute gilt: ein gemeinsamer Arbeitsbaum auf `feat/neuaufbau` (Entscheid PO, 2026-10-29). **Es werden noch keine Worktrees angelegt und keine Umgebungen verändert.** Chat-Regeln: [05](./05_Chat-Rollen.md).

## Zielbild

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-29) Jeder ausführende Chat (A, B) hat einen eigenen Worktree und Branch, bei Bedarf mit isolierter Testumgebung und Datenbank.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-29) Ein gemeinsamer **Integrations-Worktree** enthält den zusammengeführten Entwicklungsstand. Das vollständige eMatChef ist weiterhin unter **einer** lokalen Adresse testbar (die Umgebung des Integrations-Worktrees).
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-29) Der Master koordiniert Aufgaben, Abhängigkeiten und Integration.

## Voraussetzungen

1. Neuaufbau abgenommen (Task 10 des [Plans](./02_Umsetzungsplan-Neuaufbau.md)).
2. A und B haben ihren Stand committet; im Arbeitsbaum liegen keine ungespeicherten Änderungen und keine gestagten Fremdänderungen.
3. Sicherung (siehe unten) ist erstellt und geprüft.

## Ablauf der Umstellung

1. **Sichern:** Alle Branches und Stashes auflisten; Backup-Branch oder Bundle des heutigen Stands (`git bundle`); Datenbank-Dumps der benutzten Datenbanken (Entwicklung, Test) mit Wiederherstellungsprobe.
2. **Struktur festlegen:** Branch-Namen und Ordner für A, B, C und Integration (z. B. `integration/dev`); Entscheid des PO, welcher Zweig der gemeinsame Integrationszweig ist.
3. **Worktrees anlegen:** je Chat ein Ordner neben dem Hauptordner; C arbeitet auf einem Doku-Branch. Laufende Chats wechseln mit `EnterWorktree` oder starten neu in ihrem Ordner.
4. **Umgebungen:** je Worktree eigene Ports, Container-Namen (Compose-Projekt), Test-Datenbank und `node_modules` nach Bedarf; die Rezepte der isolierten Stacks (eigene `val_*`-Datenbanken, eigener Backend-Port) sind in den Arbeitsnotizen. Nur eine Umgebung (Integration) ist dauerhaft die vollständige App; die anderen starten nur bei Bedarf.
5. **Statusdateien:** `00_Arbeitsstand.md` wird pro Chat getrennt geführt, damit keine Merge-Konflikte entstehen; `knowledge/` bleibt im Besitz von C, die Ist-Zeilen ändern A und B in ihrem Bereich.

## Fertigstellung einer Aufgabe (Ziel)

1. Änderungen und Tests prüfen; lokal committen.
2. Branch auf GitHub sichern (Push **nach Freigabe des PO**).
3. Per PR in den Integrationszweig übernehmen (nach Freigabe).
4. Integrationstests: Backend, Frontend, Migrationen, Rollen und betroffene Funktionen.
5. Bei Erfolg den gemeinsamen Teststand aktualisieren (Integrations-Worktree).
6. Erst nach bestätigtem Merge, gesichertem Stand und Prüfung auf ungesicherte Änderungen den abgeschlossenen Worktree entfernen.
7. Nicht mehr benötigte Testcontainer, Volumes und Datenbanken kontrolliert bereinigen (Liste anzeigen, dann mit Freigabe).

## Backup und Sicherheit

- Vor der Umstellung Änderungen, Branches und Datenbanken sichern. GitHub sichert die Git-Historie, ersetzt aber kein Datenbank-Backup.
- Vor riskanten Migrationen ein Datenbank-Backup erstellen und die Wiederherstellung prüfen.
- Niemals ungespeicherte Änderungen oder nicht integrierte Branches automatisch löschen. Alte Branches erst entfernen, wenn Integration und Sicherung bestätigt sind.
- Keine produktiven Datenbanken oder Volumes beim Aufräumen anfassen (heute gibt es keine; die Regel gilt trotzdem).
- Möglichst wenige lokale Duplikate und Docker-Umgebungen behalten.

## Offen

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-29) Der gemeinsame Integrationszweig heisst `integration/dev` und geht (nach Freigabe des PO) nach GitHub.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-29) Die Integrationsumgebung läuft unter **derselben lokalen Adresse wie heute**; dort sieht der PO die zusammengeführte Version. Die Worktrees der Chats laufen auf anderen Ports (etwa 8080 aufwärts).
- `UNKLAR` Ob der Aufbau der Container pro Worktree oder nur für Integration nötig ist (je Chat bei Bedarf).
- `UNKLAR` Wie das Repository `documentation` in dieses Schema passt (eigenes Repository, aktuell lokaler Zweig `feat/ga-dev-docs` ohne Push).
