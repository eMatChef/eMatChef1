# 01 Codeanalyse-Indizes

Zwei lokale, nicht versionierte Indizes für Abhängigkeitsfragen. Sie ersetzen keine Dokumentation in `knowledge/`, sondern liefern technische Rohdaten. Reihenfolge der Nutzung: `CLAUDE.md`, Abschnitt „Code analysis tools“.

## Indizes

| Index | Inhalt | Erzeugt durch | Ablage |
| --- | --- | --- | --- |
| Architekturindex | Frontend-Aufruf → Route → Controller, Importeure der API-Funktionen, Entity → Tabelle/Assoziationen | `scripts/arch-index.py` (Quellen: `debug:router`, Doctrine-Metadaten, `frontend/src`) | `.arch-index/*.tsv` |
| Graphify-Codegraph | Imports, Aufrufe, Klassen/Methoden, Vererbung in PHP, TS und Vue (`<script>`) | `graphify` (nur AST, kein LLM) | `graphify-out/graph.json` |

- `IMPLEMENTIERT` `endpoints.tsv` markiert jede Verbindung als `EXTRACTED` (deterministisch), `AMBIGUOUS` (Laufzeitwert entscheidet, Kandidaten in `other_candidates`) oder `UNRESOLVED` (URL erst zur Laufzeit bekannt). `frontend/src/_archive/` und `*.spec.ts` werden nicht erfasst.
- `IMPLEMENTIERT` Graphify ignoriert Dokumentation, Locales und `_archive` über `.graphifyignore`; Migrationen und Tests sind enthalten.
- `ENTSCHIEDEN` Keine Graphify-Skills, -Hooks, MCP-Server oder Hintergrundprozesse (`graphify install`, `claude install`, `hook install`, `watch` nicht verwenden). `graphify-out/`, `.graphify/`, `.graphifyignore` und `.arch-index/` stehen nur in `.git/info/exclude`.

## Abfragen

```bash
grep pack-session .arch-index/endpoints.tsv          # Aufrufstelle, Route, Controller
grep -P '\tgetPackSessionPresence\t' .arch-index/api-consumers.tsv
grep -P '^App\\Entity\\Activity\t' .arch-index/associations.tsv
graphify path "useMaterialJourneyPresence.ts" "activityPackSession.ts"
graphify explain "AdminCapabilityChecker"
```

## Veraltet? (Prüfung vor Nutzung)

Keine Ausgabe bedeutet aktuell. Gelöschte Dateien erkennt die Prüfung nicht; nach Branch-Wechseln meldet sie wegen geänderter Zeitstempel eher zu viel.

```bash
# Architekturindex
find backend/src/Controller backend/src/Entity backend/config/routes* frontend/src \
  -newer .arch-index/routes.tsv -type f | head -3
# Graphify
find backend/src backend/migrations backend/tests frontend/src -newer graphify-out/graph.json \
  -type f \( -name '*.php' -o -name '*.ts' -o -name '*.vue' \) | head -3
```

## Aktualisieren (nur den betroffenen Index)

| Geändert | Befehl | Dauer |
| --- | --- | --- |
| Routen, Controller, Entities, API-Module, Importe in `frontend/src` | `python3 -I scripts/arch-index.py` (Backend-Container muss laufen) | ~7 s |
| PHP-, TS- oder Vue-Code allgemein | `graphify update . --no-cluster` | ~80 s |

Vollständiger Neuaufbau nur bei kaputtem Graph oder Graphify-Upgrade: `graphify extract . --code-only` (~2,5 min).

## Einrichtung und Rückbau

Einrichtung (Benutzerbereich, ohne Admin-Rechte):

```bash
python3 -m venv ~/.local/share/graphify-venv
~/.local/share/graphify-venv/bin/pip install "graphifyy==0.9.95"
# ~/.local/bin/graphify: Wrapper mit GRAPHIFY_BACKEND=none und GRAPHIFY_QUERY_LOG_DISABLE=1
```

Rückbau: `rm -rf ~/.local/share/graphify-venv ~/.local/bin/graphify graphify-out .graphify .graphifyignore .arch-index` und die Einträge in `.git/info/exclude` entfernen.

## Grenzen

- `IMPLEMENTIERT` Graphify erkennt keine Symfony-Routen-Attribute und keine Doctrine-Beziehungen; das deckt der Architekturindex ab.
- `IMPLEMENTIERT` Controller → Service und Service → Entity gibt es nur auf Klassenebene (Graphify-Imports/-Aufrufe); methodengenau über LSP.
- `IMPLEMENTIERT` Der TypeScript-LSP sieht keine `.vue`-Dateien und löst `@/`-Imports dateiübergreifend nicht zuverlässig auf; für Frontend-Referenzen Index bzw. Graphify verwenden.
- `IMPLEMENTIERT` Graphify meldet Teil-Extraktion für `frontend/src/api/materials.ts` und `frontend/src/api/grossanlassUebersicht.ts` (Parserfehler, Ursache ungeprüft).
