# eMatChef Druckprogramm

Kleines Node-Programm für einen PC im Netzwerk. Nach der Kopplung mit einem Department:

1. meldet freigegebene Windows- oder Linux-Drucker dem Server,
2. holt PDF-Aufträge per HTTPS ab,
3. druckt ohne Browser-Dialog über den Treiber des Herstellers (Brother QL, TSC, A4).

## Voraussetzungen

- Node.js 20 oder neuer
- Drucker im Betriebssystem eingerichtet (Treiber des Herstellers)
- Ausgehende HTTPS-Verbindung zu eMatChef (kein Port-Forwarding nötig)

## Einrichtung

```bash
cd print-agent
npm ci
npm run build
```

Konfiguration liegt in `~/.config/ematchef-print-agent/config.json` (wird bei der ersten Kopplung angelegt).

## Start

```bash
EMATCHEF_API_BASE=https://app.ematchef.test npm start
```

Beim ersten Start: QR-Code, Link und Kurzcode erscheinen in der Konsole. QR-Code scannen oder Link öffnen, Kurzcode vergleichen und als Materialwart oder Departmentchef freigeben.

Drucker zuordnen: in der Konfiguration `printers` mit `preset_id` (das Programm zeigt beim Start alle an, solange keiner zugeordnet ist) und `os_printer_name` (exakter Name in Windows «Geräte und Drucker» oder `lpstat -p` unter Linux). Danach neu starten.

```json
"printers": [{ "preset_id": "ppr…", "os_printer_name": "Brother QL-720NW" }]
```

Fehlgeschlagene Aufträge stehen in eMatChef unter **Druckeinstellungen → Druckprogramm**. Dort wird ein Druck-PC auch entkoppelt.

## Umgebungsvariablen

| Variable | Bedeutung |
| --- | --- |
| `EMATCHEF_API_BASE` | Basis-URL der API, z. B. `https://app.ematchef.test` |
| `EMATCHEF_POLL_MS` | Abstand zwischen Job-Abfragen (Standard 3000) |
