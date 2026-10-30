# 02 Planung und Fragerunden

Stammdaten und Struktur des Anlasses, Teilnehmer-Departments, Planungsrunden mit Formularen und die daraus entstehenden Wünsche. Weiterverarbeitung der Wünsche in der Beschaffung: 05 (folgt).

## Zielbild

- `IMPLEMENTIERT` (Konzept `docs/grossanlass/README.md` §7) Der Anlass wird im Entwurf vorbereitet (Stammdaten, Struktur, Ressorts, Runden, Activities); erst die Freigabe lädt Gast-Departments ein.
- `IMPLEMENTIERT` (Konzept `docs/grossanlass/README.md` §9, `20260823_New_concept.md` §9) Bedarf entsteht über Formulare in Planungsrunden. Die frühere Unterscheidung Grob/Fein am Wunsch ist entfernt (`ENTSCHIEDEN`, Entscheid PO, 2026-10-27; `IMPLEMENTIERT` 2026-10-28, siehe [05](./05_Materialbedarf-und-Beschaffung.md)).
- `IMPLEMENTIERT` (Konzept `docs/grossanlass/README.md` §9.0) Drei Formularzwecke: Materialwunsch (landet im Bedarf), Firmenvorschlag (Vorschlag für Anfragen) und freie Idee (Posteingang, explizite Übernahme).
- `GEPLANT` (Konzept `docs/grossanlass/README.md` §9.0, §0.8, nicht bestätigt) Weitere Rundenarten: J+S-Vorgabe (`js_vorgabe`) mit automatischem Versand, Eigenmaterial der Gäste (`eigenmaterial`), zentrale Zuweisung Lager → Ressorts (`grossanlass_central`), Freigabe vor Aufbau (`freigabe`).
- `GEPLANT` (Konzept `docs/grossanlass/README.md` §0.8, nicht bestätigt) Gäste sehen Aufbau/Abbau/Vorevent in ihrer Pfadi-Aktivitätsliste.

## Fachlicher Ablauf (Phase 2: Planung)

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-26) Der Kern der Planung sind die **Aufträge** ([03](./03_Aufgaben-Auftraege-Bauprojekt.md)): Sie erzeugen den Bedarf an Material und Fahrzeugen. Wünsche aus Planungsrunden sind dagegen ein Nebenkanal und weniger wichtig.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-26) Die Planung (Stammdaten usw.) darf neben `mw` und `cmw` auch `dc` bearbeiten. `IMPLEMENTIERT` (2026-10-27, ungeprüft durch PO): `canManagePlanung` und `gaCanManagePlanung` schliessen `dc` ein.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-26) Teilnehmer-Departments (Gäste) sowie Einladung und Annahme werden bis 2026-11-08 nicht gebraucht; der PO kennt das Konzept noch nicht. Gilt damit als `GEPLANT`, nicht Teil der Organisationsphase.
- `UNKLAR` Der Strukturmodus (`offen`, `verschachtelt`, `parallel`) betrifft nur die Zuordnung von Gast-Abteilungen zu Ressorts und Unterlagern (`GrossanlassPlanungStrukturView.vue`). Er ist damit ebenfalls zurückgestellt; Entscheid, ob er bestehen bleibt, steht aus.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-26) Aufträge anlegen darf jede Rolle ausser der Ebene Helfer (`ga-h`). Ausnahme `ga-b`: siehe unten. `IMPLEMENTIERT` (2026-10-27, ungeprüft durch PO): `GrossanlassAccessService::canCreateAuftrag` (jede Rolle ausser `h`/`b`, im eigenen Ressort-Zweig; Strukturrollen und Leitungen wie bisher), angewendet in `GrossanlassGroupService::createGroup` für Art `auftrag`.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-26) Material und Fahrzeuge am Auftrag laufen **indirekt** als Wunsch bzw. Bedarf. In der Beschaffung (Bedarf) fasst der `mw` die einzelnen Artikel aller Aufträge zusammen, kategorisiert und bündelt gleiche Artikel. Ist: so umgesetzt (Wunschzeile, Bündeln in `GrossanlassProcurementService`).
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-26) Material und Fahrzeuge können in der Beschaffung **getrennt oder gemeinsam** geführt werden, einstellbar je Anlass (Logistik und Material können getrennte Ressorts sein). Ist: Fahrzeugbedarf wird gemeinsam mit Material gebündelt (`addVehicleQuantity`); die Einstellung gibt es nicht.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-26) Material, das ein Ressort oder Bereich **selbst organisiert**, wird in der Beschaffung ebenfalls angezeigt (getrennt gekennzeichnet). Ist: Flag `self_organized` an der Wunschzeile; dann nicht in der Beschaffung des Materialchefs. Anzeige im Bedarf ist anzupassen.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-26) Jeder Auftrag gehört zu genau einem Ressort oder Bereich. Mit weiteren Ressorts oder Bereichen wird er über **«Teilen»** geteilt (Knopf; kommt später, nicht Teil der Organisationsphase bis 2026-11-08, Entscheid PO 2026-10-26). Zusätzlich lassen sich einzelne Aufgaben, Materialzeilen und Fahrzeuge einem anderen Bereich **zur Verantwortung** zuordnen. Ist: Teilen von Knoten existiert (`GrossanlassGroupController` `…/shares`, Regeln in `GrossanlassGroupShareRules`, Ziel nur Ressort oder Bereich); ob sich Aufträge teilen lassen und die Zuordnung einzelner Aufgaben, Material und Fahrzeuge zu einem Bereich vorhanden sind, ist zu prüfen.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-26) Externe (`ga-b`) legen keine Aufträge an. Sie bekommen einen Auftrag zugewiesen und erfassen darin Aufgaben, Material und Fahrzeuge.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-26) Ob Material und Logistik ein gemeinsamer oder zwei getrennte Bereiche sind, wird in den **Stammdaten** des Anlasses festgelegt. Daran hängt, ob die Beschaffung Fahrzeuge und Material gemeinsam oder getrennt führt (ersetzt die frühere Einstellung in der Beschaffung).
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-30) Für die Organisationsphase bleiben die vorhandenen Planungsrunden und das Wunschformular unverändert; Änderungen erst nach den ersten echten Erfahrungen. Es gibt **keine Feinrunde** mehr (auch nicht als Hinweis in der Oberfläche).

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
- `IMPLEMENTIERT` (2026-10-28) Organisator am Wunsch (`organizer_group_id`, `organizer_user_id`): Ressort oder Bereich muss im Anlass liegen, eine Person muss Mitglied sein und braucht ein Ressort; bei «selbst organisiert» ist das eigene Ressort der Standard. `IMPLEMENTIERT` (2026-10-29): Bei «selbst organisiert» im Bauprojekt-Formular wird das Organisator-Ressort gewählt (Standard das Ressort des Bauprojekts oder dessen Eltern) und als `organizer_group_id` an die Beschaffungsposition gespeichert (Standard sonst das eigene Ressort, optional eine Person); die Bedarfsliste der Beschaffung zeigt «Organisiert: …» (bei Positionen aus Wünschen der Organisator des ersten verknüpften Wunsches). Offen: Personenwahl im Formular.

