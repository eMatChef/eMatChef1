# 04 Helferpool und Einsatzplanung

Helfer, Verfügbarkeiten, Personalbedarf aus Aufgaben, Zuteilung, Deckung und externe Helferquellen. Bedarf entsteht an Aufgaben und Aufträgen: [03](./03_Aufgaben-Auftraege-Bauprojekt.md). Fahrer und Fahrfreigabe: [08](./08_Transporte-und-Disposition.md).

## Zielbild

- `IMPLEMENTIERT` (Konzept `docs/grossanlass/bauprojekt-ort-helfer.md` §3.1d) Eine Datenquelle für Personalbedarf (`department_grossanlass_staffing_need`), immer an eine Aufgabe gebunden; Bedarf am Auftrag selbst hängt an der Standardaufgabe «Allgemein».
- `IMPLEMENTIERT` (Konzept §3.1d) Helfer gehören zum GA-Department, brauchen kein Login, werden archiviert statt gelöscht. Deckung wird immer aus den Zuteilungen berechnet, nie gespeichert.
- `IMPLEMENTIERT` (Konzept §3.1d) Zuteilungen sind ganz oder teilweise im Bedarfsfenster möglich; Konflikte werden gemeldet, Ausnahmen bleiben mit Begründung möglich (bewusst kein DB-Exclusion-Constraint).
- `ENTSCHIEDEN` (frühere Festlegung, `bauprojekt-ort-helfer.md` §9) Externe Helferpools werden über frei konfigurierbare JSON-Zuordnungen eingelesen, ohne fest verdrahtetes Fremdformat («Keine erfundene Schnittstelle»).
- `GEPLANT` (Hinweis PO, 2026-10-25; im Repository nicht dokumentiert) Helfer ohne Login: persönlicher Helferlink, einmaliger Bestätigungscode, Gerät 45 Tage merken, Verfügbarkeit selbst erfassen, persönliche Einsätze ansehen. Siehe [Offen](#offen).
- `GEPLANT` (Konzept `docs/grossanlass/rollen-postfach-fahrten.md` §12, nicht bestätigt) Schichtplanung und Volunteer-Dispatch; kein Umsetzungstermin ohne Entscheid PO.

## Fachlicher Ablauf

### Beteiligte

| Beteiligte | Rolle im Ablauf | Beleg |
| --- | --- | --- |
| GA-HV, GA-SUBHV (`hv`, `subhv`) | pflegen Helferpool, Verfügbarkeiten, Zuteilungen, Ausnahmen | `GrossanlassAccessRoles::canManageStaffing` |
| Materialchef (`mw`), OK-Leitung (`dc`) | wie HV, solange im Anlass nicht abgeschaltet | `staffing_mw_allowed`, `staffing_ok_allowed`; Schalter in `GrossanlassPlanungStammdatenView.vue` |
| Co-Materialchef (`cmw`) | sieht die Personalbedarfs-Übersicht | `canSeeStaffingOverview` |
| Wer den Auftrag bearbeiten darf (Ressort-/Bauprojektleitung, Materialchef) | erfasst Personalbedarf an den Aufgaben | `GrossanlassBauprojektService::createStaffingNeed` → `assertCanEdit` |
| Helfer mit Benutzerkonto (`u`/`h`) | sieht zugeteilte, freigegebene Arbeit | `seesOnlyReleasedWork`, `GET …/uebersicht/meine-einsaetze` |
| Helfer ohne Konto | wird erfasst und zugeteilt, hat heute keinen eigenen Zugang | siehe [Offen](#offen) |

### Ablauf

1. **Auslöser:** Eine Aufgabe oder ein Auftrag braucht Personen in einem Zeitfenster ([03](./03_Aufgaben-Auftraege-Bauprojekt.md)).
2. **Helfer in den Pool:** manuell, automatisch aus GA-Konten mit Helferrolle (`GrossanlassHelperAccountSync`) oder per manuellem Abruf aus einer externen Quelle.
3. **Verfügbarkeiten** werden je Helfer erfasst (heute nur durch Berechtigte des Helferpools).
4. **Bedarf** wird an der Aufgabe erfasst: Funktion, Anzahl, Zeitfenster.
5. **Zuteilung** ganz oder teilweise; Konflikte sperren oder werden mit Begründung übersteuert.
6. **Deckung und Lücken** werden laufend berechnet; Auftragskarten in [03](./03_Aufgaben-Auftraege-Bauprojekt.md) zeigen die Besetzung.
7. **Ausführung:** Nach Freigabe der Arbeit sieht ein Helfer mit Konto seinen Einsatz; Helferauftrag-Druck und Ort-Scan siehe [03](./03_Aufgaben-Auftraege-Bauprojekt.md).

**Ergebnisse:** Zuteilungen mit Protokoll (`DepartmentGrossanlassStaffingLog`), Deckungsgrad je Bedarf, Konfliktliste.

**Übergaben:** aus 03 (Bedarf, Freigabe der Arbeit) → zurück an 03 (Besetzung auf Auftragskarten). Kein Übergang zu Transporten: Chauffeure kommen nicht aus dem Helferpool ([08](./08_Transporte-und-Disposition.md)).

### Begriffe getrennt halten

| Begriff | Bedeutung | Speicherort |
| --- | --- | --- |
| Helfer im Pool | Person, die eingeplant werden kann; mit oder ohne Konto, ggf. aus externer Quelle | `department_grossanlass_helper` |
| Benutzerkonto | Login in eMatChef mit Mitgliedschaft im GA-Department | `user`, `membership` (optional über Verknüpfung am Helfer) |
| Fahrberechtigung | Fahrausweise im Profil plus Freigabe auf der Benutzerkarte des Anlasses | `department_grossanlass_user_card` (`may_drive`, `drive_verified`, Klassen), `GrossanlassUserCardService::assertMayDrive` |
| Definitive Zuteilung | Helfer ist einem konkreten Personalbedarf in einem Zeitfenster zugeteilt | `department_grossanlass_staffing_assignment` |

## Fachliche Regeln

- `IMPLEMENTIERT` (Konzept §3.1d) Bedarf gehört immer zu einer Aufgabe; Bedarf am Auftrag selbst über die Standardaufgabe «Allgemein». Ein Bedarf mit Zuteilungen ist nicht löschbar (`GrossanlassStaffingNeedService::delete`).
- `IMPLEMENTIERT` (Konzept §3.1d) Helfer werden archiviert, nicht gelöscht.
- `IMPLEMENTIERT` (Konzept §3.1d) Deckung wird berechnet, nie gespeichert.
- `IMPLEMENTIERT` Sonderfälle der Zuteilung: keine passende Verfügbarkeit = harte Sperre (409 `no_availability`); ausserhalb des Bedarfsfensters oder Überbuchung = übersteuerbar mit Begründung; Bedarf ohne Zeitfenster ist nicht zuteilbar; verschobene/stornierte externe Buchung setzt die Zuteilung auf `conflict`, sie zählt dann nicht zur Deckung.
- `IMPLEMENTIERT` Pool-Eintrag, Benutzerkonto, Fahrberechtigung und Zuteilung sind getrennte Datensätze; ein Pool-Eintrag erzeugt weder ein Konto noch eine Fahrberechtigung. Chauffeur einer Tour ist immer ein Benutzer (`chauffeur_user_id`) mit gültiger Fahrberechtigung.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-25) Ein Helfer ist nicht automatisch Chauffeur, nur weil er im Pool erfasst ist.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-25) Schichtplanung und Volunteer-Dispatch sind spätere Erweiterungen ohne Termin.
- `ENTSCHIEDEN` (frühere Festlegung, `bauprojekt-ort-helfer.md` §9 «Bewusst nicht») Keine Rückschreibung in externe Quellen, keine Änderung externer Schichten, kein mehrseitiger Abruf, kein automatischer Zeitplan, kein Zusammenführen von Helfern über den Namen.
- `ENTSCHIEDEN` (frühere Festlegung, `docs/grossanlass/README.md` §0.1 «Nicht in V1») Nicht in V1: Berufe/Qualifikationen als Pflicht, automatische Vorschläge, QR-Anwesenheit, Helferlinks, Teams. Hinweis: «Fremdbelegung/externe APIs» und «Import» aus derselben Liste sind inzwischen umgesetzt (externe Quellen).

