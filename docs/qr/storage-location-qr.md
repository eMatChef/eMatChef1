# Lager-QR (Standort, Regal, Fach)

QR-Etiketten für Lagerstandorte, Regale und Fächer. Die Adresse ist wie bei allen Codes `https://qr.ematchef.ch/{CODE}`; ohne Anmeldung erscheint nur «bitte anmelden», Angaben sehen nur Berechtigte des Departments.

**Stand:** Dezember 2026 · **Status:** Umgesetzt (Schema, Druckkorb, Settings-Druck); Packflow/Inventur/Suche separat

Verwandt: [link-schema.md](./link-schema.md) · [qr-public-pages.md](./qr-public-pages.md) · [scan-and-url-history.md](./scan-and-url-history.md)

---

## Scope

| In Scope | Out of Scope (eigene Specs) |
|----------|----------------------------|
| URL-Schema + `public_code` (`is_public = false`) | Pack-Journey: Regal-Scan → Filter |
| Druckkorb + Aufgaben-Druck (Sammel / einzeln) | Inventur-Modus |
| Settings: Druck bei Anlage + Bulk-Aktionen | Globale Suche per Regal-Scan |
| Interne Lookup-API + `scanParser` | `devices.ematchef.ch`-UI |

---

## Grundprinzipien

| Regel | Bedeutung |
|-------|-----------|
| **Basis-URL: `qr.ematchef.ch`** | Wie alle Codes; Angaben erst nach Anmeldung mit Zugriff aufs Department |
| **`public_code` in Tabelle `public_code`** | Wie Material/Aktivität |
| **`is_public = false`** | Keine öffentlichen Angaben auf `qr.` |
| **Code bleibt bei Umbenennung** | Etikett am Regal bleibt gültig; nur `label` im Druckjob neu |
| **Code wird bei Löschung revoked** | `is_active = false`, `revoked_at` |

---

## Code-Typen

| `entity_type` in `public_code` | Entity |
|---|---|
| `storage_address` | `Address` (type `storage`) |
| `storage_rack` | `StorageRack` |
| `storage_slot` | `StorageSlot` |

Der Typ steht nur in der Tabelle, nicht in der Adresse.

### Etikett-Text (`label` im Druckkorb)

| Typ | Beispiel |
|-----|----------|
| Standort | `Magazin Pfadihaus` |
| Regal | `Magazin · Regal B3` |
| Fach | `Magazin · B3 · Fach A` |

---

## API

### Code sicherstellen

```text
POST /api/storage-qr/addresses/{id}/ensure
POST /api/storage-qr/racks/{id}/ensure
POST /api/storage-qr/slots/{id}/ensure
```

Antwort: `{ public_code, public_url, label, entity_type, entity_id }`

### Druckkorb befüllen

```text
POST /api/storage-qr/queue-print
```

Body:

```json
{
  "department_id": "…",
  "scope": "all | address | rack | slot",
  "address_id": "…",
  "rack_id": "…",
  "slot_id": "…"
}
```

| `scope` | Druckjobs für |
|---------|---------------|
| `all` | alle Standorte + Regale + Fächer |
| `address` | Standort + Regale/Fächer darunter |
| `rack` | Regal + alle Fächer |
| `slot` | ein Fach |

Deduplizierung: pending-Einträge pro `(entity_type, entity_id)` werden übersprungen.

### PDF pro Standort (mit Auswahl)

```text
POST /api/storage-qr/pdf
```

Body:

```json
{
  "department_id": "…",
  "address_id": "…",
  "selections": [
    { "entity_type": "storage_address", "entity_id": "…" },
    { "entity_type": "storage_rack", "entity_id": "…" },
    { "entity_type": "storage_slot", "entity_id": "…" }
  ]
}
```

Antwort: `application/pdf` — A4-Raster 3×4 (12 Etiketten/Seite), gleiche Engine wie Material-QR-PDF.

UI: **Settings → Regale & Fächer** → Standort → Icon «PDF mit Auswahl…» → Baum mit Checkboxen.

Gleicher Dialog unter **Aufgaben → Drucken** → «PDF: Lager-QR…» (dort mit Standort-Dropdown).

---

Auflösung nach dem Scan: `GET /api/qr/{code}` wie bei allen Codes, siehe [link-schema.md](./link-schema.md).

---

## Druckkorb (`PrintTaskItem`)

`entity_type`: `storage_address`, `storage_rack`, `storage_slot`. `public_url` ist `{QR-Host}/{CODE}`.

---

## UI (Settings → Regale & Fächer)

| Aktion | Ort |
|--------|-----|
| **Alle QR drucken** | Seiten-Header |
| **Standort-QR** | Location-Header |
| **Regal + Fächer** | Regal-Aktionen |
| **Einzelnes Fach** | Fach-Zeile |
| **Beim Anlegen in Druckkorb** | Checkbox (Default an) |

Nach Umbenennung: manuell erneut drucken (gleicher Code, neues Label).

---

## Scannen

`scanParser.ts` erkennt den Code, `qrScanTarget.ts` löst ihn auf und liefert Typ und Objekt.

---

## Implementierungsphasen

| Phase | Deliverable | Status |
|-------|-------------|--------|
| **LQ1** | `PublicCodeService`, ensure-Endpoints, URL-Builder | ✓ |
| **LQ2** | `PrintTaskController`, `TasksPrintView`, i18n | ✓ |
| **LQ3** | StorageSettings: Bulk-Druck + Checkbox bei Anlage | ✓ |
| **LQ4** | Onboarding-Wizard Auto-Druckjob | offen |
| **LQ5** | Auflösung + Parser (ohne Pack-UI) | ✓ |
| **LQ6** | PDF-Export «Lager-Etiketten» pro Standort mit Auswahl | ✓ |

---

## Code-Referenz

| Bereich | Datei |
|---------|--------|
| Service | `backend/src/Service/Storage/StorageQrService.php` |
| Controller | `backend/src/Controller/StorageQrController.php` |
| URL-Builder | `PublicCodeService.php` (`buildQrUrl`) |
| Druck-Validierung | `PrintTaskController.php` |
| Frontend API | `frontend/src/api/storageQr.ts` |
| URL-Hilfen | `frontend/src/utils/publicQrUrl.ts` |
| Parser | `frontend/src/utils/scanParser.ts` |
| Settings-UI | `StorageSettingsView.vue` |
