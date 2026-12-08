# 00 Arbeitsstand

Kurze Statusseite. Stand: 2026-12-07.

## Arbeitsweise seit Dezember 2026

Die drei parallelen Chats (A Neuaufbau, B GA-Umsetzung, C Architektur und Doku) und ihre gemeinsame Arbeitskopie sind beendet. Heute gilt:

- **Ein Issue, ein Worktree, ein Branch, ein PR.** Branches heissen `feat/…`, `fix/…`, `docs/…`, `ci/…`.
- Der Hauptordner läuft auf dem lokalen Branch `lokal/integration` (nie gepusht) mit dem einzigen Docker-Stack. Zum Zeigen wird ein Feature-Branch dort lokal gemergt.
- Gepusht werden nur Feature-Branches. PRs nach `develop` legt der PO selbst an; Merge erst nach «lokal ok», Issue schliessen erst nach «dev ok».
- Keine Hinweise auf KI-Werkzeuge in Commits, Branches, PRs oder Issues.

[05 Chat-Rollen](./05_Chat-Rollen.md) und [07 Worktree-Plan](./07_Worktree-Plan.md) sind damit historisch.

## Stand

- Neuaufbau (Rollen `dep-`/`ga-`, IDs, QR, Ausgangsschema, URL `/dep/`) ist auf `develop` (PR #378). Lokale DB: `mvdb_neu`.
- Grossanlass: Arbeitsvorrat und Stand je Modul in [04_grossanlass/12](../04_grossanlass/12_Umsetzungsstand-und-Plan.md); bekannte Abweichungen in `docs/grossanlass/OFFENE-PUNKTE.md`.
- Öffentliche Doku: docs.ematchef.ch (Repository `documentation`). Die Seitenhilfe entsteht aus `frontend/src/locales/de.json` mit `scripts/gen-help-docs.mjs`.
- Offene Fragen an den PO: [06](./06_Offene-Fragen.md).
- `knowledge/` und `docs/` zusammenführen: Issue #365.
