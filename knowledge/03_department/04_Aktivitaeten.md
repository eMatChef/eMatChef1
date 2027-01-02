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
- `IMPLEMENTIERT` Beim Anlegen und Ändern einer Aktivität setzt die API nur «Entwurf» und «eingereicht» (gleiche Rechte wie beim Einreichen); alle anderen Übergänge laufen über `PATCH /api/activities/{id}/status`. Mögliche Übergänge liest nur, wer die Aktivität sehen darf.
- `IMPLEMENTIERT` Mängelmeldungen erledigen `mw` und `dc` des Gastgebers oder eines angenommenen Gast-Departments (`ActivityAccessService::canUserResolveActivityIssues`). Fahrzeuge stammen vom Gastgeber oder aus einem angenommenen Gast-Department, in dem der Benutzer Mitglied ist; nur dann ändert er auch ihre Stammdaten (`canUserUseVehicleInActivity`).
- `IMPLEMENTIERT` Die Stückliste einer Kombo lesen Mitglieder ihres Departments und wer sie in einer gemeinsamen Aktivität sieht; J+S-Material ist für alle lesbar. Test dieser Regeln: `ActivityAccessRulesIntegrationTest`.
- `IMPLEMENTIERT` Das Material hat eine eigene Pipeline je Menge: bestellt → gepackt → Transport → am Anlass → retour → eingelagert (`docs/activities/material-pipeline.md`).
- `IMPLEMENTIERT` Packen mit Kisten, Kistenprüfung, Scan, «nass/trocknen» (`ActivityWetDryingService`), Mängelmeldungen mit Fotos, Überschussmeldungen und Nachschubwünsche.
- `IMPLEMENTIERT` J+S-Leihmaterial nur für `camp` und `event`: digitales Bestellformular mit Dotationsregeln, Check in der Packliste, Mail an den Coach (`docs/activities/js-material/README.md`, `ActivityJsOrderController`, `JsOrderCoachMailService`).
- `IMPLEMENTIERT` Departments können zu einer Aktivität eingeladen werden (Einladung annehmen oder ablehnen, Gruppe wählen).

## Ist

- `IMPLEMENTIERT` Backend: `ActivityController` (Anlegen, Ändern, Status, Positionen, Einladungen, Meldungen an den `mw`), `ActivityWorkflowController` (Packpositionen, Mängel, Überschuss, Retourpositionen), `ActivityPackSessionController`, `ActivityPackContainerController`, `ActivityTransportTourController`, `ActivityVehicleController`, `ActivityReplenishmentWishController`, `ActivityJsOrderController`; Dienste `PackPipelineService`, `ActivityItemPipelineStatusService`.
- `IMPLEMENTIERT` Frontend: `ActivitiesView.vue`, `ActivityPackJourneyView.vue` (Material-Journey mit Stepper, Checkliste und Scan). Sie ist die einzige Packliste (`ActivityMaterialJourneyView`, auch im Tab «Packliste»); die frühere Zweispalten-Packliste ist entfernt (Issue #366).
- `IMPLEMENTIERT` Statusmeldungen im Postfach des Departments ([nachrichtenzentrale.md](../../docs/nachrichtenzentrale.md)).

## Tests

Nicht in diesem Durchgang ausgeführt. Die Abnahmeliste der Journey steht in `docs/activities/journey-pack-workflow-abnahme.md`.

## Offen

- `IMPLEMENTIERT` Ablauf der J+S-Bestellung, aus dem Code abgeleitet (`backend/src/Controller/ActivityJsOrderController.php`, `Service/Activity/JsOrderCoachMailService.php`, `Service/JsOrderPrefillService.php`; **Entwurf, vom PO zu prüfen**):
  1. **Voraussetzung:** Aktivität vom Typ Lager oder Event mit eingeschaltetem J+S-Leihmaterial. Sonst Ablehnung (422).
  2. **Formular:** Bestellformular mit Blöcken (u. a. Block 2: Coach, Lieferdatum; Block 3: Zustelladresse). Vorbefüllung aus Aktivität, Profil und Department-Voreinstellungen; Dotationsregeln füllen Positionen. Bearbeiten: im Entwurf wer das Aktivitätsmaterial bearbeiten darf; nach dem Entwurf nur Department-`mw` oder `dc` des Gastgebers.
  3. **PDF erzeugen** aus dem Formular (pdftk-Formular, `ActivityJsOrderPdfService`).
  4. **An Coach übergeben:** verlangt mindestens eine Position, Lieferdatum, bei Zustellung (nicht Abholung in Thun) die Adresse in Block 3; Status Entwurf → bereit, Zeitpunkt und Person werden festgehalten.
  5. **Mail an den Coach** mit PDF-Anhang; Adresse aus dem Formular, sonst Department-Voreinstellung `js.default_coach_email`, sonst Fehler. Ohne Mail-Konfiguration Fehler.
  6. **Als bestellt markieren** (nur nach Übergabe): Status bestellt, Zeitpunkt und Person.
  7. **Empfang erfassen** je Position (erhaltene Menge höchstens Bestellmenge), Retour (höchstens erhaltene Menge); Checkliste erst nach Übergabe, durch alle mit Leserecht auf die Aktivität.
  8. **Rückgabe bestätigen:** nur wenn für alle bestellten Positionen ein Empfang erfasst ist; Status abgeschlossen. Storniert: keine Änderungen mehr.
- `UNKLAR` Was der J+S-Coach ausserhalb der Mail sieht (kein Login des Coachs belegt) und wer die Bestellung beim Bundesamt effektiv auslöst; Ergänzung des PO erwünscht.
