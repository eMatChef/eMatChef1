# 04 Superadmin und Zugriff im Department (Denkvorlage)

Stand 2026-10-27. Offener Task nach dem Neuaufbau ([02](./02_Umsetzungsplan-Neuaufbau.md)): Der Superadmin soll im Department oder Grossanlass nicht mehr automatisch alles dürfen. Dieses Dokument hält Entscheide, den Ist-Stand und die offenen Fragen fest, damit sie vor der Umsetzung durchdacht werden. Umgesetzt ist davon nur die Matrix für Orgchef und Suborgchef; nichts davon ohne Freigabe PO bauen.

## Zwei Rollenbilder

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Bild 1: Rechte **im** Department oder Grossanlass kommen allein aus der Mitgliedsrolle (`dep-*`/`ga-*`, [02_core/01](../02_core/01_Benutzer-Rollen-und-Zugriffspruefung.md)).
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Bild 2: Wer die Organisation, ein Department oder den Baum davon verwaltet (Adminrolle am Profil), hat dort **zusätzlich** nur Struktur- und Mitgliederrechte. Im Department kann er deshalb nicht alles, auch nicht, wenn er dort `l1` ist: er hat dann die Rechte von `l1` plus die Zusätze.
- `IMPLEMENTIERT` Orgchef und Suborgchef: In `Security/Permission/DepartmentPermissionMatrix` steht `admin` nur noch bei `department.manage`, `department.data_reset`, `groups.view_all`, `groups.manage_all`, `members.manage` und `join_requests.manage`. Reparaturvorlagen, Buchhaltung, Postfach, Fundsachen, Fotos, Infoscreens und Aktivitäten laufen nur über die Mitgliedschaft. `DepartmentPermissionChecker::can` addiert Mitgliedsrechte und Zusätze.

## Zielbild Superadmin

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Der Superadmin ist die oberste Stufe: In der Struktur kann er alles (wie Orgchef/Suborgchef, die er ersetzt).
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Will er im Department arbeiten, braucht er die **Freigabe** von `mw` oder `dc` dieses Departments oder Grossanlasses. Hat das Department keinen `mw`/`dc` mehr, kann der Superadmin einen einsetzen (wie Orgchef/Suborgchef).
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Der Superadmin ist ein Flag am Profil (`ROLE_SUPERADMIN` in `profile.roles`), kein eigener Kontotyp. Er kann also zugleich Mitglied eines Departments sein.
- `GEPLANT` (Vorschlag, nicht bestätigt) Die Freigabe ist eine **normale Mitgliedschaft**: `mw`/`dc` tragen den Superadmin mit einer Rolle ein; dann hat er dort die Rechte dieser Rolle, sonst nur die Zusätze der Struktur. Kein neuer Datensatz, keine Ablaufzeit. Die Alternative (zeitlich begrenzte Support-Freigabe mit Audit-Eintrag) ist verworfen, solange die Mitgliedschaft genügt.

## Ist (Stand Code 2026-10-27)

