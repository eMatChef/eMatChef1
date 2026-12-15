# Grossanlass: Ersteinrichtung

Verbindliche Ersteinrichtung und Freigabe eines Grossanlasses: Pflichtbereiche, Rechte, serverseitige Sperre und Einführungs-Tour.

Ein neu angelegter Grossanlass ist **nicht freigegeben**. Zuerst richten MW, Co-MW und OK-Leitung ihn ein, dann gibt MW oder OK-Leitung ihn frei. Erst danach steht er allen Rollen offen. Bestehende Grossanlässe sind bei der Einführung als freigegeben übernommen worden und werden nicht gesperrt.

::: danger TESTUMGEBUNG
Die Beispiele gelten für Development und Staging mit Testdaten. Keine echten Personen- oder Vereinsdaten verwenden.
:::

## Drei unabhängige Angaben

Der **GA-Typ** (Lager oder Event), die **teilnehmenden Departments** und die **Material verleihenden Departments** sind getrennte Entscheidungen. Teilnahme setzt keine Materialleihe voraus und löst keine aus, und umgekehrt.

## Pflichtbereiche

1. **Stammdaten:** Name, Ort, GA-Typ (Lager oder Event) und ein gültiger Zeitraum; das Ende ist Pflicht.
2. **Ressorts und Verantwortlichkeiten:** mindestens ein Ressort oder Bereich mit einer Leitung (Gruppen aller Ebenen zählen).
3. **Mitglieder:** mindestens ein Materialchef (`ga-mw`) **oder** eine OK-Leitung (`ga-dc`).

## Wer darf was


| Rolle                                                        | Einrichten | Freigeben | Vor der Freigabe                            |
| ------------------------------------------------------------ | ---------- | --------- | ------------------------------------------- |
| MW, OK-Leitung                                               | ja         | ja        | Dashboard, Stammdaten, Ressorts, Mitglieder |
| Co-MW                                                        | ja         | nein      | wie MW, ohne Freigabe                       |
| Bereichsleitung, Logistik, Kommunikation, Sponsoring, Helfer | nein       | nein      | kein Zugang zu Grossanlass-Funktionen       |


Administratoren, die das Department verwalten dürfen, können ebenfalls einrichten und freigeben. Quelle im Code: `GrossanlassSetupService` und `GrossanlassAccessRoles`.

## Serverseitige Sperre

Bis zur Freigabe antworten alle Grossanlass-Endpunkte mit **HTTP 403** und `code: grossanlass_setup_pending`. Ausgenommen sind für MW, Co-MW und OK-Leitung nur die Einrichtung (`/grossanlass/setup`, Stammdaten, Ressorts und deren Mitglieder). Die Navigation blendet zusätzlich aus, die Sperre gilt aber unabhängig davon im Backend. Die Freigabe (`POST /grossanlass/setup/release`) ist nur für MW und OK-Leitung möglich und liefert bei fehlenden Pflichtdaten **HTTP 422** mit den offenen Punkten je Bereich; ein zweiter Aufruf ändert nichts. Die Einladung der Gast-Departments verlangt die freigegebene Einrichtung.

## Einführungs-Tour

Beim ersten Öffnen eines nicht freigegebenen Grossanlasses startet für MW, Co-MW und OK-Leitung einmal die Tour «Grossanlass einrichten». Sie hebt die echten Elemente hervor: «Grossanlass verwalten», Stammdaten mit GA-Typ, Ressorts, Benutzer und die Freigabe. Der Tour-Fortschritt gehört dem Benutzer und ist vom Freigabestatus getrennt. Sie lässt sich jederzeit über Hilfe → Touren oder den Knopf im Dashboard neu starten.

## Weiterführend

Testablauf mit Demo-Konten: [Testumgebung](https://docs.ematchef.ch/de/entwicklung/testumgebung). Szenario `grossanlass-setup`: [Demo-Seed](./demo-seed.md).