## Entscheide (Phase 3: Organisation)

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-26) Der Helferpool soll bis 2026-11-08 funktionieren, «nicht bis ins Detail, aber recht gut».
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-26) Verfügbarkeit erfassen der `hv` und der Helfer **selbst**; zusätzlich eine **API** zur Anbindung anderer Tools. `IMPLEMENTIERT` (2026-10-29, Selbsterfassung): Ein mit seinem Konto verknüpfter Helfer erfasst, ändert und löscht seine Verfügbarkeitsfenster selbst (`GET …/my-helper`, bestehende `…/helpers/{id}/availability` und `…/helper-availability/{id}` mit Eigenprüfung in `GrossanlassHelperPoolService::assertCanManageOrSelf`); Oberfläche unter «Meine Einsätze». Fremde Helfer bleiben gesperrt. Die API für andere Tools ist die bestehende Schnittstelle plus die externen JSON-Quellen; `IMPLEMENTIERT` (2026-10-29): Zugriffsschlüssel je Anlass für Fremdtools (`GrossanlassApiKeyService`, `department_grossanlass_api_key`): Verwalten unter «API-Daten» im Helferpool (`GET/POST/DELETE …/api-keys`, nur Helferpool-Verwaltung), Nutzung mit Kopfzeile `X-Api-Key` unter `/api/public/ga-api/helpers`, `…/helpers/{id}/availability`, `…/availability/{id}`; der Schlüssel darf nur die Verfügbarkeit der Helfer dieses Anlasses lesen und erfassen, Klartext einmalig, gespeichert als Hash, widerrufbar, 120 Anfragen pro Minute je IP.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-26) Helfer ohne Login: Einmalzugang per E-Mail; die frühere Idee (persönlicher Helferlink, Bestätigungscode, Gerät 45 Tage merken) bleibt gültig und wird damit ergänzt, nicht ersetzt. `IMPLEMENTIERT` (2026-10-29): `POST/DELETE …/helpers/{id}/access` (senden/widerrufen, `GrossanlassHelperAccessService`, nur Helferpool-Verwaltung), öffentliche Seite `/helfer/{token}` und `GET/POST/DELETE /api/public/ga-helper/{token}[/availability]`; Token nur als SHA-256-Hash (`department_grossanlass_helper_access`), 24 Stunden, mehrfach nutzbar, Ratenbegrenzung 30/min je IP, ungültig/abgelaufen/widerrufen ergibt dieselbe 404; Mail ohne eigene Vorlage (deutsch und englisch in einem Text). Bestätigungscode, «Gerät 45 Tage merken» und der Übergang in ein Konto entfallen bzw. sind nicht Teil dieser Version (Entscheid PO, 2026-10-29, siehe unten); noch offen ist nur eine eigene Mailvorlage mit allen Sprachen. Einzelheiten (`ENTSCHIEDEN` (Entscheid PO, 2026-10-29)): Der Link kommt per Mail, ist **24 Stunden** gültig und in dieser Zeit mehrfach nutzbar, zeigt nur die **eigenen Einsätze und Aufgaben** und kann später in ein Konto übergehen.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-29) **Einmalzugang endgültig (Variante a):** Link per Mail, **24 Stunden gültig**, in dieser Zeit mehrfach nutzbar. Der **Bestätigungscode** und **«Gerät 45 Tage merken»** entfallen (sie würden den Zugang verlängern); ein späterer Übergang in ein Konto bleibt eine Möglichkeit (Variante c) und ist nicht Teil dieser Version.

