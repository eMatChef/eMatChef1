# 04 Superadmin und Zugriff im Department

Stand 2026-12-20. Task nach dem Neuaufbau ([02](./02_Umsetzungsplan-Neuaufbau.md)), Issue #491: Der Superadmin darf im Department oder Grossanlass nicht mehr automatisch alles. Die offenen Fragen vom 2026-10-27 sind seit 2026-12-18 entschieden. Backend umgesetzt (Branch `feat/superadmin-department-membership`); offen ist die Oberfläche (Punkt 7).

## Zwei Rollenbilder

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Bild 1: Rechte **im** Department oder Grossanlass kommen allein aus der Mitgliedsrolle (`dep-*`/`ga-*`, [02_core/01](../02_core/01_Benutzer-Rollen-und-Zugriffspruefung.md)).
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Bild 2: Wer die Organisation, ein Department oder den Baum davon verwaltet (Adminrolle am Profil), hat dort **zusätzlich** nur Struktur- und Mitgliederrechte. Im Department kann er deshalb nicht alles, auch nicht, wenn er dort `l1` ist: er hat dann die Rechte von `l1` plus die Zusätze.
- `IMPLEMENTIERT` Orgchef und Suborgchef: In `Security/Permission/DepartmentPermissionMatrix` steht `admin` nur noch bei `department.manage`, `department.data_reset`, `groups.view_all`, `groups.manage_all`, `members.manage` und `join_requests.manage`. Reparaturvorlagen, Buchhaltung, Postfach, Fundsachen, Fotos, Infoscreens und Aktivitäten laufen nur über die Mitgliedschaft. `DepartmentPermissionChecker::can` addiert Mitgliedsrechte und Zusätze.

## Zielbild Superadmin

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Der Superadmin ist die oberste Stufe: In der Struktur kann er alles (wie Orgchef/Suborgchef, die er ersetzt).
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Will er im Department arbeiten, braucht er die **Freigabe** von `mw` oder `dc` dieses Departments oder Grossanlasses.
- `ENTSCHIEDEN` (Entscheid PO, 2026-12-18) Fehlen `mw` und `dc`, setzt der Superadmin einen ein (wie Orgchef/Suborgchef). Sich selbst eintragen darf ein Admin nur in diesem Fall und nur als `mw`/`dc`; sonst tragen ihn `mw`/`dc` ein.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Der Superadmin ist ein Flag am Profil (`ROLE_SUPERADMIN` in `profile.roles`), kein eigener Kontotyp. Er kann also zugleich Mitglied eines Departments sein.
- `ENTSCHIEDEN` (Entscheid PO, 2026-12-18) Die Freigabe ist eine **normale Mitgliedschaft**: `mw`/`dc` tragen den Superadmin mit einer Rolle ein; dann hat er dort die Rechte dieser Rolle, sonst nur die Zusätze der Struktur. Kein neuer Datensatz, keine Ablaufzeit, keine befristete Support-Freigabe. Das genügt auch für Support und gilt gleich für Orgchef und Suborgchef (sie sind die ersten Ansprechpartner).
- `ENTSCHIEDEN` (Entscheid PO, 2026-12-18) Der Superadmin darf **dauerhaft Mitglied** sein; er hat dann die Rechte seiner Rolle und zusätzlich seine Adminsachen (Struktur, Mitglieder), wie Orgchef/Suborgchef.
- `ENTSCHIEDEN` (Entscheid PO, 2026-12-18) Department-Reset (`department.data_reset`) gibt es nur in der Demo (`DemoEnvironmentGuard` bleibt). In Prod gibt es keinen Reset; dort archivieren Admins ein Department, löschen es nach einer Frist im Archiv oder führen es mit einem anderen zusammen (eigenes Thema).
- `ENTSCHIEDEN` (Entscheid PO, 2026-12-18) Mitgliederlisten, Gruppen und Helferpool blenden Superadmins nicht mehr aus; wer Mitglied ist, erscheint dort wie jedes Mitglied.
- `ENTSCHIEDEN` (Entscheid PO, 2026-12-18) Ohne Mitgliedschaft sieht der Superadmin (wie Orgchef/Suborgchef) im Department nur eine eingeschränkte **Verwaltungsansicht** (Struktur, Mitglieder), nicht das Department-Menü. Das Menü kommt aus den Backend-Rechten (Rollenmenü-Umbau).

## Ist (Stand Code 2026-12-20)

