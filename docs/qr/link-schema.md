# QR-Linkschema (`qr.ematchef.ch`)

Adresse und Auflösung der gedruckten QR-Codes. Gilt für Etiketten, PDF, Display-QR und Scanner.

**Stand:** Dezember 2026 · **Status:** Umgesetzt. Entscheide, Code-Format und Lebenszyklus stehen in [knowledge/02_core/02](../../knowledge/02_core/02_Public-Codes-und-QR.md).

Verwandt: [Öffentliche QR-Seiten](./qr-public-pages.md) · [Lager-QR](./storage-location-qr.md) · [Scan- & URL-History](./scan-and-url-history.md) · [Drucken](../../knowledge/02_core/14_Drucken.md) · Lager-Geräte: [../devices/README.md](../devices/README.md)

---

## Adresse

```text
https://qr.ematchef.ch/{CODE}
```

Eine Form für alle Typen. `{CODE}` hat 18 Zeichen inklusive Prüfzeichen; auf dem Etikett steht er als `XXXXXXXXX-XXXXXXXXX`. Der Typ steht nicht in der Adresse, sondern nur in der Tabelle `public_code`.

Basis-URL: Backend `APP_PUBLIC_QR_URL` (`PublicCodeService::buildQrUrl`), Frontend `VITE_QR_PUBLIC_HOST` (`utils/publicQrUrl.ts`).

Die früheren Pfade (`/i/m/…/b/…`, `/i/a/…`, `/i/w/…`, `/i/ga/…`, `/i/l/…` usw.) gibt es nicht mehr.

## Regeln

| Regel | Bedeutung |
|--------|-----------|
| **Immer `public_code`** | Keine internen IDs in QR-Adressen. |
| **Material über die Charge** | Das Etikett trägt den Code der Charge (`batch`). Jede Charge hat ihren eigenen Code, bei serialisiertem Material jede Seriennummer. |
| **Öffentlich nur das Nötige** | Ohne Zugriff aufs Department erscheinen Kurzinfos und Kontakt. |
| **Lager, GA-Pack** | Ohne Anmeldung nur «bitte anmelden», keine Angaben zum Objekt. |

## Auflösung

`GET /api/qr/{code}` (`QrResolveController`) löst alle Typen auf. Im Frontend zeigt `/:code` (`QrResolveView.vue`) je nach Typ und Zugriff die öffentliche Seite oder öffnet das Objekt in der App. Scanner in der App nutzen dieselbe Auflösung (`composables/qrScanTarget.ts`).

Typen und ihre externe und interne Ansicht: [Tabelle in knowledge/02_core/02](../../knowledge/02_core/02_Public-Codes-und-QR.md#code-typen-und-urls).

## Druckkorb

`PrintTaskController` nimmt nur erlaubte `entity_type` und eine `public_url` der Form `{QR-Host}/{CODE}` mit gültigem Prüfzeichen an.
