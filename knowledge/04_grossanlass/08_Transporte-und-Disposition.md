# 08 Transporte und Disposition

Fahrzeuge, Fahrzeugwünsche, Fahraufträge (Einsätze mit Fahrt), Touren, Chauffeure, Freigaben, Scans und Ausführung. Material und Packs selbst: 07 (folgt); Personaleinsatz: [04](./04_Helferpool-und-Einsatzplanung.md); Beschaffung von Fahrzeugen: [05](./05_Materialbedarf-und-Beschaffung.md).

## Zielbild

- `IMPLEMENTIERT` (Konzept `docs/grossanlass/logistik-disposition.md`) Eine zentrale Disposition (`/{deptId}/ga/logistics/dispatch`) für alle Transporte; Planung → Transporte erfasst nur Anforderungen, `/ga/tasks` zeigt nur freigegebene Fahrten.
- `IMPLEMENTIERT` (Konzept `docs/grossanlass/rollen-postfach-fahrten.md` §6) Fahren ist eine Fähigkeit, keine Rolle: Fahrausweise im Profil plus Freigabe auf der Benutzerkarte des Anlasses.
- `IMPLEMENTIERT` (Konzept `rollen-postfach-fahrten.md` §7.1) Zwei Freigaben: «Einsatz frei» (OK-Leitung, MW, CMW) und «Fahrt frei» (nur MW/CMW, erst nach dem Packen).
- `GEPLANT` (Konzept `docs/grossanlass/materialfluss.md` §5, nicht bestätigt) Inbound-Fahrten: Abholung bei der Firma mit externem Ursprung, Richtung und Ankunft = Wareneingang im bestehenden Einsatz-/Pack-/Fahrt-Mechanismus.
- `GEPLANT` (Konzept `docs/grossanlass/README.md` §10.3, nicht bestätigt) Fahrzeug eines anderen Departments leihweise für den Grossanlass bereitstellen.
- `GEPLANT` (Konzept `rollen-postfach-fahrten.md` §3.5a, nicht bestätigt) Eigene Logistikrechte für Logistikwart/Co-Logistikwart ([01](./01_Grundstruktur-und-Berechtigungen.md#offen)).

## Fachlicher Ablauf

### Beteiligte

| Beteiligte | Rolle im Ablauf | Beleg |
| --- | --- | --- |
| Ressorts / Auftragsverantwortliche | erfassen Fahrzeugwünsche am Auftrag, beantragen Änderungen an geplanten Fahrten | `…/groups/{id}/vehicles`, `POST …/logistics/needs/{id}/change-requests` |
| Logistikwart, Co-Logistikwart (`lw`, `clw`); bei gemeinsamem Ressort von Material und Logistik auch `mw`, `cmw` | disponieren: Touren anlegen, bestätigen, freigeben, abschliessen; Fahrzeugwunsch in Fahrauftrag überführen (Entscheid PO 2026-10-27, Abschnitt «Entscheide»); Fahrausweis ansehen und prüfen `mw`, `cmw`, `lw`, `clw`, `dc` | `canReleaseTrip`, `canSeeDriveDetails`, `GrossanlassDispatchService::assertCanManage` |
| OK-Leitung (`dc`) | gibt Einsätze frei, sieht die Disposition, gibt keine Fahrten frei | `canApproveEinsatz`, `canSeeAnlassOverview` |
| Chauffeur (Benutzer mit freigegebener Fahrkarte) | startet und beendet zugewiesene Fahrten per Scan, sieht nur eigene freigegebene Fahrten | `scan-start`, `scan-arrive`, `GET …/uebersicht` (eigene Fahrten) |
| Helfer ohne Übersichtsrecht | sehen Fahrten erst nach Freigabe | `seesOnlyReleasedWork` |

### Ablauf

1. **Auslöser:** Ein Auftrag braucht ein Fahrzeug vor Ort (`site_use`) oder einen Transport (`transport`), oder ein Einsatz wird mit Zustellung «Fahrt» (`delivery = trip`) angelegt.
2. **Bedarf:** Fahrzeugwünsche (`department_grossanlass_vehicle_need`) und Fahraufträge (Einsätze mit Fahrt) erscheinen offen in der Disposition; ein Transportwunsch kann in einen Fahrauftrag überführt werden (genau einmal).
3. **Tour:** Die Logistik fasst Bedarfe zu einer Tour zusammen (Entwurf), setzt Fahrzeug, Chauffeur, Anhänger und Stopps; Vorschläge bündeln Bedarfe mit gleichem Ziel oder nahem Zeitfenster.
4. **Bestätigen:** nur mit Fahrzeug, Chauffeur mit gültiger Fahrkarte, mindestens einem Bedarf und ohne Konflikt; jede spätere Änderung setzt die Tour auf Entwurf zurück.
5. **Freigeben:** «Einsatz frei» durch OK-Leitung/MW/CMW; «Fahrt frei» durch MW/CMW nach dem Packen; in einer Tour nur, wenn die Tour bestätigt ist (Chauffeur und Abladeort werden übernommen).
6. **Ausführen:** Pack-QR starten (`in_transit`), Ziel-QR scannen (`at_place`); begründete Ausnahme «manuell angekommen».
7. **Abschliessen:** Tourabschluss hält gelieferte Fahrten fest, nicht gestartete werden wieder offener Bedarf.

**Ergebnisse:** bestätigte Touren mit Protokoll, freigegebene und ausgeführte Fahrten, Änderungswünsche mit Entscheid.

**Übergaben:** aus 03 (Fahrzeugwünsche am Auftrag), 05 (Fahrzeuge als Chargen, Beschaffungslinie), 07 (Pack-Status steuert die Fahrbereitschaft) → zu 03 (`/ga/tasks` zeigt freigegebene Fahrten), 09 (Leitstände lesen Disposition), 06 (Abhol-/Liefer-Einsätze aus dem Wareneingang).

### Statusübergänge

| Objekt | Status | Beleg |
| --- | --- | --- |
| Einsatz / Fahrauftrag | `planned` → `pending_approval` → `issued` → `returned`; Zustellung `trip` oder `pickup`; Art `einsatz` oder `order` (Nachbedarf) | `DepartmentGrossanlassEinsatz` |
| Pack | `staging` → `trip_released` → `in_transit` → `at_place` | `DepartmentGrossanlassPack` |
| Tour | `draft` → `confirmed` → `closed`; «unterwegs»/«erledigt» abgeleitet aus den Fahrten | `DepartmentGrossanlassTour` |
| Fahrzeugwunsch | Zweck `site_use` (nie Fahrauftrag) oder `transport` | `DepartmentGrossanlassVehicleNeed` |

## Fachliche Regeln

- `ENTSCHIEDEN` (frühere Festlegung, `docs/grossanlass/logistik-disposition.md` «Nicht Teil der Disposition») Keine Routenoptimierung, kein Live-GPS, keine Material- und Packverwaltung in der Disposition.
- `ENTSCHIEDEN` (frühere Festlegung, `bauprojekt-ort-helfer.md` §7) Keine zweite Fahrauftrag-Tabelle; Fahrten sind Einsätze.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-25) Ein Helfer im Pool ist nicht automatisch Chauffeur ([04](./04_Helferpool-und-Einsatzplanung.md#fachliche-regeln)).
- `IMPLEMENTIERT` Ein Bedarf wird nie kopiert; ein Bedarf gehört höchstens zu einer Tour (UNIQUE auf `tour_item`); höchstens ein Fahrauftrag je Fahrzeugwunsch (partieller Unique-Index auf `department_grossanlass_einsatz.vehicle_need_id`).
- `IMPLEMENTIERT` Tour bestätigt ≠ Fahrt freigegeben; Bestätigen ändert weder Einsatz noch Pack.
- `IMPLEMENTIERT` Konflikt, wenn sich das Zeitfenster einer Tour mit einer anderen nicht erledigten Tour oder einem Fahrauftrag desselben Fahrzeugs oder Chauffeurs überschneidet; Konflikt blockiert die Bestätigung. Fahrzeuge (Chargen `family = vehicle`) und Unikate werden nie zweimal gleichzeitig eingesetzt (Verfügbarkeitsregel, `GrossanlassAvailabilityService`).
- `IMPLEMENTIERT` Laufende Fahrt sperrt die Tour; bestätigte, laufende Tour ist nicht änderbar.
- `IMPLEMENTIERT` Planung erfasst Fahrten ohne Chauffeur (`chauffeur_deferred`); der Chauffeur kommt nur über die Tour; Freigabe ohne Tour verlangt einen gesetzten Chauffeur.
- `IMPLEMENTIERT` Scans `scan-start`, `scan-arrive`, `arrive-manual` nur durch den zugeteilten Chauffeur oder die Logistik (`canReleaseTrip`); «manuell angekommen» nur mit Begründung ab 5 Zeichen, protokolliert. Gescannt wird mit dem Scan-Feld in «Mein Ressort» (`/ga/my-unit`); es steht allen Rollen offen, weil jede Person mit Fahrkarte fahren darf, die Buchung prüft der Server.
- `IMPLEMENTIERT` Änderungswünsche der Ressorts lassen die bestehende Planung gültig, bis die Logistik entscheidet.
- `IMPLEMENTIERT` Fahren nur mit freigegebener Benutzerkarte des Anlasses und passender Klasse (`GrossanlassUserCardService::assertMayDrive`); Fahrkarten prüfen siehe Rollentabelle oben.
- `ENTSCHIEDEN` (Entscheid PO, 2027-01-02) `IMPLEMENTIERT` Angaben zum Führerausweis auf der Benutzerkarte (Klassen, Nachweis, Prüfung, Profil-Ausweis) sehen nur `mw`, `cmw`, `lw`, `clw` und `dc` sowie jede Person auf der eigenen Karte (`GrossanlassAccessRoles::canSeeDriveDetails`); die Nachweis-Datei öffnen nur diese Rollen. Wer die Angaben nicht sieht, kann sie auch nicht prüfen oder ändern (Folge daraus, ungeprüft durch PO). Alle anderen Mitglieder sehen nur, ob jemand fahren darf (`may_drive`). Der Helferpool (`canManageStaffing`) ist davon nicht betroffen. Test: `GrossanlassUserCardDriveDetailsIntegrationTest`.

## Entscheide (Phase 6: Durchführung)

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) **Fahrt frei** geben `lw` und `clw`. Sind Logistik und Material **ein** Ressort (Einstellung in den Stammdaten, [02](./02_Planung-und-Fragerunden.md)), darf auch `mw` freigeben. `IMPLEMENTIERT` (2026-10-27, ungeprüft durch PO): `GrossanlassAccessRoles::canReleaseTrip` gibt `lw`/`clw` frei; `mw`/`cmw` nur bei `material_logistics_separate = false` (Co-Rollen wie `mw` behandelt, Annahme).
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Eine Fahrt wird erst freigegeben, wenn **sicher ist, dass das Fahrzeug zur Verfügung steht** (Zusage oder Bestellung vorhanden). `IMPLEMENTIERT` (2026-10-29, für Fahrzeugfahrten): Eine Fahrzeugfahrt (`vehicle_need_id`) wird frei, sobald der Fahrzeugbedarf eine Beschaffungsposition mit Zusage oder Bestellung hat (`GrossanlassPackService::assertTripPreconditions`, `vehicleSecured`); sie braucht keinen Pack. Fahrten mit Material brauchen den Pack und zusätzlich ein gesichertes Fahrzeug der Tour (`tourVehicleSecured`: das Fahrzeug der Tour ist eine Zusage oder Bestellung mit Menge; Entscheid Master 2026-10-29). Bei Fahrten mit **Material** gelten beide Bedingungen (gepackt und Fahrzeug gesichert), bei einer reinen Fahrzeugfahrt nur «Fahrzeug gesichert» (Entscheid PO, 2026-10-27).
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Ein Chauffeur darf auch mit **Einmalzugang per Mail** fahren und scannen, sofern sein Fahrausweis geprüft ist.
- Eingeschränkt am 2027-01-02: Angaben zum Ausweis ansehen und prüfen nur noch `mw`, `cmw`, `lw`, `clw`, `dc` (siehe oben, `canSeeDriveDetails`); `hv`, `subhv` und die Schicht im Materialbüro drucken weiterhin Benutzerkarten (`canVerifyDriveCard`). Früherer Stand: (Entscheid PO, 2026-10-27) Den Fahrausweis prüfen dürfen `mw`, `cmw`, `lw`, `clw`, `dc` sowie die Verantwortlichen des Helferpools (`hv`, `subhv`) oder wer zu dieser Zeit am **Helferdesk** Schicht hat. `IMPLEMENTIERT` (2026-10-27, ungeprüft durch PO): Rollen `mw`, `cmw`, `lw`, `clw`, `dc`, `hv`, `subhv` sowie jede Person mit Konto, die jetzt einem Personalbedarf mit Merkmal `desk_shift` («Schicht Materialbüro», egal ob Helferdesk, Wareneingang oder Ausgang) zugeteilt ist (`GrossanlassAccessService::isOnDeskShift`). Das Merkmal setzen `mw`, `cmw`, `lw`, `clw` (UI: Helferpool, Bedarfszeile; `mw`, `cmw`, `lw` und `clw` erreichen die Seite).
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Inbound-Fahrten (Abholung bei der Firma) sind ein **normaler Fahrauftrag**; die Menge wird am Lager geprüft, die Ankunft bucht keinen Wareneingang.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Leihfahrzeuge anderer Departments sind eine **Erweiterung** (`GEPLANT`), nicht Teil der Organisationsphase.

## Ist

- `IMPLEMENTIERT` API `…/grossanlass/logistics/…` (`GrossanlassLogisticsController`): Disposition lesen; Touren anlegen, ändern, löschen, Bedarf hinzufügen/entfernen, Stopps ersetzen, bestätigen, zurücknehmen, freigeben, abschliessen; Bedarf freigeben, Freigabe widerrufen, Fahrzeugwunsch überführen; Änderungswünsche stellen und entscheiden. Services `GrossanlassDispatchService`, `GrossanlassTourService`, Protokoll `DepartmentGrossanlassTourEvent`, `DepartmentGrossanlassDispatchEvent`.
- `IMPLEMENTIERT` Packs und Scans unter `…/einsaetze/{id}/packs`, `…/pack-lines/{id}`, `…/packs/{id}/release|scan-start|scan-arrive|arrive-manual` (Details in 07).
- `IMPLEMENTIERT` Einsätze anlegen, ändern, ausgeben unter `…/uebersicht/einsaetze` (`GrossanlassUebersichtController`); Freigabe `canApproveEinsatz` (`mw`, `cmw`, `dc`).
- `IMPLEMENTIERT` GA-Orte und Karten (`…/places`, `…/maps`, Briefing je Ort) als Ziele der Fahrten; fachlich in [03](./03_Aufgaben-Auftraege-Bauprojekt.md).
- `IMPLEMENTIERT` Fahrzeugwünsche am Auftrag (`…/groups/{id}/vehicles`) und Liste in der Planung (`GET …/planung/fahrzeug-wuensche`); Benutzerkarten mit Fahrausweis-Nachweis (`…/user-cards/{id}/drive-proof`).
- `IMPLEMENTIERT` Frontend: Disposition `views/grossanlass/logistik/GrossanlassDispositionView.vue` mit `useGaDispo.ts` (echte API, liest und schreibt), Planung → Transporte `GrossanlassFahrauftraegeView.vue`, Fahrzeuge `GrossanlassFahrzeugeShell.vue` / `GrossanlassFahrzeugWuenscheView.vue`, Aufgabenübersicht mit Fahrten (`aufgaben/gaFahrauftragTasks.ts`).
- `IMPLEMENTIERT` Der Kommentar «Lesend; Touren folgen mit der Tour-Entität» im Kopf von `useGaDispo.ts` ist veraltet: das Composable ruft Anlegen, Bestätigen, Freigeben, Abschliessen und Überführen über `api/grossanlassLogistics.ts` auf.
- `IMPLEMENTIERT` (UI-Prototyp, ohne API) `logistik/gaDispoMock.ts` speist nur Live-/Demo-Ansichten, solange keine Dispositionsdaten geladen sind; nie beides nebeneinander (`docs/grossanlass/logistik-disposition.md` «Leitstände»).
- `IMPLEMENTIERT` (teilweise) Abhol-/Liefer-Einsatz aus dem Wareneingang (`frontend/src/views/grossanlass/gaPickupEinsatz.ts`): immer als Selbstabholung, ohne externen Ursprung und ohne Wareneingangsbuchung bei Ankunft (`materialfluss.md` §5).

## Tests

Am 2026-10-25 ausgeführt, grün:

- Backend: `tests/Integration/GrossanlassTourIntegrationTest.php` (Bündeln ohne Kopie, nur Logistik schreibt, Helfer sieht nichts, Bestätigen braucht Ressourcen und ist keine Freigabe, Fahrzeug-/Chauffeur-Konflikte, Stoppreihenfolge, laufende Fahrt sperrt), `GrossanlassDispatchIntegrationTest` (Status und Department-Grenze, Pack-Status steuert Bedarf, Fahrzeugwünsche ohne Fahrt, Helfer abgewiesen), `GrossanlassDispatchExecutionIntegrationTest` (Freigabe getrennt von Bestätigung, manuelle Ankunft mit Begründung, Tourabschluss, Änderungswunsch, Scanrechte, Überführung genau einmal, `site_use` nie überführt, Chauffeur sieht nur eigene Fahrten), `GrossanlassTaskReleaseIntegrationTest::testHelperSeesTripsOnlyWhenReleased`, `GrossanlassAvailabilityIntegrationTest` (Unikat/Fahrzeug nie doppelt), `GrossanlassPlaceCodesTest`, `GrossanlassPlaceGeocoderTest`, `GrossanlassBusinessTimeEventsTest`. Ein Test meldet nur PHP-Deprecations aus `lexik/jwt-authentication-bundle`.
- Frontend: `useGaDispo.spec.ts`, `gaDispoMock.spec.ts`, `gaFahrauftragTasks.spec.ts`, `grossanlassEinsatzOrgBlocks.spec.ts`.
- Lücke: keine Browserprüfung der Disposition; kein Test für Fahrausweis-Upload und -Prüfung (`drive-proof`).

## Offen

- `UNKLAR` Welche Logistikrechte Logistikwart/Co-Logistikwart erhalten (Disposition, Fahrt frei, Scans).
- `UNKLAR` Organisationsphase: «Fahrt frei» setzt einen gepackten Pack voraus. Bis zur Ware 2027 lassen sich Touren planen und bestätigen, aber keine Fahrten freigeben; ob das für die Organisationsphase genügt, ist nicht bestätigt.
- `GEPLANT` Inbound-Fahrten, Leihfahrzeuge anderer Departments, LW/CLW-Rechte (siehe [Zielbild](#zielbild)).
- `UNKLAR` Veralteter Kopfkommentar in `useGaDispo.ts` (nur Dokumentation im Code, kein Verhaltensfehler).

- `ENTSCHIEDEN` (Entscheid Master, 2026-10-29) «Fahrzeug gesichert» bei Fahrten mit Material: Massgebend ist das **Fahrzeug der Tour**; es braucht eine Zusage oder Bestellung. Eine Materialfahrt ohne Tour kann ein Fahrzeug nicht sichern.
