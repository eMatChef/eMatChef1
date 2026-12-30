# Öffentliche QR-Seiten (`qr.ematchef.ch`)

Was Besucher und Scanner **ohne App** sehen, wenn sie einen QR von `qr.ematchef.ch` öffnen. Alles auf dieser Subdomain ist **bewusst öffentlich** — schmal, ohne interne Bestände oder Workflows.

**Stand:** Dezember 2026 · **Status:** Umgesetzt (Material, Aktivität, Werkstatt); Display auf `display.`

Alle QR-Codes haben dieselbe Adresse: `https://qr.ematchef.ch/{CODE}`. Welche Seite erscheint, entscheidet die Auflösung des Codes, siehe [link-schema.md](./link-schema.md).

**Verwandt:** [link-schema.md](./link-schema.md) · [storage-location-qr.md](./storage-location-qr.md) · [scan-and-url-history.md](./scan-and-url-history.md) · Lager/Scanner: [../devices/README.md](../devices/README.md)

---

## Rolle von `qr.ematchef.ch`

| Ja (auf `qr.`) | Nein (auf `qr.`) |
|----------------|------------------|
| Material + Charge/Serie, Kontakt | Packliste, Mengen, Lagerplätze |
| Aktivität (Anlass kurz), Kontakt | Status-Workflow, Packen |
| Werkstatt-Ticket (kurz), Kontakt | Ticket bearbeiten, Kosten |
| Abteilungs-Kontakt (Formular/E-Mail) | Login-Pflicht-Inhalte |

**Eingeloggt** darf dieselbe URL optional Links zeigen („In App öffnen“, „Lager“) — der **Seiteninhalt** bleibt öffentlich schlank.

Interne Bearbeitung: `app.ematchef.ch`, Lager-Scan: `devices.ematchef.ch`.

---

## 1. Material + Charge

Das Etikett trägt den Code der **Charge**. Ein eigenes Etikett für Material ohne Charge gibt es nicht.

### Öffentliche Anzeige (Ziel)

Nur das Nötige für Finder und Neugierige:

| Anzeigen | Nicht anzeigen |
|----------|----------------|
| Materialname (ggf. Hersteller/Modell, wenn öffentlich ok) | Bestand, verfügbare Menge |
| Kurzhinweis Charge: Einkaufsdatum, Seriennummer, Label der Charge | Einkaufspreis, interne Notizen |
| Abteilungsname | Packliste, Lagerort, Gestell/Fach |
| Kontakt: Formular und/oder E-Mail (laut Abteilungs-Einstellung) | Benutzerliste, Historie |
| Optional: kurzer Hinweistext der Abteilung (`contact_note`) | Workshop, Aktivitäten |

### Technik (Ist)

- Route: `/:code` (`QrResolveView.vue`), zeigt `PublicMaterialView.vue` mit der aufgelösten Antwort
- API: `GET /api/qr/{code}` (`QrResolveController`)
- Sichtbarkeit: `public_ui` aus Department-Settings (`show_contact_form`, `show_contact_email`, …)

---

## 2. Aktivität

Code der Aktivität (`entity_type = activity`), Ansicht `PublicActivityView.vue`.

Verwendung: QR auf der Etikette und auf dem **Abteilungs-Display** (`app.…/display/{publicId}`), nicht auf jedem Material-Stück.

### Öffentliche Anzeige (Ziel)

| Anzeigen | Nicht anzeigen |
|----------|----------------|
| Name des Anlasses (z. B. «Sommerlager 2026») | Packliste, Materialpositionen |
| Zeitraum (von–bis), optional Typ (Camp/Event) | Rollen, interne Kommentare |
| Abteilungsname | Status-Übergänge (packing, …) |
| Kontakt Abteilung (wie bei Material) | Kosten, Partner-Details |

### Intern (nach Scan mit App / Link von Seite)

- `app.ematchef.ch/{departmentId}/dep/activities/{activityId}`
- Lager: `devices.ematchef.ch/{departmentId}/dep/pack/{activityId}` (Packen)

Öffentliche Seite verlinkt nur, führt Packen **nicht** auf `qr.` aus.

---

## 3. Werkstatt / Reparatur

