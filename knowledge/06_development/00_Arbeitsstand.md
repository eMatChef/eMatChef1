# 00 Arbeitsstand

Kurze Statusseite. Stand: 2026-12-18.

## Arbeitsweise seit Dezember 2026

Die drei parallelen Chats (A Neuaufbau, B GA-Umsetzung, C Architektur und Doku) und ihre gemeinsame Arbeitskopie sind beendet. Heute gilt:

- **Ein Issue, ein Worktree, ein Branch, ein PR.** Branches heissen `feat/…`, `fix/…`, `docs/…`, `ci/…`.
- Der Hauptordner läuft auf dem lokalen Branch `lokal/integration` (nie gepusht) mit dem einzigen Docker-Stack. Zum Zeigen wird ein Feature-Branch dort lokal gemergt.
- Gepusht werden nur Feature-Branches. PRs nach `develop` legt der PO selbst an; Merge erst nach «lokal ok», Issue schliessen erst nach «dev ok».
- Keine Hinweise auf KI-Werkzeuge in Commits, Branches, PRs oder Issues.

[05 Chat-Rollen](./05_Chat-Rollen.md) und [07 Worktree-Plan](./07_Worktree-Plan.md) sind damit historisch.

## Stand

- Neuaufbau (Rollen `dep-`/`ga-`, IDs, QR, Ausgangsschema, URL `/dep/`) ist auf `develop` und dev (PR #378); Benutzer und Rollen abgeschlossen (PR #410). Ist-Stand der Rechte: [02_core/01](../02_core/01_Benutzer-Rollen-und-Zugriffspruefung.md#abgleich-ist--zielbild-stand-code-2026-12-18).
- Login und Sicherheit: Passkeys (Login ohne Passwort und als zweiter Faktor, PR #404), TOTP mit Recovery Codes, Step-up, Konten ohne Passwort mit Mail-Code (PR #401), Login-Anbieter MiData/Google durch den Superadmin konfigurierbar, Sicherheits-Monitoring. Überblick: [01/07](../01_architecture/07_Sicherheit-und-Berechtigungen.md).
- Firmenportal: Firmen durch Superadmin und Org-/Suborg-Admins anlegen (PR #463), Favoriten (PR #442), Reparaturvorlagen der Firmen (PR #444), nur aktive Firmen erhalten Aufträge (PR #441). Überblick: [02_core/13](../02_core/13_Firmenportal.md).
- Geräte und Scannen: Scanner-Modul mit zentraler Auflösung, Scannen in Inventarübersicht und Header-Suche (PR #479, #480). Überblick: [02_core/12](../02_core/12_Geraete-und-Scannen.md).
- Demo: Department-Demo mit Zeitreise (PR #391), Demo-Szenarien auf dev zurücksetzen (PR #416). Departments deaktivieren, reaktivieren und löschen durch den Superadmin (PR #464).
- Hilfe: Hilfetexte und Doku-Seiten in der App bearbeiten, Sync auf docs.ematchef.ch (PR #402, #423, #468).
- Grossanlass: Arbeitsvorrat und Stand je Modul in [04_grossanlass/12](../04_grossanlass/12_Umsetzungsstand-und-Plan.md); bekannte Abweichungen in `docs/grossanlass/OFFENE-PUNKTE.md`.
- Architektur-Tasks: [03 Arbeitsvorrat](./03_Architektur-Arbeitsvorrat.md). Offene Fragen an den PO: [06](./06_Offene-Fragen.md).
- Öffentliche Doku: docs.ematchef.ch (Repository `documentation`). Die Seitenhilfe entsteht aus `frontend/src/locales/de.json` mit `scripts/gen-help-docs.mjs`.
- `knowledge/` und `docs/` zusammenführen: Issue #365.
