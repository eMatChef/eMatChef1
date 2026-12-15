# Grossanlass: Materialverfügbarkeit

Wie eMatChef Material im Grossanlass verbindlich reserviert und ausgibt: Überbuchungsschutz, physische Verfügbarkeit und Fehlerantwort 409.

Im Grossanlass wird Material einer **Charge** (Bestand mit Herkunft) zugewiesen. Ein **Einsatz** reserviert eine Menge der Charge für ein Bauprojekt und einen Zeitraum. Der Server stellt sicher, dass eine Charge nie überbucht und nie mehr ausgegeben wird, als tatsächlich da ist.

::: danger TESTUMGEBUNG
Die Beispiele gelten für Development und Staging mit Testdaten. Keine echten Personen- oder Vereinsdaten verwenden.
:::

## Reservieren

- Ein Einsatz mit Status **geplant**, **zur Freigabe** oder **ausgegeben** belegt seine Menge im Zeitraum. **Zur Freigabe** blockiert die Menge bereits; **zurückgenommene** Einsätze geben sie frei.
- Geprüft wird die höchste gleichzeitige Menge, auch bei drei oder mehr parallelen Einsätzen. Aufeinanderfolgende Zeiträume (Ende = Beginn) überschneiden sich nicht.
- Obergrenze ist die Menge der Charge. Einzelstücke (Menge 1) und Fahrzeuge lassen sich nie gleichzeitig mehrfach vergeben.
- Die Prüfung gilt beim Anlegen, Ändern (Charge, Menge, Zeitraum, Status), Freigeben und beim Verringern der Chargenmenge. Das Client-Feld `has_conflict` hat keinen Einfluss mehr.

## Ausgeben

- Ausgegeben wird höchstens die **physisch vorhandene** Menge. Eigenbestand gilt als vorhanden, alles andere erst nach dem Wareneingang.
- Bereits ausgegebene Mengen derselben Charge werden einmal abgezogen. Die Regel gilt auch, wenn ein Pack per QR-Scan als unterwegs gebucht wird.

## Antwort bei Konflikt

Bei einem Konflikt antwortet die API mit **HTTP 409** und speichert nichts:

```json
{
  "error": "Festbank: im gewählten Zeitraum nicht genug Menge — Bestand 10, mit dieser Buchung 12 gleichzeitig benötigt.",
  "code": "availability_conflict",
  "conflict": {
    "kind": "overbooked",
    "commitment_id": "…",
    "capacity": 10,
    "requested": 4,
    "peak": 12,
    "einsatz_ids": ["…", "…"]
  }
}
```

`conflict.kind`: `overbooked` (Menge), `unique_overlap` (Einzelstück/Fahrzeug), `not_on_hand` (Ausgabe über die vorhandene Menge, mit `on_hand` und `already_issued`), `below_booked` (Chargenmenge unter bestehenden Reservierungen).

In der App erscheint der Text aus `error` als Meldung (Buchen, Verschieben, Ausgeben, Pack-Scan). Auch eine Bestellung, die die Chargenmenge unter bestehende Reservierungen senken würde, wird so abgelehnt.

## Gast-Material

Ein Gast-Department gibt Material für einen Grossanlass frei, mit Menge und Zeitfenster.

- Zugesagt wird höchstens die **freie** Menge im Zeitfenster: Bestand abzüglich eigener Aktivitäten und angenommener Zusagen für andere Grossanlässe. Offene Angebote zählen mit, damit dasselbe Material nicht doppelt angeboten wird.
- Erst die **Annahme** durch den Grossanlass blockiert die Menge im Gast-Department (Aktivitäten und Verfügbarkeitsanzeige sehen sie als reserviert). Die Annahme prüft den Bestand erneut.
- Das Gast-Department kann seine eigene Freigabe ändern (nach der Annahme nur die Menge) oder zurückziehen. Zurückziehen ist nach der Annahme nur möglich, solange der Grossanlass die Charge nicht verwendet hat; sonst wird die Rückgabe dort gebucht und gibt die Menge wieder frei.
- Im Grossanlass bleibt die Charge als Leihe mit Eigentümer (Gast-Department) und Rückgabepflicht erkennbar. Der Grossanlass kann ihre Menge nicht über die Freigabe erhöhen.
- Fehlt der Bestand, antwortet die API mit HTTP 409 und `conflict.kind` = `guest_stock` (`available`, `requested`) bzw. `in_use`.

## Noch nicht umgesetzt

- Gleichzeitige Schreibvorgänge zwischen einer neuen Aktivität im Gast-Department und der Annahme einer Zusage sind nicht gegeneinander gesperrt (die Gast-Freigaben untereinander schon).
- Teilweise Rückgabe: ein zurückgenommener Einsatz gibt immer die ganze Menge frei.

## Weiterführend

Technische Details stehen in der Entwicklerdokumentation des Hauptrepositorys (`docs/grossanlass/materialfluss.md`). Demo-Daten: [Demo-Seed](./demo-seed.md).
