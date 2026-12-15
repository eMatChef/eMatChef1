# Demo-Seed

Demo-Szenarien für Entwicklung und Test mit den Befehlen app:demo:sync, verify, status, adopt, reset und legacy-rename.

Die Demo-Szenarien füllen Development, Staging und den lokalen Rechner mit nachvollziehbaren Testdaten (Departments, Mitglieder, Verwaltungsbereiche, Material, Aktivitäten). Sie werden mit Symfony-Console-Befehlen `app:demo:*` gesteuert. Konten und Passwort stehen auf der Seite [Testumgebung](https://docs.ematchef.ch/de/entwicklung/testumgebung).

::: danger TESTDATEN
Demo-Seeds sind ausschliesslich für Testumgebungen. In **Production** sind alle Demo-Befehle gesperrt. Verwende keine echten Personen- oder Vereinsdaten.
:::

## Szenarien


| Schlüssel (`--scenario`) | Inhalt                                                                                                                                                                          |
| ------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `materialverwaltung`     | Demo-Materialverwaltung mit Organisationsstruktur, Rollen, Inventar, Beispiel-Aktivitäten, einem gemeinsamen Lager mit «Demo Abteilung Süd» und einer Gruppen-Aktivität (Wölfe) |
| `grossanlass-event`      | Grossanlass als Event                                                                                                                                                           |
| `grossanlass-camp`       | Grossanlass als Camp                                                                                                                                                            |
| `grossanlass-setup`      | Grossanlass mit offener Ersteinrichtung (nicht freigegeben, ohne Material- und Prozessdaten)                                                                                    |


Weitere Schlüssel gibt es nicht; ein unbekannter Schlüssel wird mit der Liste der bekannten abgewiesen.

## Befehle aufrufen

Alle Befehle laufen im Backend-Container. Lokal (Docker Compose, unter Windows in der WSL-Shell) im Projektverzeichnis:

```bash
docker compose exec backend php bin/console app:demo:status
```

Jeder Befehl zeigt seine Optionen mit `--help`:

```bash
docker compose exec backend php bin/console help app:demo:sync
```

## Übersicht


| Befehl                   | Wirkung                                                               | Schreibt?           | Umgebung                        |
| ------------------------ | --------------------------------------------------------------------- | ------------------- | ------------------------------- |
| `app:demo:status`        | Szenarien, Department, Demo-Zeit, Ledger-Einträge, Reset-Fähigkeit    | nein                | local, develop, staging         |
| `app:demo:verify`        | Prüft Identität, Ownership und Invarianten                            | nein                | local, develop, staging         |
| `app:demo:sync`          | Ergänzt Szenarien additiv und idempotent                              | ja (nur hinzufügen) | local, develop, staging         |
| `app:demo:adopt`         | Ordnet ein bestehendes Demo-Department ausdrücklich einem Szenario zu | ja (Zuordnung)      | local, develop, staging         |
| `app:demo:reset`         | Setzt ein Szenario zurück (**destruktiv**)                            | ja (löscht)         | nur local; develop mit Freigabe |
| `app:demo:legacy-rename` | Kennzeichnet alte Demo-Strukturen mit «old-»                          | ja (nur Namen)      | **nur local**                   |


### `app:demo:sync`

Ergänzt ein oder alle Szenarien. Es wird nie gelöscht, und Zustände oder die Demo-Uhr werden nicht überschrieben.


| Option             | Bedeutung                                          |
| ------------------ | -------------------------------------------------- |
| `--scenario=<key>` | Genau ein Szenario                                 |
| `--all`            | Alle Szenarien                                     |
| `--dry-run`        | Berechnet, was angelegt würde, und schreibt nichts |


Genau eines von `--scenario` oder `--all` ist nötig.

```bash
# Probelauf für alle Szenarien
docker compose exec backend php bin/console app:demo:sync --all --dry-run

# Ein Szenario wirklich synchronisieren
docker compose exec backend php bin/console app:demo:sync --scenario=materialverwaltung

# Alle Szenarien
docker compose exec backend php bin/console app:demo:sync --all
```

Die Ausgabe nennt je Szenario, wie viele Elemente neu angelegt wurden und wie viele schon vorhanden waren, dazu Hinweise und Konflikte. Endet ein Szenario mit einem Fehler, ist der Exit-Code ungleich 0.

### `app:demo:verify`

Nur lesend. Prüft, ob das Szenario-Department einen Szenario-Schlüssel und `demo_mode` trägt und die Invarianten gelten.


| Option             | Bedeutung          |
| ------------------ | ------------------ |
| `--scenario=<key>` | Genau ein Szenario |
| `--all`            | Alle Szenarien     |


```bash
docker compose exec backend php bin/console app:demo:verify --all
```

Bei Verstössen werden sie je Szenario aufgelistet und der Exit-Code ist ungleich 0. Das eignet sich als Prüfschritt in Skripten.

### `app:integrity:check`

Lesende Gesamtprüfung nach einem Neuaufbau oder Seeding: Rollen passen zum Department-Typ, höchstens eine Adminrolle je Profil, alle IDs entsprechen dem Register, alle QR-Codes haben ein gültiges Prüfzeichen. Verstösse werden aufgelistet, der Exit-Code ist dann ungleich 0.

```bash
docker compose exec backend php bin/console app:integrity:check
```

### `app:demo:status`

Nur lesend, keine Optionen. Zeigt je Szenario Department (mit ID), Demo-Zeit, Offset in Sekunden, Anzahl Ledger-Einträge und ob ein Reset möglich ist.

```bash
docker compose exec backend php bin/console app:demo:status
```

### `app:demo:adopt`

Ordnet ein **bestehendes** Department einem Szenario zu, damit `sync` und `verify` es kennen. Die Zuordnung erfolgt nur über die ID, nie über den Namen; das Department muss `demo_mode` tragen, ein echtes Department wird abgewiesen.


| Option              | Bedeutung                    |
| ------------------- | ---------------------------- |
| `--scenario=<key>`  | Das Szenario (Pflicht)       |
| `--department=<id>` | ID des Departments (Pflicht) |


```bash
docker compose exec backend php bin/console app:demo:adopt --scenario=grossanlass-camp --department=<department-id>
```

### `app:demo:reset` — destruktiv

::: danger LÖSCHT DATEN
`reset` ist ein löschender Befehl. Nur auf einer Umgebung ausführen, deren Daten wegwerfbar sind, und nie auf Staging oder Production (dort immer gesperrt).
:::


| Option             | Bedeutung                                                           |
| ------------------ | ------------------------------------------------------------------- |
| `--scenario=<key>` | Das Szenario (Pflicht)                                              |
| `--confirm=<key>`  | Muss dem Szenario-Schlüssel entsprechen, sonst bricht der Befehl ab |


```bash
docker compose exec backend php bin/console app:demo:reset --scenario=materialverwaltung --confirm=materialverwaltung
```

Ob ein Szenario den Reset kennt, zeigt `app:demo:status` («Reset: ja/nein»); sonst antwortet der Befehl mit «Reset … ist noch nicht verfügbar» und löscht nichts. Bei `materialverwaltung` setzt der Reset nur die Zeitleiste zurück (siehe unten). Ein Reset behält die Department-ID und läuft unter Lock und Transaktion.

### `app:demo:legacy-rename` — nur lokal

Kennzeichnet frühere Demo-Departments und -Gruppen mit dem Präfix `old-`, damit sie nicht mit den neuen Szenarien verwechselt werden. Geändert werden nur Anzeigenamen; IDs, Benutzer, Mitgliedschaften und Daten bleiben, es wird nichts gelöscht. Der Befehl ist nur lokal erlaubt (auch als Probelauf).


| Option             | Bedeutung                                                           |
| ------------------ | ------------------------------------------------------------------- |
| *(keine)*          | Probelauf: zeigt den Plan und den Bestätigungscode, schreibt nichts |
| `--execute`        | Führt die Umbenennung wirklich aus                                  |
| `--confirm=<code>` | Bestätigungscode aus dem Probelauf, nötig mit `--execute`           |


```bash
# 1. Probelauf (Standard): Plan und Code anzeigen
docker compose exec backend php bin/console app:demo:legacy-rename

# 2. Ausführen mit dem angezeigten Code
docker compose exec backend php bin/console app:demo:legacy-rename --execute --confirm=<code>
```

Passt der Code nicht mehr zum aktuellen Plan (die Daten haben sich geändert), bricht der Befehl ab; dann erneut den Probelauf starten.

## Zeitreise in der Materialverwaltung

Nur lokal und auf Develop. Springt man mit der Uhr im Header vorwärts, gibt die Demo das Material aus und nimmt es wieder zurück:


| Uhr auf                     | Ergebnis                                                                                            |
| --------------------------- | --------------------------------------------------------------------------------------------------- |
| ab 14.05.2027 14:00         | «Pfingstlager mit Abteilung Süd» am Anlass: eigenes Material und das von Abteilung Süd ist draussen |
| ab 17.05.2027 18:00         | Pfingstlager zurückgegeben (Einlagern und Abschliessen macht man selbst)                            |
| ab 22.05.2027 08:30 / 17:30 | «Wölfe: Waldtag» ausgegeben / zurück                                                                |


Rückwärts springen fragt nach und setzt nur diese zwei Aktivitäten auf «genehmigt» zurück; was man daran von Hand gemacht hat, geht verloren. Auf Staging springt nur die Uhr, das Material bleibt im Lager.

## Verhalten beim Synchronisieren

- **Idempotent.** `sync` kann beliebig oft laufen. Vorhandenes wird nicht doppelt angelegt.
- **Ownership-Ledger.** Die Tabelle `demo_seed_record` hält fest, welche Datensätze ein Szenario angelegt hat (je Szenario und Seed-Schlüssel). Nur was dort als Seed-Eigentum steht, darf der Seed später anpassen oder entfernen.
- **Schutz manueller Änderungen.** `sync` vergleicht Katalog, aktuellen Stand und zuletzt vom Seed Geschriebenes. Wurde ein Wert von Hand geändert, wird er nicht überschrieben, sondern als «Abweichung» gemeldet. Ein vorhandener Datensatz ohne Ledger-Eintrag wird nur bei nachweislicher Ownership übernommen, sonst als «Konflikt» gemeldet und nicht verändert.
- **Echte Daten bleiben unberührt.** Szenarien arbeiten nur in Departments mit eigenem Szenario-Schlüssel und `demo_mode`. Departments ohne Schlüssel werden nicht angefasst.
- **Keine parallelen Läufe.** Pro Szenario gilt ein Lock; wer ihn nicht erhält, bricht mit Meldung ab.
- **Dry-Run.** `sync --dry-run` zeigt, was passieren würde. `legacy-rename` ist ohne `--execute` immer ein Probelauf.

## Sicherheitsgrenzen je Umgebung

Die Umgebung wird über `EMATCHEF_ENV_NAME` benannt: `local`, `develop`, `staging` oder `production`. Fehlt der Name auf einem Produktions-Kernel oder ist er unbekannt, brechen die Befehle ab.


| Umgebung                                            | Hinzufügend (`sync`, `verify`, `adopt`) | Löschend (`reset`)                    | `legacy-rename` |
| --------------------------------------------------- | --------------------------------------- | ------------------------------------- | --------------- |
| `local` (Nicht-prod-Kernel, Name leer oder `local`) | erlaubt                                 | erlaubt                               | erlaubt         |
| `develop`                                           | erlaubt                                 | nur mit `EMATCHEF_DEMO_DESTRUCTIVE=1` | gesperrt        |
| `staging`                                           | erlaubt                                 | **gesperrt**                          | gesperrt        |
| `production`                                        | **gesperrt**                            | **gesperrt**                          | gesperrt        |


Zusätzlich müssen die Dev-Tools der Umgebung aktiv sein (`EMATCHEF_DEV_TOOLS` bzw. nicht-produktiver `APP_ENV`). Die Umgebungsvariablen setzt der Betrieb; hier stehen keine Zugangsdaten.

## Typischer Ablauf lokal

```bash
docker compose exec backend php bin/console app:demo:status
docker compose exec backend php bin/console app:demo:sync --all --dry-run
docker compose exec backend php bin/console app:demo:sync --all
docker compose exec backend php bin/console app:demo:verify --all
```
