# 02 Planung und Fragerunden

Stammdaten und Struktur des Anlasses, Teilnehmer-Departments, Planungsrunden mit Formularen und die daraus entstehenden Wünsche. Weiterverarbeitung der Wünsche in der Beschaffung: 05 (folgt).

## Zielbild

- `IMPLEMENTIERT` (Konzept `docs/grossanlass/README.md` §7) Der Anlass wird im Entwurf vorbereitet (Stammdaten, Struktur, Ressorts, Runden, Activities); erst die Freigabe lädt Gast-Departments ein.
- `IMPLEMENTIERT` (Konzept `docs/grossanlass/README.md` §9, `20260823_New_concept.md` §9) Bedarf entsteht über Formulare in Planungsrunden. Ein Wunsch hat zwei Schärfen (Grob → Fein) am selben Datensatz, keine zweite Rundenart für die Detailplanung.
- `IMPLEMENTIERT` (Konzept `docs/grossanlass/README.md` §9.0) Drei Formularzwecke: Materialwunsch (landet im Bedarf), Firmenvorschlag (Vorschlag für Anfragen) und freie Idee (Posteingang, explizite Übernahme).
- `GEPLANT` (Konzept `docs/grossanlass/README.md` §9.0, §0.8, nicht bestätigt) Weitere Rundenarten: J+S-Vorgabe (`js_vorgabe`) mit automatischem Versand, Eigenmaterial der Gäste (`eigenmaterial`), zentrale Zuweisung Lager → Ressorts (`grossanlass_central`), Freigabe vor Aufbau (`freigabe`).
- `GEPLANT` (Konzept `docs/grossanlass/README.md` §0.8, nicht bestätigt) Gäste sehen Aufbau/Abbau/Vorevent in ihrer Pfadi-Aktivitätsliste.

## Ist

### Stammdaten, Struktur, Teilnehmer

- `IMPLEMENTIERT` `GrossanlassPlanungController` / `GrossanlassPlanungService`: Übersicht und Stammdaten (`GET/PATCH …/planung`), Unterlager, zusätzliche Activities, Teilnehmer-Departments (suchen, hinzufügen, ändern, entfernen), Fahrzeugwünsche-Liste.
- `IMPLEMENTIERT` Gast-Freigabe `POST …/publish`: Teilnehmer `planned` → `pending`, Inbox-Einladung; Annahme durch das Gast-Department `POST …/invites/{participantId}/respond`. Voraussetzungen siehe [01](./01_Grundstruktur-und-Berechtigungen.md#anlegen-einrichtung-freigabe).
- `IMPLEMENTIERT` Schreibrechte Planung: `GrossanlassAccessService::canManagePlanung` (`mw`, `cmw`, sonst volle Gruppenverwaltung im Department; `dc` ausgeschlossen).
- `IMPLEMENTIERT` Frontend: `GrossanlassPlanungView.vue` mit `GrossanlassPlanungStammdatenView`, `…StrukturView`, `…ActivitiesView`, `…FreigabeView`.

### Planungsrunden und Formulare

- `IMPLEMENTIERT` Runden je Anlass (`ActivityGrossanlassRound`): Status `scheduled` / `open` / `closed`, Fenster `opens_at`/`closes_at`, Aktionen anlegen, ändern, öffnen, schliessen, wieder öffnen (`GrossanlassPlanningRoundController`).
- `IMPLEMENTIERT` Automatisches Öffnen/Schliessen (`use_auto_schedule`) wird beim Lesen und Anlegen angewendet (`GrossanlassPlanningRoundService::applyAutoSchedule`), nicht durch einen Hintergrundjob.
- `IMPLEMENTIERT` Formularzweck `form_purpose` mit `material_wish`, `company_tip`, `free` (`ActivityGrossanlassRound::FORM_PURPOSES`), wählbar beim Anlegen (`GrossanlassRoundsTab.vue`). Abweichung: `docs/grossanlass/README.md` §0.4/§0.8 führt die beiden letzten noch als PLANNED.
- `IMPLEMENTIERT` Formulardefinition je Runde (`GrossanlassRoundFormController`, Feldkatalog `GrossanlassFormFieldCatalog`); bearbeiten nur Materialchef (`canManageGrossanlassForm` = Rolle `mw`).
- `IMPLEMENTIERT` Grob/Fein als Stufe am Wunsch (`activity_grossanlass_wish_line.last_stage`, Default `grob`); Fein-Runde zeigt Kandidaten aus Grob (`GET …/rounds/{roundId}/refine-candidates`).

### Wünsche

- `IMPLEMENTIERT` Wunsch anlegen, ändern, löschen, annehmen (`GrossanlassWishController`, `GrossanlassWishService`). Annehmen nur Materialchef (`canAcceptWishResponses`). Eingabe ins richtige Ressort über `canSelectRessortForWish`; ausserhalb offener Runden nur für den Materialchef.
- `IMPLEMENTIERT` Wunschfelder zusätzlich zu Ressort, Bezeichnung, Menge, Ort, Zeitraum: Einheit (`quantity_unit`), «genug vorhanden» mit Herkunft Bestand/Zusage, selbst organisiert, Abholung beim Partner, Zurückbringen, Beschaffungskategorie (`ActivityGrossanlassWishLine`).
- `IMPLEMENTIERT` Material am Bauprojekt ist ebenfalls eine Wunschzeile in der offenen Materialrunde (`createProjectMaterialWish`); siehe [03](./03_Aufgaben-Auftraege-Bauprojekt.md).
- `IMPLEMENTIERT` «Mein Ressort» (`GET …/mein-ressort/wishes`, `GrossanlassMeinRessortView.vue`) und Abholungen bei Partnern (`GET …/abholen`, `GrossanlassPlanungAbholenView.vue`).
- `IMPLEMENTIERT` Firmenvorschläge und freie Ideen landen in der Sammelstelle der Beschaffung (`GrossanlassAnswerCollectorService`; Aktionen «zu Anfrage», «zu Material», «verwerfen» in `GrossanlassProcurementController`), Details in 05.

## Tests

Am 2026-10-25 ausgeführt, grün:

- Backend: `GrossanlassCollectorDecisionTest`, `GrossanlassFormFieldCatalogTest`, `GrossanlassGrobFeinRulesTest`, `GrossanlassSetupIntegrationTest::testGuestInvitationNeedsTheReleasedSetup`.
- Frontend: `grossanlassRoundForm.spec.ts`, `grossanlassWishPeriod.spec.ts`.
- Lücke: kein Integrationstest für Rundenlebenszyklus (öffnen/schliessen/Auto-Schedule), Wunsch-API (Rechte, Eingabe ausserhalb offener Runde) und Teilnehmer-Einladung inkl. Annahme.

## Offen

- `UNKLAR` Fachlich: Formular bearbeiten und Wünsche annehmen darf nur `mw`, Planung bearbeiten auch `cmw`. Ist diese Trennung gewollt?
- `UNKLAR` Auto-Schedule wirkt nur, wenn jemand die Runden liest oder anlegt; ob das für Öffnungs-/Schliesszeitpunkte (z. B. Benachrichtigung) genügt, ist nicht entschieden.
- `GEPLANT` Rundenarten `js_vorgabe`, `eigenmaterial`, `grossanlass_central`, `freigabe`; Gast-Sicht in Pfadi-Aktivitäten; E-Mail/Push zur Einladung.
- `UNKLAR` `docs/grossanlass/README.md` §0.4/§0.8/§9 ist bei den Formularzwecken veraltet; Bereinigung in `docs/` erst bei deren Archivierung.
