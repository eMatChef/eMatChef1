# 12 Geräte und Scannen

Lager-Geräte (`devices.ematchef.ch`), Infoscreens und das gemeinsame Scanner-Modul der App. Stand Code 2026-12-18. Fachdetails und Gerätewahl: `docs/devices/README.md`; Komponenten: `docs/wiederverwendbare-komponenten.md`. QR-Codes selbst: [02](./02_Public-Codes-und-QR.md); Infoscreen-Engine: [05](./05_Infoscreen-Engine.md).

## Verantwortung und Grenzen

- `IMPLEMENTIERT` Das Scanner-Modul erkennt, **was** ein Scan ist (QR, Material-Code, mehrdeutig, Freitext). **Was ein Scan bewirkt**, entscheidet der jeweilige Bildschirm über einen eigenen Handler. Kein Bildschirm baut die Auflösung selbst nach.
- `IMPLEMENTIERT` Lager-Geräte nutzen die normale Benutzersitzung der App. Eine eigene Geräte-Anmeldung gibt es nicht; Infoscreens haben ein eigenes Gerätemodell mit Kopplung ([01/07](../01_architecture/07_Sicherheit-und-Berechtigungen.md#öffentliche-und-geräteseitige-flächen)).

## Scanner-Modul (PR #479, #480)

| Baustein | Pfad | Zweck |
| --- | --- | --- |
| Kamera-Knopf | `frontend/src/components/common/scan/ScanButton.vue` | Knopf plus Dialog mit `BarcodeScannerPanel`; meldet nur `detected(text)` |
| Kamera | `components/common/BarcodeScannerPanel.vue`, `utils/cameraAccess.ts` | Webcam/Handykamera, Kamerarechte |
| Auflösung | `composables/scan/useScanResolve.ts` (`resolveScanInput(raw, departmentId)`) | `scanParser` → QR über `GET /api/qr/{code}` (`QrResolveController`, via `composables/qrScanTarget.ts`) → sonst Material-Code über `lookupMaterialByScanCode` (409 = mehrere Chargen: gleicher Artikel → Artikel, sonst mehrdeutig) → sonst Freitext. Ohne Router und Toast |
| Hand-Scanner | `composables/scan/useScanKeyTiming.ts` | erkennt HID-/Handheld-Scanner an der Tippgeschwindigkeit (Enter nach ≥ 6 Zeichen, Mittel < 35 ms) |
| Suchfelder | `SearchFieldInput` (Prop `scan`: `qr`/`1d`/`all`), `ESearchField`, `GlobalSearchInput` | binden `ScanButton` ein und melden Event `scan` `{ text, source }` |
| Wirkung Inventarübersicht | `composables/scan/useScanShowMaterial.ts`, `views/MaterialsView.vue` | Artikel/Charge, Aktivität, Reparatur öffnen; Regal/Fach filtert die Liste; sonst Hinweis «Kein Treffer» |
| Wirkung Header-Suche | `composables/scan/scanSuggestion.ts`, `components/layout/TopHeader.vue` | Treffer als erster Vorschlag, kein direkter Sprung |

- `IMPLEMENTIERT` `MaterialJourneyScanBar` nutzt `ScanButton`; Journey, GA-Materialseite und GA-Helfer scannen wie vorher.
- `GEPLANT` (Issue-Entwürfe `scanner/issues.md`, nicht bestätigt) Scan-Auflösung in allen übrigen Scan-Abläufen auf `useScanResolve` umstellen; restliche Kamera-Eigenbauten auf `ScanButton`; Scan-Zählung nach Quelle.

### Erweiterung

Neuer Bildschirm mit Scan: Suchfeld mit Prop `scan` oder `ScanButton` einbinden, Ergebnis mit `resolveScanInput` auflösen, die Wirkung als eigenen Handler nach dem Muster `useScanShowMaterial` schreiben.

## Lager-Geräte (`devices.ematchef.ch`)

- `IMPLEMENTIERT` Phasen D1–D3 und D5 (Desktop-Layout) laut `docs/devices/rollout-plan.md`: `frontend/src/views/devices/DevicesHomeView.vue`, `DevicesPackSessionView.vue`; Packen nur Richtung «Hin», Home-Scan nur Aktivitäts-QR und freie Etiketten.
- `IMPLEMENTIERT` (2026-12-29) Freies Etikett ([02](./02_Public-Codes-und-QR.md#codes-auf-vorrat)) auf der Startseite: Hat die entsperrte Person `material.manage`, öffnet sich der Material-Wizard auf dem Gerät, auch mit «Zu bestehendem Material hinzufügen» (`AssignLabelDialog.vue` zeigt den Dialog für neue Chargen dort selbst, weil es auf `devices.` keine Materialseiten gibt). Danach bleibt das Gerät beim Scannen. Ohne das Recht und während des Packens erscheint nur ein Hinweis, gebucht wird nichts.
- `IMPLEMENTIERT` Host-Weiche im Router: Route-Meta `devicesMode`, `devicesModeHostGuard` und Rollenprüfung `devicesWarehouseRoleOk` (`frontend/src/router/index.ts`, `utils/devicesHost.ts`); nur UX, das Backend autorisiert.
- `IMPLEMENTIERT` Packen: Präsenz und Live-Stand über `ActivityPackSessionController` (`/api/activities/{activityId}/pack-session/presence`), Ablauf in `docs/devices/pack-workflow.md`.
- `GEPLANT` (`docs/devices/`, nicht bestätigt) D4 Retour; Universal-Scan-Hub auf `devices.ematchef.ch/{dept}/`.
- `IMPLEMENTIERT` Geräte-Kopplung per QR oder Kontrollcode mit eigenem PIN pro Person und Gerät (`WarehouseDeviceService`, `WarehouseDevicePin`, Entscheide in `docs/devices/device-pairing-and-sessions.md` §10). Geräteliste mit eigenem PIN (alle Lagerrollen) sowie Koppeln per Scan oder Code, Entkoppeln und PIN-Reset (`mw`/`dc`) unter Einstellungen → Lager-Geräte.

## Infoscreens

- `IMPLEMENTIERT` Kopplung per QR auf `display.ematchef.ch`, eigenes Geräte-Cookie, Ratenbegrenzung: `Entity/DepartmentDisplayDevice.php`, `Controller/DisplayPairingController.php`, `PublicDisplay*Controller.php`, `Service/Display/DepartmentDisplaySessionService.php`. Engine und Layouts: [05](./05_Infoscreen-Engine.md); Gerätedoku `docs/devices/infoscreen.md`.

## Offen

- `UNKLAR` Ob Lager-Geräte für Leiter ohne Lagerrolle gesperrt bleiben oder eine eigene Geräte-Anmeldung bekommen (Konzept Geräte-Kopplung, nicht entschieden).
