# 04 Superadmin und Zugriff im Department

Stand 2026-12-18. Offener Task nach dem Neuaufbau ([02](./02_Umsetzungsplan-Neuaufbau.md)): Der Superadmin soll im Department oder Grossanlass nicht mehr automatisch alles dürfen. Die offenen Fragen vom 2026-10-27 sind seit 2026-12-18 entschieden. Umgesetzt ist davon nur die Matrix für Orgchef und Suborgchef; der Rest ist `GEPLANT` und wird erst nach Freigabe des Issues gebaut.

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

## Ist (Stand Code 2026-10-27)

- `IMPLEMENTIERT` `DepartmentPermissionChecker::can` lässt den Superadmin überall zu, ohne Mitgliedschaft und ohne Matrix (Test `testSuperadminMayDoEverythingWithoutMembership`). `AdminCapabilityChecker` liefert für den Superadmin an elf Stellen sofort `true`, darunter `canAdministerDepartment`/`canAccessDepartment`.
- `IMPLEMENTIERT` Der Superadmin kann nicht als Mitglied eingetragen werden: `DepartmentController::addMember` (Zeile 877, «Superadmin-Konten sind keiner Abteilung zuordenbar») und `GrossanlassDepartmentCreateService` lehnen es ab. Weitere Stellen, die ihn aus Listen und Gruppen ausschliessen (`hasSuperAdminProfile()`): `DepartmentController` (Member-Listen, Profil, Passwort-Reset, Verfügbare Benutzer), `GroupController` (4), `GrossanlassGroupService` (3), `GrossanlassHelperService`, `GrossanlassHelperPoolService`, `GrossanlassHelperAccountSync`.
- `IMPLEMENTIERT` Der Superadmin wird ausserhalb der Prüfstelle direkt zugelassen: `MediaFileAccessService`, `UserPickerScope`, `DepartmentDisplayScreenService` (2), `DepartmentSupplierShopController`, `DepartmentSupplierDeliveryController`, `RepairTemplateController`, `TemplateController`, `MaterialController` (2), `TemplateImportExportService` und `MaterialImportService` (je eine Rollenabfrage), `JoinRequestController` (Beitrittsverwaltung, Struktur).
- `IMPLEMENTIERT` Das Demo-Konto `superadmin` hat Mitgliedschaften (`u` in der Materialverwaltung, `lw` im Grossanlass Event), angelegt von den Seeds und nicht über die API.
- `IMPLEMENTIERT` Globale Verwaltung ausserhalb von Departments bleibt beim Superadmin: Druckkatalog, Mail-Administration, Seiten, Integrationen, Lieferanten-Prüfung, Jobs, Benutzerverwaltung (`AdminCapabilityRegistry`).

## Umsetzung (Issue, nicht freigegeben)

1. `GEPLANT` `DepartmentPermissionChecker::can`: Zweig `isSuperAdmin` entfernen; der Superadmin erhält über `canAdministerDepartment` dieselben Zusätze wie Orgchef/Suborgchef (`adminScopeGrants`) und sonst die Rechte seiner Mitgliedsrolle. Test `testSuperadminMayDoEverythingWithoutMembership` ersetzen. `AdminCapabilityChecker::canAdministerDepartment`/`canAccessDepartment` bleiben (Struktur).
2. `GEPLANT` Direkte Superadmin-Zulassungen für Arbeit im Department entfernen, damit die Mitgliedschaft zählt: `DepartmentSupplierShopController`, `DepartmentSupplierDeliveryController`, `DepartmentDisplayScreenService` (2), `MaterialImportService::assertCanImport`. Buchhaltungsdateien in `MediaFileAccessService` nur über die Mitgliedschaft (heute lässt `canAdministerDepartment` auch Orgchef/Suborgchef zu).
3. `GEPLANT` Bleiben beim Superadmin, weil global oder Struktur: zentrale Vorlagen (`RepairTemplateController`, `TemplateController`, `TemplateImportExportService`), J&S-Flags am Material (`MaterialController`), `UserPickerScope`, `JoinRequestController`, Department-Liste, `DepartmentLifecycleController`, Führerausweis-Dateien (`MediaFileAccessService`).
4. `GEPLANT` Sperren gegen Superadmin als Mitglied aufheben: `DepartmentController` (`addMember`, `updateMember`, `listMembers`, beide Verfügbare-Benutzer-Listen), `GrossanlassDepartmentCreateService`, `GroupController` (4), `GrossanlassGroupService` (3), `GrossanlassHelperService`, `GrossanlassHelperPoolService`, `GrossanlassHelperAccountSync`. **Nicht** aufheben: Profil bearbeiten und Passwort-Reset eines Superadmins durch `mw`/`dc` (`updateMemberProfile`, `sendMemberPasswordReset`), sonst könnte ein Department-Mitglied das Superadmin-Konto übernehmen.
5. `GEPLANT` Selbstfreigabe sperren (`addMember`, `updateMember`): Ein Admin im Scope (Superadmin, Orgchef, Suborgchef) darf sich selbst nur als `mw`/`dc` eintragen und nur, wenn das Department keinen `mw`/`dc` hat; als Mitglied gilt für die eigene Rolle die normale Hierarchie.
6. `GEPLANT` Department-Reset: `resetDb` prüft den Superadmin heute zusätzlich direkt (`isGranted`); das entfällt, `canAdministerDepartment` und `DemoEnvironmentGuard` genügen.
7. `GEPLANT` Oberfläche: Verwaltungsansicht ohne Mitgliedschaft (Struktur, Mitglieder); Menü und Ausblendungen im Frontend (`SidebarNavigation`, `useDepartmentSettingsManagerAccess`, `departmentMemberRoles`, `adminContext`) aus den Backend-Rechten, abgestimmt mit dem Rollenmenü-Umbau.
8. `GEPLANT` Seeds und Tests: Demo-Konto `superadmin` behält seine Mitgliedschaften; Tests für Superadmin ohne Mitgliedschaft (Struktur und Mitglieder ja, Buchhaltung/Postfach/Aktivitäten nein), mit `dep-mw` (Rechte `mw`), Selbstfreigabe (nur bei fehlendem `mw`/`dc`). `app:integrity:check` bleibt grün.

Ein Entwurf für die Backend-Schritte 1, 2, 4, 5 liegt bereit (nicht im Repository); er wird mit dem Issue umgesetzt.
