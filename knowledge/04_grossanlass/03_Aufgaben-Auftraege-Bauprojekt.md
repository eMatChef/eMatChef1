# 03 Aufgaben, Aufträge, Bauprojekt

Aufträge und Bauaufträge mit Ort, Zeitfenster, Aufgaben, Material- und Helferbedarf, Abhängigkeiten und Abnahme. Helferzuteilung: [04](./04_Helferpool-und-Einsatzplanung.md); Material als Wunsch: [02](./02_Planung-und-Fragerunden.md#wünsche); Fahraufträge: 08 (folgt).

## Zielbild

- `IMPLEMENTIERT` (Konzept `docs/grossanlass/bauprojekt-ort-helfer.md` §1) Ein Bauprojekt ist Ort + grobes Zeitfenster + zwei Listen: Aufgaben (Arbeit) und Material (Bedarf). Materialzeilen sind Wünsche und zählen beim Bündeln mit; Fahraufträge laufen über das zentrale Einsatz-Tool.
- `ENTSCHIEDEN` (frühere Festlegung, `bauprojekt-ort-helfer.md` §7 «Bewusst nicht») Keine zweite Fahrauftrag-Tabelle, Material nicht zugleich als Einsatz und Wunsch, keine Wünsche automatisch aus Einsätzen, keine Aufgaben im Bedarf-Pool, keine Lagerplätze als Event-Orte.
- `ENTSCHIEDEN` (frühere Festlegung, `docs/grossanlass/UI-MOCKUP-ABGLEICH.md` §7) Aufträge und Bauaufträge: ein Modell (Group-Blatt), eine Ansicht.
- `IMPLEMENTIERT` (Konzept `bauprojekt-ort-helfer.md` §3.5) Helfer sehen Arbeit erst nach Freigabe; die Freigabe entscheidet das Backend.
- `IMPLEMENTIERT` (`Service/Grossanlass/GrossanlassOrderArchiveService.php`) Bauaufträge mit ausgeführter oder protokollierter Arbeit werden archiviert statt gelöscht.
- `GEPLANT` (UI-Prototyp `frontend/src/views/grossanlass/ressourcen/gaRessourcenMock.ts`, nicht bestätigt) Gemeinsame Ressourcenanforderungen (Kran, Stapler, Maschine, Fahrzeug, Anhänger, Werkzeug, Helfer) mit Zeitfenster aus der Planung, die die Logistik übernimmt; ohne zweite Ressourcen-/Transportstruktur.

## Fachlicher Ablauf (Phase 3: Organisation)

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-26) Aufgaben legt jede Rolle ausser der Ebene Helfer an (wie Aufträge); abnehmen darf die Ressortleitung des Auftrags sowie `mw`/`dc`. `IMPLEMENTIERT` (2026-10-27, ungeprüft durch PO): Anlegen prüft `canCreateTask` (nicht `h`; `b` nur im direkt zugewiesenen Auftrag). Ist: Abnahme-Rechte nicht per API getestet.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-26) Ein Helfer kann eine Aufgabe **annehmen**. Damit wird er Verantwortlicher der Aufgabe und setzt deren Status selbst. `IMPLEMENTIERT` (2026-10-28): `POST …/groups/{id}/tasks/{taskId}/claim` (`GrossanlassBauprojektService::claimTask`): Wer an der Aufgabe eingeteilt ist oder bearbeiten darf, wird Verantwortlicher; eine vergebene Aufgabe lässt sich nicht wegnehmen. Danach meldet der Verantwortliche den Status selbst. Knopf «Aufgabe annehmen» in der Aufgabenansicht.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-26) Anmeldung der Helfer: über Hitobito, Google, eMatChef-Konto oder weitere Anbieter. Ist die E-Mail bekannt und will jemand ohne Login etwas tun, erhält er einen **Einmalzugang per E-Mail**. Ist: Hitobito und Google-Anmeldung vorhanden; der Einmalzugang für Helfer fehlt (`GEPLANT`, siehe [04](./04_Helferpool-und-Einsatzplanung.md)).
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-26) Die **Arbeit gibt frei, wer den Auftrag erstellt hat** (Status `build`). Danach geben `mw` und `lw` die Materialien und Fahrzeuge frei. `IMPLEMENTIERT` (2026-10-28, ungeprüft durch PO): Die Freigabe von Material und Fahrzeugen ist die Einsatz-Freigabe. Stammdaten `material_logistics_separate` (Schalter «Material und Logistik sind getrennte Ressorts»): bei getrennten Ressorts gibt jeder Einsatz je Art nur die eigene Seite frei (Fahrzeuge `lw`/`clw`, Material `mw`/`cmw`), ein Auftrag mit beidem braucht beide Freigaben; bei einem gemeinsamen Ressort geben alle vier jeden Einsatz frei. `dc` gibt nicht mehr frei (reicht aber direkt ein), die Rolle `lw`/`clw` sieht den Material-Überblick. `canSetBuildStatus` entscheidet weiter über Rollen und Ressortzugehörigkeit.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-26) Fällt der Ersteller weg (Rolle geändert, Ressort verlassen), gibt frei, wer den Auftrag fachlich noch sieht, also wer im Ressort oder Bereich des Auftrags Mitglied ist.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-26) Abhängigkeiten zwischen Aufgaben und Aufträgen sind **wichtig** und gehören zur Organisationsphase.

## Ist

### Aufträge und Bauaufträge

