# 01 Grundstruktur und Berechtigungen

Grossanlass-Department anlegen, einrichten und freigeben; Ressort-Baum; Rollen und deren Durchsetzung. Mandantenmodell allgemein: [01/04](../01_architecture/04_Mandantenstruktur.md), Rollen allgemein: [01/07](../01_architecture/07_Sicherheit-und-Berechtigungen.md).

## Zielbild

- `IMPLEMENTIERT` (Konzept `docs/grossanlass/README.md` §1) Ein Grossanlass ist ein eigenes Department (`department.is_grossanlass`), kein Event einer Abteilung. Er bündelt Ressorts, Planung, Beschaffung, Helfer und Logistik eines Anlasses; Pfadi-Abteilungen nehmen als Gast-Departments teil.
- `IMPLEMENTIERT` (Konzept `docs/grossanlass/README.md` §2.1) Anlegen nur mit Verwaltungsrecht der Organisation (`GrossanlassDepartmentCreateService` mit `AdminCapabilityChecker`), Betrieb durch die GA-Rollen, Gast-Departments nehmen Einladungen an.
- `IMPLEMENTIERT` (Konzept `docs/grossanlass/README.md` §2.7) Ein neuer Grossanlass ist bis zur Freigabe der Ersteinrichtung gesperrt; danach gilt die rollenabhängige Navigation.
- `ENTSCHIEDEN` (frühere Festlegung, `docs/grossanlass/README.md` §7.2) Keine Rücknahme der Gast-Freigabe in v1.
- `GEPLANT` (Konzept `docs/grossanlass/README.md` §0.7, nicht bestätigt) E-Mail/Push an Gast-Departments zusätzlich zur Inbox-Einladung; Rücknahme der Freigabe in einer späteren Version.

## Ist

### Anlegen, Einrichtung, Freigabe

- `IMPLEMENTIERT` Anlegen über `DepartmentController` → `Service/Grossanlass/GrossanlassDepartmentCreateService.php`; Pflicht: Name, Organisation, `planned_event_start`; Rechteprüfung über `AdminCapabilityChecker`.
- `IMPLEMENTIERT` Einrichtungsstand an `department_grossanlass_config` (`setup_released_at`, `setup_released_by_user_id`), getrennt von `status` (draft/published = Gast-Einladung). Bestehende Anlässe wurden per `migrations/Version20261011100000.php` als freigegeben markiert.
- `IMPLEMENTIERT` Pflichtbereiche in `GrossanlassSetupService::steps()`: Stammdaten (Name, Ort, GA-Typ, Ende ≥ Beginn), Ressorts (mind. eines, jedes mit `leader`), Mitglieder (mind. eine Rolle `mw` und eine `dc`). Freigabe `POST …/grossanlass/setup/release` nur `mw`/`dc` (`GrossanlassAccessRoles::canReleaseSetup`), Einrichten `mw`/`cmw`/`dc`.
- `IMPLEMENTIERT` Serverseitige Sperre vor der Freigabe: `EventSubscriber/GrossanlassSetupGateSubscriber.php` antwortet auf GA-Endpunkte mit 403 `grossanlass_setup_pending`; Ausnahmen Setup, Stammdaten, Gruppen, Gruppenmitglieder; Schreibzugriffe auf `/settings…` ebenfalls gesperrt; Admins mit `canAdministerDepartment` sind ausgenommen.
- `IMPLEMENTIERT` Gast-Einladung `POST …/grossanlass/publish` verlangt freigegebene Einrichtung und gesetzten Anlass-Zeitraum (`GrossanlassPlanungService`, Zeilen um 306–311).
- `IMPLEMENTIERT` Frontend: `GrossanlassSetupPanel`, gesperrte Navigation (`SidebarNavigation.vue`), Router-Weiche `isGrossanlassSetupAllowedPath`, Tour `ga-setup` (`config/onboardingTours.ts`) — nur Navigationshilfe, die Sperre erzwingt der Server.

### Ressort-Baum

- `IMPLEMENTIERT` Ressorts sind `Group` im GA-Department mit `parent_id` und `grossanlass_kind` (`ressort`, `bereich` = UI «Unterressort», `teilbereich` = UI «Bauprojekt»); max. 10 Ebenen (`GrossanlassGroupService::MAX_DEPTH`).
- `IMPLEMENTIERT` Teilen von Knoten zwischen Ressorts mit Regeln in `GrossanlassGroupShareRules` (nicht mit sich selbst, Ziel kein Bauprojekt, keine Zyklen im Baum).
- `IMPLEMENTIERT` API `…/grossanlass/groups` (Liste, Anlegen, Ändern, Löschen, Teilen, Mitglieder) in `GrossanlassGroupController`; Rechte über `GrossanlassAccessService::canCreateRootRessort`, `canCreateChildGroup`, `canEditGroup`, `canDeleteGroup`, `canManageGroupMembers`, `canShareGroup`.

