# Übersetzungen (Weblate)

Instanz: [translate.ematchef.ch](https://translate.ematchef.ch)  
Dateien: `frontend/src/locales/*.json`, Mailtexte `backend/config/mail_templates/*.json`  
App-Codes: siehe `frontend/src/config/languages.ts` und `backend` `app.supported_languages`.

## Erlaubte Sprachen (kein Wildwuchs)

Nur diese Dateien gehören ins Repo und in Weblate:

| Code | Datei | Rolle |
|------|--------|--------|
| `de` | `de.json` | **Quelle App-UI** (Schweizer Deutsch) |
| `en` | `en.json` | Vollübersetzung |
| `fr` | `fr.json` | Vollübersetzung |
| `it` | `it.json` | Vollübersetzung |
| `ch-rm` | `ch-rm.json` | Rumantsch (Lücken → de/en) |
| `de-pfadi` / `de-cevi` / `de-jubla` | `de-pfadi.json` usw. | Delta zu `de` |
| `fr-pfadi` / `fr-cevi` / `fr-jubla` | `fr-pfadi.json` usw. | Delta zu `fr` |
| `it-pfadi` / `it-cevi` / `it-jubla` | `it-pfadi.json` usw. | Delta zu `it` |

Keine `en-US`, `fr-FR`, `it-IT`, `de-CH`, … — kurze Codes = Dateiname = App/DB.

Org-Varianten sind **Deltas** (`{}` reicht als Stub). Fehlende Keys fallen in der App auf die Basis-Locale (`fr-pfadi` → `fr` → `de`).

## Zwei Schichten

| Schicht | Was | Wo |
|--------|-----|-----|
| **App-UI** | alle Produkt-Strings | Weblate Component „App UI“ |
| **Org-Typ-Delta** | Org-Wortschatz (Pfadi/Cevi/Jubla) pro Sprache | Weblate Components „DE/FR/IT Varianten“ |
| **Org-Wörterbuch** (später) | wenige Overrides pro einzelner Org | DB, nicht Weblate |

## Branch-Modell (Übersetzungen am Dev-Branch)

| Rolle | Branch |
|-------|--------|
| Weblate liest (neue Keys aus der Entwicklung) | **`develop`** |
| Weblate pusht Commits | **`weblate`** |
| Auto-Integration | GitHub Action **Weblate integrate develop** (bei Push auf `weblate` und stündlich) → nur in Weblate geänderte Übersetzungen nach **`develop`**, Deutsch nie |
| Staging / Prod | per Release `develop` → `staging` → `prod` (Texte kommen mit dem Branch) |

Weblate bleibt auf **`develop`**; Staging und Prod bekommen Locales nur über den normalen Release-Pfad.

## Weblate-Component (Pflicht-Setup)

### Component A — „App UI“

| Feld | Soll-Wert |
|------|-----------|
| Repository | `git@github.com:eMatChef/eMatChef1.git` (oder linked) |
| Branch | **`develop`** / Push-Branch **`weblate`** |
| Dateiformat | `json-nested`, Einzug 2 Leerzeichen, Schlüssel nicht sortieren |
| Dateimaske | `frontend/src/locales/*.json` |
| Sprachfilter | `^(en\|fr\|it\|ch-rm)$` |
| Basissprachdatei | `frontend/src/locales/de.json` |
| Ausgangssprache | `de_CH` (Datei trotzdem `de.json`) |
| Neue Übersetzung | **deaktivieren** (`none`) |
| Sprachcodes | BCP mit Bindestrich |
| Projekt-Alias | `ch-rm:rm,de:de_CH` |

Org-Varianten **nicht** in dieser Component.

### Components B/C/D — Org-Varianten (je Basis-Sprache)

Linked auf denselben Clone (`weblate://ematchef/app-ui`). Pro Basis eine Component (eigene Quelle). Branch wie App UI: **`develop`**.

**Dateimaske immer** `frontend/src/locales/*.json` — **nicht** `de-*.json`.  
Weblate setzt `*` = Sprachcode: bei Maske `de-*.json` und Code `de-jubla` entsteht fälschlich `de-de-jubla.json`.

| Component | Slug | Template (Quelle) | Dateimaske | Sprachfilter |
|-----------|------|-------------------|------------|--------------|
| DE Varianten | `de-varianten` | `frontend/src/locales/de.json` | `frontend/src/locales/*.json` | `^(de-pfadi\|de-cevi\|de-jubla)$` |
| FR Varianten | `fr-varianten` | `frontend/src/locales/fr.json` | `frontend/src/locales/*.json` | `^(fr-pfadi\|fr-cevi\|fr-jubla)$` |
| IT Varianten | `it-varianten` | `frontend/src/locales/it.json` | `frontend/src/locales/*.json` | `^(it-pfadi\|it-cevi\|it-jubla)$` |

Gemeinsam: Format `json-nested`, neue Übersetzung `none`, BCP mit Bindestrich, Ausgangssprache = Template-Sprache (`de_CH` / `fr` / `it`).

### Component E — „Hilfe“ (ausführliche Hilfe, ab 2026-12)

Alle Texte von docs.ematchef.ch: Doku-Seiten (`pages.*`, Markdown), ausführlicher Teil der Seitenhilfe je Thema, Sidebar- und Seitentexte (`groups.*`, `ui.*`). Eine Zeile `[[demo-konten]]` bzw. `[[demo-totp]]` unverändert lassen (wird zu den Demo-Konten). Deutsch wird in der App bearbeitet (Recht «Hilfe bearbeiten», [knowledge/02_core/09](../knowledge/02_core/09_Hilfesystem-eMatHelp.md)), alle anderen Sprachen nur hier.

| Feld | Soll-Wert |
|------|-----------|
| Branch | **`develop`** / Push-Branch **`weblate`** (wie Component A) |
| Dateiformat | `json-nested` |
| Dateimaske | `frontend/src/locales/help/*.json` |
| Sprachfilter | `^(en\|fr\|it\|ch-rm)$` |
| Basissprachdatei | `frontend/src/locales/help/de.json` |
| Neue Übersetzung | **deaktivieren** (`none`) |

Anlegen (einmalig, erst wenn `frontend/src/locales/help/` auf `develop` liegt):

1. translate.ematchef.ch → Projekt eMatChef → **Komponente hinzufügen** → Reiter **Aus bestehender Komponente** (gleiches Repo wie Component A, kein zweiter Klon).
2. Name **Hilfe**, Slug `hilfe`, bestehende Komponente: die App-UI-Komponente (Component A).
3. Dateiformat, Dateimaske, Basissprachdatei, Sprachfilter und «Neue Übersetzung» wie in der Tabelle setzen; «Einsprachige Basissprachdatei» = `frontend/src/locales/help/de.json`, «Vorlage für neue Übersetzungen» leer lassen.
4. Speichern → Weblate findet `en`, `fr`, `it`, `ch-rm` (leere Dateien `{}`) und zeigt die deutschen Texte als Quelle.
5. Push läuft wie bei Component A über den Branch `weblate`; der Workflow **Weblate integrate develop** bringt die Übersetzungen nach `develop`, die Docs übernehmen sie beim nächsten Build.

### Component F — „Mailtexte“

Texte der System-Mails und ihrer Meldungen. Platzhalter wie `{{verify_url}}` unverändert übernehmen (`MailTemplateFilesTest` prüft das). Fehlende Texte erscheinen auf Deutsch. Texte, die der Superadmin in der App überschreibt, haben Vorrang und liegen nicht im Repository.

| Feld | Soll-Wert |
|------|-----------|
| Branch | **`develop`** / Push-Branch **`weblate`** (wie Component A) |
| Dateiformat | `json-nested` |
| Dateimaske | `backend/config/mail_templates/*.json` |
| Sprachfilter | `^(en\|fr\|it)$` |
| Basissprachdatei | `backend/config/mail_templates/de.json` |
| Neue Übersetzung | **deaktivieren** (`none`) |

Anlegen (einmalig): wie Component E über **Aus bestehender Komponente**, Name **Mailtexte**, Slug `mailtexte`.

## Sync-Flow

1. Dev fügt Keys in **`de.json`** auf **`develop`** ein → Push.  
2. Weblate **Update** (Webhook oder manuell) — sieht neue Strings.  
3. Übersetzer speichern in Weblate → Push auf Branch **`weblate`**.  
4. Action **Weblate integrate develop** gleicht je Schlüssel ab (`scripts/merge-weblate-locales.mjs`), öffnet den PR `chore/weblate-locales`, startet die CI, meldet das grüne Ergebnis als Commit-Status «CI ok» (Checks aus `workflow_dispatch` zählen am PR nicht), mergt bei Erfolg nach **`develop`** und stösst die Develop-Deployments an (`scripts/merge-automation-pr.sh`). Leere Werte und Schlüssel ohne deutsche Quelle werden nicht übernommen. Haben beide Seiten denselben Text geändert, gilt Weblate, und der Lauf zeigt eine Warnung. Der Übernahme-Commit hat `develop` und `weblate` als Eltern und wird mit Merge-Commit gemergt (kein Squash), damit Weblate danach konfliktfrei aktualisiert. Baut `weblate` auf einem über 30 Tage alten Stand auf oder ändert andere Dateien, bricht der Lauf ab.  
5. Release nach **`prod`** wenn bereit (PR / Fast-forward).

Umstellung Droplet: `docs/weblate-switch-to-develop.sh`.

## Translate-Droplet / Weblate-Betrieb (Checkliste)

App-Droplets (develop/staging/prod) brauchen für Übersetzungen **nichts Extra** — CD holt Locales mit dem Branch.

Auf **translate.ematchef.ch** einmal prüfen:

1. **Repository-Branch** = `develop`, **Push-Branch** = `weblate` (App UI + Varianten).
2. **Commit / Push:** unter App UI → Operationen → Repository-Wartung idealerweise **Auto-Commit + Auto-Push** (sonst manuell Commit+Push nach Übersetzen).
3. **Update von GitHub:** Webhook oder regelmässiges Update, damit neue Keys aus `develop` ankommen.
4. **SSH Deploy-Key** mit Write-Zugriff aufs Repo (Push auf `weblate`).
5. Diagnose **„Doppelte Dateimaske“** (App UI + Varianten teilen `de.json`/`fr.json`/`it.json`) stört den Sync nicht; langfristig per Sprachfilter/Template bereinigen.

## README-Badges (live)

Die Sprach-Badges in der `README.md` kommen von Weblate-Widgets:

```
https://translate.ematchef.ch/widget/ematchef/-/<lang>/svg-badge.svg
```

Codes: `de_CH` (Quelle), `en`, `fr`, `it`, `rm` (Alias `ch-rm`).

**Voraussetzung:** Widgets ohne Login erreichbar. Falls 302 auf `/accounts/login/`:

1. `bash docs/weblate-enable-public-badges.sh` — setzt Projekt **Public**
2. In Weblate-`.env`: `WEBLATE_REQUIRE_LOGIN=0`, dann `docker compose up -d`
3. Prüfen: `curl -sI https://translate.ematchef.ch/widget/ematchef/-/en/svg-badge.svg` → `200`

Übersetzen bleibt login-pflichtig; anonym nur Lesen/Badges. Registrierung kann weiterhin geschlossen bleiben (`WEBLATE_REGISTRATION_OPEN=0`).

## Anti-Wildwuchs-Checkliste

- [ ] App UI-Filter ohne Org-Varianten  
- [ ] Varianten-Components: Maske `*.json` + enger Sprachfilter (nie `de-*.json` bei Codes `de-…`)  
- [ ] `new_lang=none` überall  
- [ ] Neue Variante = Code in `languages.ts` + Backend + Locale-Stub + Weblate-Sprache + Filter  
- [ ] Varianten bleiben Deltas, keine Vollkopien  
- [ ] Keine Dateien wie `de-de-jubla.json` / `fr-fr-pfadi.json` im Repo  
- [ ] Repo-Branch = `develop`, Push-Branch = `weblate`

## Weblate Setup-Skripte

- `docs/weblate-setup-org-variants.sh` — Sprachen + DE/FR/IT-Components  
- `docs/weblate-switch-to-develop.sh` — Branch `develop` + Clone neu  
- `docs/weblate-enable-public-badges.sh` — Projekt Public + Hinweise für Live-Badges