- `IMPLEMENTIERT` `DepartmentPermissionChecker::can` lässt den Superadmin überall zu, ohne Mitgliedschaft und ohne Matrix (Test `testSuperadminMayDoEverythingWithoutMembership`). `AdminCapabilityChecker` liefert für den Superadmin an elf Stellen sofort `true`, darunter `canAdministerDepartment`/`canAccessDepartment`.
- `IMPLEMENTIERT` Der Superadmin kann nicht als Mitglied eingetragen werden: `DepartmentController::addMember` (Zeile 877, «Superadmin-Konten sind keiner Abteilung zuordenbar») und `GrossanlassDepartmentCreateService` lehnen es ab. Weitere Stellen, die ihn aus Listen und Gruppen ausschliessen (`hasSuperAdminProfile()`): `DepartmentController` (Member-Listen, Profil, Passwort-Reset, Verfügbare Benutzer), `GroupController` (4), `GrossanlassGroupService` (3), `GrossanlassHelperService`, `GrossanlassHelperPoolService`, `GrossanlassHelperAccountSync`.
- `IMPLEMENTIERT` Der Superadmin wird ausserhalb der Prüfstelle direkt zugelassen: `MediaFileAccessService`, `UserPickerScope`, `DepartmentDisplayScreenService` (2), `DepartmentSupplierShopController`, `DepartmentSupplierDeliveryController`, `RepairTemplateController`, `TemplateController`, `MaterialController` (2), `TemplateImportExportService` und `MaterialImportService` (je eine Rollenabfrage), `JoinRequestController` (Beitrittsverwaltung, Struktur).
- `IMPLEMENTIERT` Das Demo-Konto `superadmin` hat Mitgliedschaften (`u` in der Materialverwaltung, `lw` im Grossanlass Event), angelegt von den Seeds und nicht über die API.
- `IMPLEMENTIERT` Globale Verwaltung ausserhalb von Departments bleibt beim Superadmin: Druckkatalog, Mail-Administration, Seiten, Integrationen, Lieferanten-Prüfung, Jobs, Benutzerverwaltung (`AdminCapabilityRegistry`).

## Umsetzungsskizze (nicht freigegeben)

1. `GEPLANT` Suche nach allen Superadmin-Sonderfällen (Liste oben) und je Stelle entscheiden: Struktur/Mitglieder (bleibt) oder Arbeit im Department (läuft über die Prüfstelle).
2. `GEPLANT` `DepartmentPermissionChecker::can`: Zweig `isSuperAdmin` entfernen; der Superadmin erhält dieselben Zusätze wie Orgchef/Suborgchef (`adminScopeGrants`) und ansonsten die Rechte seiner Mitgliedsrolle. `AdminCapabilityChecker::canAdministerDepartment` bleibt für Struktur.
3. `GEPLANT` Sperren gegen Superadmin als Mitglied aufheben (`addMember`, GA-Anlage, Gruppen, Helferpool); Seeds und Tests anpassen.
4. `GEPLANT` Die direkten Abfragen (`isGranted('ROLE_SUPERADMIN')` in Controllern für Department-Funktionen) auf `DepartmentPermissionChecker` umstellen.
5. `GEPLANT` Tests: Superadmin ohne Mitgliedschaft kann Struktur und Mitglieder verwalten, nicht Buchhaltung/Postfach/Aktivitäten; mit Mitgliedschaft `dep-mw` hat er die `mw`-Rechte; ohne `mw`/`dc` kann er einen einsetzen. Integritätsprüfung (`app:integrity:check`) bleibt grün.
6. `GEPLANT` Oberfläche: Der Superadmin sieht im Department nur die Funktionen, die er tatsächlich darf (Menü kommt aus den Rechten, nicht aus der Rolle).

## Offene Fragen

- `UNKLAR` Wer gibt frei, wenn `mw` und `dc` fehlen? Vorschlag: der Superadmin setzt einen ein (Sonderfall «leeres Department» in `DepartmentController::canAssignRole` besteht für `mw`/`dc`).
- `UNKLAR` Zugriff für Support: Der Superadmin braucht für Hilfe in einem Department die Mitgliedschaft; ist das für den Alltag genügend, oder braucht es eine befristete Freigabe (Ablauf, Widerruf, Audit)?
- `UNKLAR` Darf ein Superadmin dauerhaft Mitglied sein (z. B. Demo-Konto), oder soll die Mitgliedschaft nach Abschluss entfernt werden?
- `UNKLAR` `department.data_reset` bleibt heute bei Admin im Scope und beim Superadmin; Entscheid PO offen, ob das Struktur ist.
- `UNKLAR` Bestehende Mitgliedschaften von Superadmins in Daten (Seeds, Demo): was passiert mit `hasSuperAdminProfile()`-Ausschlüssen in Listen und im Helferpool?
- `UNKLAR` Wie verhält sich die Auswahl «aktives Department» im Benutzermenü, wenn der Superadmin kein Mitglied ist (Verwaltung vs. Mitgliedschaft)?
