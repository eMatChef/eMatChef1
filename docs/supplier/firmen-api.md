# Firmen-API

> `IMPLEMENTIERT` (#433). Für Reparaturfirmen mit eigenem Tool: Aufträge abholen, Status und Beträge zurückmelden, Vorlagen und
> Preise pflegen. Konzept: [reparaturen-firmen.md](./reparaturen-firmen.md), 4.6. Es gelten dieselben Regeln und Daten wie im Firmenportal.

## Zugang

- Schlüssel erstellen: Firmenportal → «Profil & Kontakt» → «Firmen-API» (nur Firmen-Admin, Firma mit Reparaturangebot). Der
  Schlüssel erscheint einmal; gespeichert wird nur sein Hash. Widerrufen wirkt sofort.
- Jede Abfrage trägt den Schlüssel in der Kopfzeile `X-Api-Key`. Er gilt nur für die eigene Firma und nur, solange sie aktiv ist.
- Änderungen über die API stehen im Verlauf des Vereins unter der Person, die den Schlüssel erstellt hat. Wird ihr Konto
  gelöscht, verfällt der Schlüssel.
- Basis: `https://<api-host>/api/public/company/v1`, JSON, höchstens 120 Abfragen pro Minute und IP-Adresse.

```bash
curl -H "X-Api-Key: sak_…" https://<api-host>/api/public/company/v1/repair-orders
```

## Endpunkte

| Methode und Pfad | Zweck | Body |
|---|---|---|
| `GET /repair-orders` | Alle erteilten Aufträge, zuletzt geänderte zuerst | |
| `GET /repair-orders/{id}` | Ein Auftrag mit Tickets | |
| `PATCH /repair-orders/{id}` | Beträge melden | `estimated_total`, `final_amount` |
| `POST /repair-orders/{id}/transition` | Status melden | `status`: `received`, `in_progress`, `shipped`; bei `shipped` auch `final_amount` |
| `POST /repair-orders/{id}/invoice` | Rechnung hochladen | multipart, Feld `invoice` (PDF) |
| `GET /tickets?status=` | Zugewiesene Tickets, auch ohne Auftrag | |
| `GET /tickets/{id}` | Ticket mit Zeltblatt (`repair_checklist`) | |
| `PATCH /tickets/{id}` | Beträge und Bemerkung | `estimated_cost`, `actual_cost`, `resolution_notes` |
| `POST /tickets/{id}/transition` | Ticket-Status | `status`, bei `completed` auch `actual_cost`, `resolution_action` (`repaired`, `writeoff`), `resolution_notes` |
| `GET /repair-templates` | Vorlagen der Firma mit Listenpreisen | |
| `POST /repair-templates` | Eigene Vorlage anlegen | `name`, `manufacturer`, `structure_json`, `diagram_json` |
| `PATCH /repair-templates/{template_key}` | Preise und Vorlage ändern | `prices_json`, `services_json`, `flat_rate_chf`, `is_active`; bei eigenen Vorlagen auch die Felder von `POST` |

`allowed_transitions` in jedem Auftrag und Ticket nennt die nächsten erlaubten Status.

## Ablauf eines Auftrags

1. `GET /repair-orders` regelmässig abfragen; neue Aufträge haben `status = submitted`.
2. Eingang melden (`received`), Arbeit beginnen (`in_progress`).
3. Schätzung melden (`estimated_total`). Liegt sie über `cost_cap`, wechselt der Auftrag auf `quote_needed` und wartet auf die
   Freigabe des Vereins; danach ist er wieder `in_progress`.
4. Jedes Ticket abschliessen (`completed` mit `actual_cost`).
5. Auftrag versenden (`shipped` mit `final_amount`), Rechnung hochladen.

## Beispiele

```json
PATCH /repair-templates/gruppenzelt_8p
{
  "flat_rate_chf": "120.00",
  "prices_json": { "aussenzelt_riss": { "unit_price_chf": "18.00", "is_active": true } },
  "services_json": { "services": [
    { "key": "waschen", "label": "Waschen", "type": "cleaning", "unit_price_chf": "60.00", "is_active": true }
  ] }
}
```

`prices_json` und `services_json` ersetzen den bisherigen Inhalt vollständig.

## Fehler

Antwort `{"error": "…"}` mit `400` (ungültige Daten), `401` (Schlüssel fehlt, ist falsch oder widerrufen, Firma nicht aktiv),
`403` (Struktur einer Plattform-Vorlage), `404` (nicht gefunden oder andere Firma), `422` (Schritt jetzt nicht erlaubt),
`429` (zu viele Abfragen, siehe `Retry-After`).

## Noch nicht enthalten

`GEPLANT`: Fotos über die API laden oder hochladen (die Foto-Adressen verlangen eine Anmeldung im Portal), Benachrichtigung bei
neuen Aufträgen (Webhook), Kopieren von Plattform-Vorlagen.