- `IMPLEMENTIERT` `DepartmentPermissionChecker::can` kennt keinen Superadmin-Zweig mehr: Superadmin, Orgchef und Suborgchef erhalten über `AdminCapabilityChecker::canAdministerDepartment` nur die Zusätze der Matrix (`adminScopeGrants`), alles andere aus der Mitgliedsrolle. `grantedFor`/`grantedForRole` (Sitzung, `permissions`) liefern dasselbe. Tests: `DepartmentPermissionCheckerTest` (`testSuperadminWithoutMembershipHasOnlyStructureAndMemberRights`, `testSuperadminAsMemberHasTheRoleRightsPlusStructure`, `testGrantedForSuperadminWithoutMembershipHasOnlyStructureAndMemberRights`).
- `IMPLEMENTIERT` Direkte Superadmin-Zulassungen für Arbeit im Department sind entfernt: `DepartmentSupplierShopController`, `DepartmentSupplierDeliveryController`, `DepartmentDisplayScreenService` (`canManageDepartment`, Liste der Infoscreens), `MaterialImportService` (Importrecht). Buchhaltungsdateien in `MediaFileAccessService::assertAccountingMwOrDc` nur über die Mitgliedschaft, auch für Orgchef/Suborgchef.
- `IMPLEMENTIERT` Superadmins sind normale Mitglieder: Die Sperren in `DepartmentController` (`addMember`, `updateMember`, `listMembers`, beide Verfügbare-Benutzer-Listen), `GrossanlassDepartmentCreateService`, `GroupController`, `GrossanlassGroupService`, `GrossanlassHelperService`, `GrossanlassHelperPoolService` und `GrossanlassHelperAccountSync` sind aufgehoben. Bestehen bleiben `updateMemberProfile` und `sendMemberPasswordReset` (403 für Superadmin-Konten).
- `IMPLEMENTIERT` Selbstfreigabe: `DepartmentController::selfGrantDenies` (in `addMember` und bei Rollenwechsel in `updateMember`). Ein Admin im Scope darf sich selbst nur `mw`/`dc` geben und nur, wenn das Department keinen `mw`/`dc` hat; ist er Mitglied, gilt für die eigene Rolle die normale Hierarchie. Test: `Integration/DepartmentSuperadminMembershipIntegrationTest`.
- `IMPLEMENTIERT` Department-Reset (`resetDb`) prüft den Superadmin nicht mehr direkt; es genügen `department.data_reset` bzw. `canAdministerDepartment` und `DemoEnvironmentGuard`.
- `IMPLEMENTIERT` Bleiben beim Superadmin, weil global oder Struktur: zentrale Vorlagen (`RepairTemplateController`, `TemplateController`, `TemplateImportExportService`), J&S-Flags am Material (`MaterialController`), `UserPickerScope`, `JoinRequestController`, Department-Liste, `DepartmentLifecycleController`, Führerausweis-Dateien (`MediaFileAccessService`), globale Verwaltung (`AdminCapabilityRegistry`).
- `IMPLEMENTIERT` Das Demo-Konto `superadmin` behält seine Mitgliedschaften (`u` in der Materialverwaltung, `lw` im Grossanlass Event), angelegt von den Seeds. `app:integrity:check` kennt keine Superadmin-Regel und ist davon nicht betroffen.

## Umsetzung (Issue #491)

1. `IMPLEMENTIERT` `DepartmentPermissionChecker::can`/`grantedFor` ohne Superadmin-Zweig.
2. `IMPLEMENTIERT` Direkte Superadmin-Zulassungen für Arbeit im Department entfernt (Liste oben).
3. `IMPLEMENTIERT` Globale und Struktur-Stellen bleiben beim Superadmin (Liste oben).
4. `IMPLEMENTIERT` Sperren gegen Superadmin als Mitglied aufgehoben; Profil und Passwort-Reset eines Superadmins durch `mw`/`dc` bleiben gesperrt.
5. `IMPLEMENTIERT` Selbstfreigabe gesperrt (`selfGrantDenies`).
6. `IMPLEMENTIERT` Department-Reset ohne eigene Superadmin-Abfrage.
7. `GEPLANT` Oberfläche: Verwaltungsansicht ohne Mitgliedschaft (Struktur, Mitglieder); Menü und Ausblendungen im Frontend (`SidebarNavigation`, `useDepartmentSettingsManagerAccess`, `departmentMemberRoles`, `adminContext`) aus den Backend-Rechten, über den Rollenmenü-Umbau (`feat/menue-aus-rechten`). Bis dahin zeigt das Frontend dem Superadmin Menüpunkte, die das Backend mit 403 beantwortet.
8. `IMPLEMENTIERT` Seeds unverändert; Tests siehe oben.