- `IMPLEMENTIERT` Aufträge sind Gruppen im Ressort-Baum: `Group::GROSSANLASS_KIND_AUFTRAG` (normaler Auftrag) und `teilbereich` (Bauauftrag/Bauprojekt), siehe [01](./01_Grundstruktur-und-Berechtigungen.md#ressort-baum).
- `IMPLEMENTIERT` Bauvorhaben-Status an der Gruppe: `planned`, `quoted`, `build`, `use`, `teardown`, `done`, `aborted` (`Entity/Group.php`); setzen über `PATCH …/groups/{id}/bauprojekt`, Recht `canSetBuildStatus`.
- `IMPLEMENTIERT` Orte am Auftrag (`…/groups/{id}/places`, `department_grossanlass_place_group`), Zeitfenster, Fahrzeugwünsche (`…/groups/{id}/vehicles`), Material (`…/groups/{id}/material` = Wunschzeile), Helferbedarf (`…/groups/{id}/helper-need`).
- `IMPLEMENTIERT` Gesamtabnahme des Bauauftrags: melden, annehmen, zurückweisen, zurückziehen, wieder öffnen (`…/groups/{id}/acceptance/…`, `GrossanlassOrderAcceptanceService`).
- `IMPLEMENTIERT` Archivieren/Wiederherstellen (`…/groups/{id}/archive`, `…/restore`, Protokoll `DepartmentGrossanlassOrderArchiveLog`); physisches Löschen nur ohne Historie.
- `IMPLEMENTIERT` Auftragskarten mit berechneten Kennzahlen (Material, Aufgaben, Besetzung; nichts gespeichert) `GET …/groups/order-cards` (`GrossanlassOrderCardService`).
- `IMPLEMENTIERT` Frontend: Aufträge unter Planung `views/grossanlass/auftraege/GrossanlassAuftraegeView.vue` (echte API `api/grossanlassGroups.ts`), Dialog `components/grossanlass/GrossanlassOrderDialog.vue`, Helferauftrag-Druck `GrossanlassHelferauftragPrintView.vue`.

### Aufgaben

- `IMPLEMENTIERT` Aufgaben je Auftrag (`DepartmentGrossanlassTask`), Status `open` → `progress` → `review` → `done`; melden, abnehmen, zurückweisen; blockieren/entsperren; Schritte (anlegen, sortieren, ändern, löschen) — `GrossanlassTaskWorkflowService`, Routen `…/groups/{id}/tasks/…`.
- `IMPLEMENTIERT` Abhängigkeiten zwischen Aufgaben und zwischen Aufträgen mit Modus `sequential`/`simultaneous` und manueller Freigabe (`DepartmentGrossanlassDependency`, `GrossanlassDependencyService`). Abweichung: `docs/grossanlass/README.md` §0.3 nennt Abhängigkeiten noch «nicht gebaut».
- `IMPLEMENTIERT` Aufgabenübersicht `GET …/groups/tasks`; Freigaberegel: Arbeit sichtbar für Helfer erst ab Bauvorhaben-Status `build`/`use`/`teardown`/`done` (`Group::isBuildReleased()`, Filter über `seesOnlyReleasedWork`).
- `IMPLEMENTIERT` Frontend: `views/grossanlass/aufgaben/GrossanlassAufgabenMasterView.vue` mit `useGaAufgaben.ts` (echte API).

### Ressourcen

- `IMPLEMENTIERT` (UI-Prototyp, ohne API) `views/grossanlass/ressourcen/gaRessourcenMock.ts`, genutzt von `auftraege/gaAuftraegeMock.ts` und `live/gaLiveModel.ts`; kein Backend, keine Persistenz.

## Tests

Am 2026-10-25 ausgeführt, grün:

- Backend: `GrossanlassTaskWorkflowServiceTest`, `GrossanlassDependencyServiceTest`, `GrossanlassOrderAcceptanceServiceTest`, `GrossanlassOrderArchiveServiceTest`, `GrossanlassOrderCardServiceTest`, `tests/Entity/GrossanlassReleaseRuleTest.php`, `tests/Integration/GrossanlassTaskReleaseIntegrationTest.php` (Helfer sieht Arbeit/Fahrten erst nach Freigabe, auch nicht über Gruppen-Endpunkte).
- Frontend: `useGaAufgaben.spec.ts`, `gaAufgabenUi.spec.ts`, `gaFahrauftragTasks.spec.ts`, `grossanlassBauprojektWindow.spec.ts`, `gaAufgabenMock.spec.ts`.
- Lücke: kein Integrationstest für Abnahme-, Archiv- und Abhängigkeits-Endpunkte (nur Service-Tests); Rechte von Ressortleitung vs. Materialchef bei Aufgaben-Abnahme nicht per API getestet.

## Offen

- `GEPLANT` Ressourcenanforderungen mit Backend (Datenmodell offen); die Prototyp-Ansichten benutzen Demo-Daten.
- `UNKLAR` Fachlich: Wer darf Aufgaben abnehmen und Bauaufträge abnehmen (Rolle, Ressortleitung des Zweigs)? Im Code verteilt auf `GrossanlassTaskWorkflowService` und `GrossanlassOrderAcceptanceService`, nicht als Matrix dokumentiert.
- `UNKLAR` `auftraege/gaAuftraegeMock.ts` (Demo-State) bleibt neben der echten Ansicht bestehen und speist Live-/Demo-Sichten; ob er für die Produktion entfernt oder klar getrennt wird, ist offen.