### Wünsche

- `IMPLEMENTIERT` Wunsch anlegen, ändern, löschen, annehmen (`GrossanlassWishController`, `GrossanlassWishService`). Annehmen nur Materialchef (`canAcceptWishResponses`). Eingabe ins richtige Ressort über `canSelectRessortForWish`; ausserhalb offener Runden nur für den Materialchef.
- `IMPLEMENTIERT` Wunschfelder zusätzlich zu Ressort, Bezeichnung, Menge, Ort, Zeitraum: Einheit (`quantity_unit`), «genug vorhanden» mit Herkunft Bestand/Zusage, selbst organisiert, Abholung beim Partner, Zurückbringen, Beschaffungskategorie (`ActivityGrossanlassWishLine`).
- `IMPLEMENTIERT` Material am Bauprojekt ist ebenfalls eine Wunschzeile in der offenen Materialrunde (`createProjectMaterialWish`); siehe [03](./03_Aufgaben-Auftraege-Bauprojekt.md).
- `IMPLEMENTIERT` «Mein Ressort» (`GET …/mein-ressort/wishes`, `GrossanlassMeinRessortView.vue`) und Abholungen bei Partnern (`GET …/abholen`, `GrossanlassPlanungAbholenView.vue`).
- `IMPLEMENTIERT` Firmenvorschläge und freie Ideen landen in der Sammelstelle der Beschaffung (`GrossanlassAnswerCollectorService`; Aktionen «zu Anfrage», «zu Material», «verwerfen» in `GrossanlassProcurementController`), Details in 05.

## Tests

Am 2026-10-25 ausgeführt, grün:

- Backend: `GrossanlassCollectorDecisionTest`, `GrossanlassFormFieldCatalogTest`, `GrossanlassSetupIntegrationTest::testGuestInvitationNeedsTheReleasedSetup`.
- Frontend: `grossanlassRoundForm.spec.ts`, `grossanlassWishPeriod.spec.ts`.
- Lücke: kein Integrationstest für Rundenlebenszyklus (öffnen/schliessen/Auto-Schedule), Wunsch-API (Rechte, Eingabe ausserhalb offener Runde) und Teilnehmer-Einladung inkl. Annahme.

## Offen

- `UNKLAR` Fachlich: Formular bearbeiten und Wünsche annehmen darf nur `mw`, Planung bearbeiten auch `cmw`. Ist diese Trennung gewollt?
- `UNKLAR` Auto-Schedule wirkt nur, wenn jemand die Runden liest oder anlegt; ob das für Öffnungs-/Schliesszeitpunkte (z. B. Benachrichtigung) genügt, ist nicht entschieden.
- `GEPLANT` Rundenarten `js_vorgabe`, `eigenmaterial`, `grossanlass_central`, `freigabe`; Gast-Sicht in Pfadi-Aktivitäten; E-Mail/Push zur Einladung.
- `UNKLAR` `docs/grossanlass/README.md` §0.4/§0.8/§9 ist bei den Formularzwecken veraltet; Bereinigung in `docs/` erst bei deren Archivierung.