Code des Werkstatt-Tickets (`entity_type = workshop`), Ansicht `PublicWorkshopView.vue`.

Verwendung: Etikette, Eintrag auf Abteilungs-Display.

### Öffentliche Anzeige (Ziel)

| Anzeigen | Nicht anzeigen |
|----------|----------------|
| Kurz: «Reparatur / Werkstatt» + Materialbezug (Name des Artikels) | Ticket-Historie, Kosten |
| Status grob (z. B. «offen» / «in Bearbeitung») — optional, ohne Details | Zuständiger Benutzer intern |
| Abteilungsname + Kontakt | Interne Notizen |

Für Finder selten relevant; Hauptzweck: QR auf Listen/Display, den MW mit dem Handy **kurz** identifiziert, ohne sensible Daten zu leaken.

### Intern

- `app.ematchef.ch/{departmentId}/dep/workshop` — Ticket aus Code auflösen und fokussieren

---

## 4. Abteilungs-Display (nicht auf `qr.`)

Der **Infoscreen** läuft auf `display.ematchef.ch` (zentral für Departments und Grossanlässe, siehe [infoscreen.md](../devices/infoscreen.md)), **ohne** App-Login am Gerät (QR-Kopplung oder 8-stelliger Zugangscode + Cookie). Die Adresse `app.…/display/{publicId}` funktioniert weiterhin:

```text
https://app.ematchef.ch/display/{publicId}
```

Screens verwalten MW/DC unter **Konfiguration → Infoscreens** (nach Join-Code).

**Zweck:** Am Lager/Büro ein Tablet/Monitor zeigt anstehende Anlässe, Werkstatt, Hinweise — jeweils mit **QR**, die auf `qr.ematchef.ch` zeigen.

| Auf dem Display | QR-Ziel |
|-----------------|---------|
| Anlass «Sommerlager» | `qr…/{CODE}` der Aktivität |
| Reparatur «Zelt 6P» | `qr…/{CODE}` des Tickets |
| (optional) Material-Hinweis | `qr…/{CODE}` der Charge |

Nutzer scannt mit privatem Handy → **öffentliche** Kurzseite. MW mit App kann zusätzlich in `app.` wechseln.

**Umsetzung:** Route und View unter `app.` — **nicht** unter `qr.ematchef.ch`.

---

## Kontakt & Datenschutz

Öffentliche Kontaktdaten kommen aus Abteilungs-Einstellungen (`PublicCodeService::resolvePublicSettings`):

- Kontaktformular ein/aus
- E-Mail anzeigen / nur Formular
- Hinweistext (`contact_note`)
- «Gefunden»-Meldung → Posteingang (`PublicFoundItemContactService`)

Öffentliche Seiten dürfen **keine** personenbezogenen internen Daten (Mitgliederlisten, vollständige Adressen) zeigen, die nicht explizit für Public freigegeben sind.

---

## Unterschied: Scan mit Handy vs. Pistole

| Quelle | Typisches Ziel | Ergebnis |
|--------|----------------|----------|
| Handy-Kamera | URL in Browser | Öffentliche Seite auf `qr.` |
| Pistole/TC70 auf `devices.` | URL in Scan-Input | **Kein** Tab-Wechsel zu `qr.` — Auflösung im Lager-UI (Packen, …) |
| Handy + angemeldet mit Zugriff aufs Department | `QrResolveView` | öffnet Material, Aktivität oder Ticket direkt |

---

## Druckkorb & PDF

Workflow heute: `PrintTaskItem` + `TasksPrintView` — Einträge mit `public_url` und `public_code`.

`public_url` ist für alle Typen `{QR-Host}/{CODE}`; `PrintTaskController` prüft Typ, Form und Prüfzeichen. Druck und Drucker: [knowledge/02_core/14](../../knowledge/02_core/14_Drucken.md).

---

## Siehe auch

- [link-schema.md](./link-schema.md) — Adresse, Code-Typen und Auflösung
- [../devices/README.md](../devices/README.md) — Zebra TC70, Datalogic, `devices.ematchef.ch`
- `deploy/CROSS-SUBDOMAIN-LOGIN.md` — Cookies über `*.ematchef.ch`
- `docs/wiederverwendbare-komponenten.md` — `PublicQrTag`, UI-Bausteine