## Ist

### Helfer und Verfügbarkeit

- `IMPLEMENTIERT` Helfer anlegen, ändern, archivieren, wiederherstellen; Profil mit Fähigkeiten (Skill-Katalog je Department) und Verknüpfung zu Benutzerkonten (`GrossanlassStaffingController`: `…/helpers`, `…/helper-skills`, `…/helper-linkable-users`; `GrossanlassHelperPoolService`).
- `IMPLEMENTIERT` Verfügbarkeiten je Helfer (`…/helpers/{id}/availability`, `…/helper-availability/{id}`); Schreiben nur mit `canManageStaffing` (`GrossanlassHelperPoolService`).
- `IMPLEMENTIERT` Konten mit Helferrolle (`h` oder `membership.is_helper`) werden mit dem Pool abgeglichen (`GrossanlassHelperAccountSync`).
- Helfer ohne Login (Stand Code 2026-10-25): persönlicher Helferlink, Bestätigungscode, Gerätemerkung 45 Tage, Selbsterfassung der Verfügbarkeit und eigene Einsatzansicht für Personen ohne Konto sind **nicht implementiert**. Vorhanden ist nur die Gerätemerkung für Benutzerkonten nach MFA (`Service/Auth/TrustedDevicePolicy.php`: 90 Tage, Admins 30 Tage), die nicht für Pool-Helfer gilt.

### Bedarf, Zuteilung, Deckung