### Rollen

`ENTSCHIEDEN` (Entscheid PO, 2026-10-25) Die folgenden Rechte sind der Entwicklungsstand und teilweise bewusst weitreichend; die produktiven GA-Fachrechte werden je Funktion festgelegt. Rollenarchitektur und Abweichungen: [02_core/01](../02_core/01_Benutzer-Rollen-und-Zugriffspruefung.md#rollenarchitektur-zielbild-entscheid-po-2026-10-25).

Rollen stehen an `membership.role` des GA-Departments (Katalog `Service/MembershipRoleCatalog.php::GROSSANLASS`, Enum `Enum/DepartmentRole.php`); Regeln in `Service/Grossanlass/GrossanlassAccessRoles.php`.

| Rolle | UI-Name (`locales/de.json`) | Rechte im Code (Auszug) |
| --- | --- | --- |
| `mw` | Materialchef | Einrichten, Freigeben, Planung, Beschaffung, Postfach/Versand, Gmail, Disposition (`canReleaseTrip`), Ausgabe, Helferpool (abschaltbar) |
| `cmw` | Co-Materialchef | wie `mw` ohne Freigabe, ohne Mailentwürfe/-versand und Gmail-Verbindung |
| `dc` | Dep.chef (im GA «OK-Leitung») | Einrichten, Freigeben, Anlass-Übersicht, Struktur, Einsatz genehmigen, Helferpool (abschaltbar); **keine** Planung (`canManagePlanung` liefert für `dc` explizit `false`) |
| `bl` | Bereichsleitung | eingeschränkt auf zugewiesene Ressort-Zweige (`isBereichsleitung`, `isInAssignedBranch`) |
| `hv`, `subhv` | GA-HV, GA-SUBHV | Helferpool und Einsatzplanung |
| `komm`, `spon` | Kommunikation, Sponsoring | Postfach bearbeiten |
| `lw`, `clw` | Logistikwart, Co-Logistikwart | **keine** eigenen GA-Rechte im Code |
| `u`, `h` | Mitglied, Helfer | sehen operative Arbeit erst nach Freigabe (`seesOnlyReleasedWork`) |

### Festgelegte Rechte: Mitgliederverwaltung (Zielbild)

Rollenkürzel gemäss Zielkatalog ([02_core/01](../02_core/01_Benutzer-Rollen-und-Zugriffspruefung.md#rollenkatalog-zielbild-entscheid-po-2026-10-25)). Recht `members.manage` im GA; noch nicht umgesetzt.

| Wer | darf aufnehmen, Rolle ändern, entfernen mit Rolle | Herkunft |
| --- | --- | --- |
| Admin im Scope (`org`/`sub`, Baum bzw. Organisation des GA), Superadmin | alle, inkl. `ga-mw` | `ENTSCHIEDEN` (Entscheid PO, 2026-10-25) |
| `ga-dc` (OK-Leitung, auch «ga-ok» genannt) | alle, inkl. `ga-mw`, `ga-cmw`, `ga-dc`, `ga-bl` | `ENTSCHIEDEN` (Entscheid PO, 2026-10-25) |
| `ga-mw` | alle, inkl. `ga-mw` | `ENTSCHIEDEN` (Entscheid PO, 2026-10-25) |
| `ga-cmw` | alle ausser `ga-mw` und `ga-dc` (eigene Rolle `ga-cmw` darf vergeben werden) | `ENTSCHIEDEN` (Entscheid PO, 2026-10-25) |
| `ga-bl` | `ga-u`, `ga-b` im eigenen Ressort-Zweig | `ENTSCHIEDEN` (Entscheid PO, 2026-10-25) |
| `ga-hv`, `ga-subhv` | `ga-h` | `ENTSCHIEDEN` (Entscheid PO, 2026-10-25) |
| `ga-komm`, `ga-spon`, `ga-lw`, `ga-clw`, `ga-u`, `ga-b`, `ga-h` | keine Mitgliederverwaltung | Vorschlag, ohne Widerspruch; ausdrückliche Bestätigung offen |

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-25) Mehrere `ga-mw` je Grossanlass sind erlaubt (keine Begrenzung auf einen Materialchef).
- `GEPLANT` (Idee PO, 2026-10-25, nicht im ersten Umfang) Im Adminbereich konfigurieren, welche Rolle welches Recht hat.

- `IMPLEMENTIERT` Abweichungen heute: `bl` darf keine Rollen vergeben; `mw`/`cmw`/`dc` dürfen alle Rollen ausser `mw` vergeben; `hv`, `subhv`, `komm`, `spon`, `lw`, `clw` dürfen `u`/`h` vergeben (`MembershipRoleCatalog::canAssign`); höchstens ein `mw` je Grossanlass (`DepartmentController::addMember`, 409 «Dieser Grossanlass hat bereits einen Materialchef»).
- Abweichung zum Zielbild zusätzlich: Begrenzung auf einen `mw` im Code entfällt mit der Umsetzung.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-25) Schutz vor Aussperrung: Der letzte `ga-mw` und die letzte `ga-dc` eines Grossanlasses können durch GA-Rollen weder entfernt noch herabgestuft werden; Admin im Scope und Superadmin können jederzeit eingreifen. Passt zur Ersteinrichtung, die mindestens je einen `mw` und `dc` verlangt (`GrossanlassSetupService`). Im Code heute nicht vorhanden.

### Durchsetzung

- `IMPLEMENTIERT` Zweistufiges Muster: Controller prüfen GA-Department und Mitgliedschaft (`GroupAccessService::userHasDepartmentMembership`, meist in einer privaten `handle()`/`requireMember()`-Methode, z. B. `GrossanlassLogisticsController.php:400-415`); Rollenregeln prüfen die Services über `GrossanlassAccessService` (in 36 Dateien verwendet).
- `IMPLEMENTIERT` Stichprobe ohne Befund: `GrossanlassGroupController` (Rollen je Aktion), `GrossanlassSetupService::release`, `GrossanlassDispatchService::assertCanManage`, `GrossanlassUserCardController` (Mitgliedschaft + Service).

## Tests

Am 2026-10-25 ausgeführt (Backend gegen Test-DB `val_proc_test`, vorher auf aktuellen Migrationsstand gebracht; Frontend mit Vitest):

- Backend grün: `tests/Service/Grossanlass/GrossanlassAccessRolesTest.php`, `GrossanlassGroupShareRulesTest.php`, `tests/Integration/GrossanlassSetupIntegrationTest.php` (Pflichtbereiche, getrennte Einrichten-/Freigabe-Rechte, Sperre vor Freigabe, migrierte Anlässe offen, Gast-Einladung nur nach Freigabe).
- Frontend grün: `grossanlassAccess.bereich.spec.ts`, `grossanlassSetupRoutes.spec.ts`, `gaSetupTexts.spec.ts`, `grossanlassEinstellungenTabs.spec.ts`.
- Lücke: kein Integrationstest für die Gruppen-API (Rollen pro Aktion, fremdes Department im Pfad), kein Test, der systematisch alle GA-Controller auf Mitgliedschaftsprüfung abdeckt.

## Offen

- `UNKLAR` Ob **jede** schreibende GA-Aktion zusätzlich zur Mitgliedschaft die passende Rolle prüft; belegt sind nur Stichproben. Prüfung aller 21 GA-Controller ist Produktionsblocker (siehe 12).
- `GEPLANT` (Konzept `docs/grossanlass/rollen-postfach-fahrten.md` §3.5a «Rechte folgen», nicht bestätigt) Eigene Logistikrechte für Logistikwart/Co-Logistikwart (`lw`/`clw`); heute nur Rolle, Anzeige und Vergabe.
- `UNKLAR` Fachlich: Welche Rechte genau (Disposition, Fahrt freigeben, Wareneingang)? Im Code darf nur `mw`/`cmw` disponieren.
- `UNKLAR` Fachlich: Soll `dc` (OK-Leitung) Planung bearbeiten dürfen? Heute bewusst ausgeschlossen (`canManagePlanung`), Herkunft der Entscheidung nicht dokumentiert.
- `UNKLAR` Weitere allgemeine Department-Endpunkte (Kalenderperioden, Druck, Benutzerkarten) unterliegen nicht der Einrichtungssperre (`docs/grossanlass/README.md` §2.7 «OFFEN»).
- `GEPLANT` (nicht bestätigt) Rücknahme der Gast-Freigabe; Benachrichtigung der Gast-Departments per E-Mail/Push.
