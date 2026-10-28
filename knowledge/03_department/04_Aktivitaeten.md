# 04 Aktivitäten

Aktivitäten (Anlass, Lager, Ausleihe) mit Materialpipeline im normalen Department. Gilt, wie es ist; der Vergleich mit dem Grossanlass entfällt (Entscheid PO, 2026-10-27, siehe [README](./README.md)).

## Zielbild

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Das Department bleibt, wie es ist. Aktivitäten werden **nicht** mit dem Grossanlass verglichen und nicht an dessen Neuerungen angeglichen.
- `ENTSCHIEDEN` (frühere Festlegung, `docs/activities/newUI/ADR-workflow-layers.md`) Der Stepper entspricht dem Aktivitäts-Status; das Material läuft unabhängig davon (`quantity_*`).

## Fachlicher Ablauf

1. **Anlegen:** Eine Aktivität wird im Entwurf (`draft`) angelegt. Typen: `activity` (normal), `external` (Ausleihe an Externe), `camp`, `event`.
2. **Einreichen:** Der Ersteller (bzw. Gruppenleiter, `dc`, `mw`) reicht ein (`submitted`).
3. **Bestätigen:** `mw`, `dc`, Gruppenleiter oder Admin im Scope bestätigen (`approved`) oder weisen zurück.
4. **Packen:** Die Packliste mit Kisten und Scan wird bearbeitet (`packing`), danach `packed`.
5. **Anlass:** Bei `activity` und `external` (Quick) direkt `at_event`; bei `camp` und `event` (Logistics) zuerst `transport_out`.
6. **Rückgabe:** `at_event` → (bei Logistics `transport_back`) → `returned`.
7. **Einlagern:** Der `mw` lagert zurück ins Regal (`storing`), danach `completed`. Storno ist in den meisten Zuständen möglich (`cancelled`).

## Fachliche Regeln

- `IMPLEMENTIERT` Übergänge und Rechte stehen in `Activity::STATUS_TRANSITIONS` und `TRANSITION_PERMISSIONS`: Einreichen Ersteller, Gruppenleiter, `dc`, `mw`; Bestätigen `mw`, `dc`, Gruppenleiter, Admin; Packen, Gepackt, Einlagern `mw` und Admin; Am Anlass und Rückgabe `mw`, Ersteller, Gruppenmitglied.
- `IMPLEMENTIERT` Das Material hat eine eigene Pipeline je Menge: bestellt → gepackt → Transport → am Anlass → retour → eingelagert (`docs/activities/material-pipeline.md`).
- `IMPLEMENTIERT` Packen mit Kisten, Kistenprüfung, Scan, «nass/trocknen» (`ActivityWetDryingService`), Mängelmeldungen mit Fotos, Überschussmeldungen und Nachschubwünsche.
- `IMPLEMENTIERT` J+S-Leihmaterial nur für `camp` und `event`: digitales Bestellformular mit Dotationsregeln, Check in der Packliste, Mail an den Coach (`docs/activities/js-material/README.md`, `ActivityJsOrderController`, `JsOrderCoachMailService`).
- `IMPLEMENTIERT` Departments können zu einer Aktivität eingeladen werden (Einladung annehmen oder ablehnen, Gruppe wählen).

## Ist

- `IMPLEMENTIERT` Backend: `ActivityController` (Anlegen, Ändern, Status, Positionen, Einladungen, Meldungen an den `mw`), `ActivityWorkflowController` (Packpositionen, Mängel, Überschuss, Retourpositionen), `ActivityPackSessionController`, `ActivityPackContainerController`, `ActivityTransportTourController`, `ActivityVehicleController`, `ActivityReplenishmentWishController`, `ActivityJsOrderController`; Dienste `PackPipelineService`, `ActivityItemPipelineStatusService`.
- `IMPLEMENTIERT` Frontend: `ActivitiesView.vue`, `ActivityPackJourneyView.vue` (Material-Journey mit Stepper, Checkliste und Scan).
- `IMPLEMENTIERT` Statusmeldungen im Postfach des Departments ([nachrichtenzentrale.md](../../docs/nachrichtenzentrale.md)).

## Tests

Nicht in diesem Durchgang ausgeführt. Die Abnahmeliste der Journey steht in `docs/activities/journey-pack-workflow-abnahme.md`.

## Offen

- `UNKLAR` Ablauf der J+S-Bestellung Schritt für Schritt, wie er heute im Code ist, und was der J+S-Coach genau sieht und bekommt (aus [02](./02_Mitglieder-und-Rollen.md)); Ergänzung des PO erwünscht.