- `IMPLEMENTIERT` Personalbedarf je Aufgabe mit Funktion (`label`), Anzahl und Zeitfenster `[starts_at, ends_at)` (`…/groups/{id}/staffing-needs`, `GrossanlassStaffingNeedService`).
- `IMPLEMENTIERT` Zuteilen, ändern, stornieren (`…/staffing/assignments`, `GrossanlassStaffingAssignmentService`), jeder Schreibweg in einer Transaktion mit Sperre auf dem Helfer. Konfliktcodes u. a. `no_availability` (409, nicht überschreibbar), `outside_need_window`, `overbooked`, Überschreiben mit `override_reason`.
- `IMPLEMENTIERT` Übersicht, Zeitplan, Konfliktliste, Bedarfsdetail (`…/staffing/overview|schedule|conflicts|needs/{id}`); Deckung (`GrossanlassStaffingCoverageService`, `GrossanlassStaffingTime`).
- `IMPLEMENTIERT` Rechte: `hv`/`subhv` immer; `mw` und `dc` standardmässig, je einzeln abschaltbar (`department_grossanlass_config` `staffing_mw_allowed` / `staffing_ok_allowed`, `GrossanlassAccessService::canManageStaffing`). Übersicht zusätzlich `cmw` (`canSeeStaffingOverview`). Abweichung: `docs/grossanlass/README.md` §0.1 beschreibt Verwaltung nur durch `hv`/`subhv`; massgeblich ist der Code (und `bauprojekt-ort-helfer.md` §3.1d).
- `IMPLEMENTIERT` Frontend: `views/grossanlass/helferpool/` (Verzeichnis, Drawer, Formular, Bedarfspanel, Zeitleiste, Zuteilungsdialog), echte API `api/grossanlassStaffing.ts`.

### Externe Helferquellen

- `IMPLEMENTIERT` `GrossanlassExternalSourceController` (`…/external-sources`), `GrossanlassExternalSourceService`, `GrossanlassExternalSyncService`, `GrossanlassExternalHttpFetcher` (nur https, keine Weiterleitungen, keine privaten Netze, 5 MB / 30 s), Schlüssel verschlüsselt (`secret_enc`). Verschobene/stornierte Buchungen setzen betroffene Zuteilungen auf `conflict`. Vorschau als zurückgerollte Transaktion.
- `IMPLEMENTIERT` Frontend: Reiter «API-Daten» im Helferpool (`helferpool/GrossanlassApiDataPanel.vue`, `gaExternalJson.ts`).

## Tests

Am 2026-10-25 ausgeführt, grün:

- Backend: `tests/Integration/GrossanlassStaffingApiTest.php` (Rollen serverseitig, MW-/OK-Schalter unabhängig, Helfer- und Verfügbarkeits-CRUD, Profil/Skills, Kontoverknüpfung, Isolation je Department), `GrossanlassStaffingIntegrationTest`, `GrossanlassStaffingTimeTest`, `GrossanlassHelperNeedTest`, `GrossanlassQuarterHourTest`, `GrossanlassExternalSyncIntegrationTest`, `GrossanlassExternalMappingTest`, `GrossanlassExternalHttpFetcherTest`.
- Frontend: `grossanlassStaffing.spec.ts`, `grossanlassAccessStaffing.spec.ts`, `grossanlassHelperDemand.spec.ts`, `gaHelferUi.spec.ts`, `gaExternalJson.spec.ts`.
- Lücke: keine Browser-/E2E-Prüfung des Helferpools; gleichzeitige Zuteilungen (Sperre) nur indirekt über Integrationstests abgedeckt.

## Offen

- `UNKLAR` Konzept «Helfer ohne Login» liegt nicht im Repository. Für die Dokumentation fehlen: Quelle/Text des Konzepts, Ablauf der Linkzustellung (wer verschickt, über welchen Kanal), Gültigkeit und Widerruf des Links, Umfang der Selbsterfassung (nur Verfügbarkeit oder auch Profil), was der Helfer von seinen Einsätzen sieht, und ob es vor dem Anlass 2027 gebraucht wird.
- `UNKLAR` Ob und wie Helfer ohne reguläres Benutzerkonto als Chauffeur eingesetzt werden können (Entscheid PO 2026-10-25: fachlich zu klären).
- `UNKLAR` Bestätigung der umgesetzten Konzeptregeln (Bedarf nur an Aufgaben, Archivieren statt Löschen, berechnete Deckung) als Entscheid PO.
- `UNKLAR` Automatischer Abruf externer Quellen ist bewusst nicht gebaut (§9); ob für den Betrieb ein manueller Abruf genügt, ist nicht bestätigt.
- `GEPLANT` Schichtplanung und Volunteer-Dispatch (ohne Termin).

- `ENTSCHIEDEN` (Entscheid Master, 2026-10-29) A15: Einmalzugang für Helfer (Token nur als Hash, Ratenbegrenzung, Widerruf, eigene Mailvorlage und öffentliche Seite) als eigene Aufgabe mit Sicherheitsprüfung, **zuerst**; danach Zugriffsschlüssel je Anlass für Fremdtools mit Recht nur auf die Verfügbarkeit.
