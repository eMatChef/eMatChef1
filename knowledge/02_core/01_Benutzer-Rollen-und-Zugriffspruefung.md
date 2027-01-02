# 01 Benutzer, Rollen und Zugriffsprüfung

Wie eine Anfrage autorisiert wird und welche Ebenen von Rechten es gibt. Überblick (Authentifizierung, MFA, Rollentabelle): [01/07](../01_architecture/07_Sicherheit-und-Berechtigungen.md); Mandantentrennung: [01/04](../01_architecture/04_Mandantenstruktur.md). Dieses Dokument vertieft nur die Prüfmechanik.

## Verantwortung und Grenzen

- `IMPLEMENTIERT` Zentral: Wer ein Department lesen oder verwalten darf, welche Rolle wer vergeben darf, wer global verwaltet. Fachrechte (z. B. «darf disponieren») liegen in Fachservices, im Grossanlass in `GrossanlassAccessService`.
- `ENTSCHIEDEN` (`AGENTS.md`) Das Backend autorisiert; Frontend-Guards und Sichtbarkeit sind nur UX.
- `IMPLEMENTIERT` Es gibt kein einheitliches Policy-Framework und keinen automatischen Mandantenfilter (`backend/config/packages/doctrine.yaml` ohne SQL-Filter). Jeder Endpunkt ruft seine Prüfung selbst auf.

## Rollenarchitektur (Zielbild, Entscheid PO 2026-10-25)

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-25) Drei getrennte Rollenbereiche:
  - **Adminrollen** gelten auf Ebene Organisation oder Parent-Department mit Verwaltungs-Scope; ein Benutzer hat höchstens eine Adminrolle, unabhängig von seinen Mitgliedschaften; Adminrechte sind nicht mit Department- oder GA-Rollen gleichzusetzen.
  - **Normale Department-Rollen** gelten ausschliesslich in normalen Departments; genau eine Mitgliedschaftsrolle je Benutzer und Department; in verschiedenen Departments verschiedene Rollen möglich.
  - **Grossanlass-Rollen** gelten ausschliesslich in GA-Departments; genau eine GA-Rolle je Benutzer und Grossanlass; in verschiedenen Grossanlässen verschiedene Rollen möglich.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-25) Der Scope einer globalen Adminrolle (Org/Sub) ist ein Department mit allen untergeordneten Departments **oder** eine ganze Organisation; ausserhalb gilt sie nicht. Im Code: `department_root_ids` mit Unterbaum (`AdminCapabilityDepartmentScope`) bzw. `organisation_ids`. Unbeschränkt ist nur der Superadmin. Mehrere Bäume/Organisationen in einem Scope sind im Code möglich und bleiben unverändert.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-25) Der Superadmin ist ein globales Zusatzrecht (wie der Webadmin) und darf alles; Adminrollen mit Scope sind `org` und `sub`.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-25) `ROLE_WEBADMIN` ist ein Zusatzrecht, keine Adminrolle; es zählt nicht zur Regel «höchstens eine Adminrolle». Im Code berechtigt es ausschliesslich zum Bearbeiten der öffentlichen Webseite (`Controller/SitePageAdminController.php`, `/api/admin/site-pages`; Frontend `SidebarNavigation.vue`, `VerwaltungView.vue`, Router `canEditPublicSite`).
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-25) Ein Benutzer kann gleichzeitig eine Adminrolle, Rollen in normalen Departments und Rollen in mehreren Grossanlässen haben. Rollen werden nicht zwischen den Department-Typen vermischt.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-25) Zu unterscheiden sind: globale Adminrechte mit Scope, allgemeine Verwaltungsrechte innerhalb eines Departments, GA-spezifische Fachrechte, Gruppen- und Ressortberechtigungen.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-25) Die heutigen GA-Rechte sind während der Entwicklung bewusst teilweise weitreichend (Sehen, Ausprobieren, Testen) und nicht automatisch die endgültigen produktiven Berechtigungen. GA-Fachrechte und allgemeine Verwaltungsrechte von `mw`, `cmw` und `dc` werden schrittweise je Funktion festgelegt; keine pauschale Gleichsetzung.

### Rollenkatalog (Zielbild, Entscheid PO 2026-10-25)

`ENTSCHIEDEN` (Entscheid PO, 2026-10-25) Jeder Rollenbereich hat eigene Kürzel: Department-Rollen tragen das Präfix `dep-`, GA-Rollen das Präfix `ga-`.

`ENTSCHIEDEN` (Entscheid PO, 2026-10-25) Stand 2026-10-25 gibt es in keiner Umgebung produktive Daten; Daten aller Umgebungen dürfen gelöscht werden. Die Umstellung der Rollenkürzel braucht daher keine Datenmigration bestehender Mitgliedschaften (Neuaufbau bzw. Seeds genügen).

| Bereich | Rollen (Ziel) | Rollen im Code heute (Stand 2026-12-18) | Unterschied |
| --- | --- | --- | --- |
| Normales Department | `dep-mw`, `dep-dc`, `dep-l1`, `dep-l2`, `dep-l3`, `dep-u` | gleich (`MembershipRoleCatalog`, `Entity/Membership.php`) | keiner |
| Grossanlass | `ga-mw`, `ga-cmw`, `ga-dc`, `ga-komm`, `ga-spon`, `ga-lw`, `ga-clw`, `ga-bl`, `ga-hv`, `ga-subhv`, `ga-u`, `ga-b` (GA-Benutzer), `ga-h` (Helfer) | gleich, dazu `ga-archiveviewer` (Lesezugriff auf archivierte Anlässe, `GrossanlassArchiveGateSubscriber`) | keiner |
| Admin | `org`, `sub` | `ROLE_ORGANISATIONSCHEF`, `ROLE_SUBORGCHEF` in `profile.roles`, globale Rolle `org`/`sub` (`AdminCapabilityRegistry`) | keiner fachlich |
| Superadmin | globales Zusatzrecht, unbeschränkt («kann alles»); wie Webadmin keine Adminrolle im Sinne von «höchstens eine Adminrolle» | `ROLE_SUPERADMIN`, im Code als eigene globale Rolle `superadmin` neben `org`/`sub` geführt (`AdminCapabilityRegistry::resolveGlobalRole`) | Einordnung als Zusatzrecht; siehe Abweichung unten |
| Zusatzrecht | Webadmin: nur öffentliches Webprojekt | `ROLE_WEBADMIN` | keiner |
| Zusatzrecht | Etikettenservice «Alle Aufträge»: Etiketten anbieten, zuweisen, drucken und versenden ([02](./02_Public-Codes-und-QR.md)); vergibt nur der Superadmin | `ROLE_LABELSERVICE` (`label_service: all` in `PATCH /api/users/{id}/admin`) | keiner |
| Zusatzrecht | Etikettenservice «Nur zugewiesene Aufträge»: drucken und versenden, was dieser Person zugewiesen ist, ohne Preise; vergibt nur der Superadmin | `ROLE_LABELPRINTER` (`label_service: assigned`) | keiner |
| Lieferant | `supplier` | `ROLE_SUPPLIER` bei aktiver Lieferanten-Mitgliedschaft; innerhalb der Lieferfirma `SupplierMembership` (`admin`/`member`) | Verhältnis zu `admin`/`member` offen |

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-25) `hv`/`subhv` bleiben als `ga-hv`/`ga-subhv`; `ga-b` ist der GA-Benutzer, `ga-h` der Helfer; Kürzel `ga-komm` (zwei m).
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-25) `ga-hv` ist der Helferverantwortliche (teilt im Helferpool die Helfer ein); `ga-subhv` ist der Co-Verantwortliche mit weniger Rechten.
- `UNKLAR` Abweichung: Im Code haben `hv` und `subhv` dieselben Rechte (`GrossanlassAccessRoles::canManageStaffing`, `canSeeStaffingOverview`); welche Rechte `ga-subhv` nicht haben soll, ist festzulegen.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-25) `ga-u` und `ga-b` sind zwei verschiedene Rollen; beide können einem Ressort oder Bauprojekt zugeordnet werden. Verantwortung für Ressorts/Bauprojekte tragen auch Externe, die daran bauen und Material vom Grossanlass benötigen.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-25) `ga-u` = GA-Mitglied (intern, Organisationsteam): sieht das eigene Ressort bzw. Bauprojekt und arbeitet darin mit. `ga-b` = GA-Benutzer (extern, z. B. Verein oder Firma, die ein Bauprojekt umsetzt): sieht nur das zugeordnete Ressort bzw. Bauprojekt, meldet dort Materialbedarf, kein Einblick in den übrigen Anlass.
- `IMPLEMENTIERT` `ga-b` ist im Katalog (`MembershipRoleCatalog`) und vergebbar; die Sicht auf den eigenen Ressort-Zweig begrenzt `GrossanlassAccessService::resolveAssignedGroupBranchIds` bzw. `seesOnlyReleasedWork`. Die genauen Fachrechte von `ga-b` werden mit der jeweiligen Funktion festgelegt.
- `IMPLEMENTIERT` Die Umstellung auf `dep-`/`ga-` ist abgeschlossen (Neuaufbau, PR #378). Gespeichert und über die API ausgetauscht werden nur qualifizierte Codes; `GrossanlassAccessRoles` und das Frontend rechnen intern mit der Kurzform (`normalize`, `normalizeDeptRole`). Rollenkürzel stehen in `MembershipRoleCatalog`, `Entity/Membership.php`, `Security/Permission/DepartmentPermissionMatrix.php`, `GrossanlassAccessRoles`, `MiDataSupportedRoleCatalog`, `DepartmentRoleLabelService`, `locales/*.json` und im Frontend (`utils/departmentMemberRoles.ts`, `utils/grossanlassAccess.ts`).
- `IMPLEMENTIERT` Superadmin im Department (Entscheid PO, 2026-12-18, Issue #491): Ohne Mitgliedschaft hat er dort nur Struktur- und Mitgliederrechte wie Orgchef/Suborgchef; arbeiten kann er mit der Rolle, mit der ihn `mw`/`dc` eintragen. Details: [06_development/04](../06_development/04_Superadmin-und-Zugriff-im-Department.md).

### Abgleich Ist ↔ Zielbild (Stand Code 2026-12-18)

| Grundsatz | Ist | Bewertung |
| --- | --- | --- |
| Eine Rolle je Benutzer und Department | Primärschlüssel `membership (user_id, department_id)`, Rolle als einzelnes Feld | erfüllt (DB-erzwungen) |
| Höchstens eine Adminrolle | Jeder Schreibweg auf `profile.roles` läuft durch `EventListener/ProfileAdminRoleGuardSubscriber` (`AdminCapabilityRegistry::withGlobalRole`); der Superadmin ersetzt `org`/`sub`, `ROLE_WEBADMIN` bleibt frei kombinierbar | erfüllt (technisch erzwungen) |
| Rollen je Department-Typ getrennt | `EventListener/MembershipRoleGuardSubscriber` prüft jede gespeicherte Mitgliedschaft gegen den Katalog des Department-Typs (`InvalidMembershipRoleException`), unabhängig vom Schreibweg (Controller, Beitritt, MiData, Seeds, Befehle) | erfüllt |
| Keine Vermischung der Bereiche | `Enum/DepartmentRole.php` ist entfernt; Department- und GA-Rollen tragen getrennte Präfixe; Adminrollen liegen nur in `profile.roles`. Rest: `Entity/Activity.php` (Übergangsregeln) führt noch `org`/`sa` und `leader` in derselben Liste wie `mw`/`dc` | weitgehend erfüllt |
| GA-Fachrollen ohne automatische allgemeine Verwaltungsrechte | Stand 2026-12-09: Rechte nur über `DepartmentPermissionMatrix` (`DepartmentAccessGuard::canManage` nur mit `department.manage`, im GA `ga-mw`, `ga-cmw`, `ga-dc`); `MembershipRoleCatalog::canAssign` vergibt je GA-Rolle nur die festgelegten Rollen. GA-Rollen wirken nur im eigenen GA-Department: `GrossanlassRolesGrantNoDepartmentRightsTest` prüft alle 14 GA-Rollen gegen Parent, Geschwister und fremdes Department (keine Rechte, kein Zugriff, 403) und dass eine zusätzliche `dep-u` genau ihre eigenen Rechte bringt | erfüllt |
| Allgemeine Verwaltungsrechte zentral definiert | Backend: `DepartmentPermissionMatrix` + `DepartmentPermissionChecker`; die früheren `MANAGER_ROLES`-Listen sind entfernt. Einzelne lokale Listen bleiben (`Entity/Activity.php` Übergangsregeln, `GrossanlassPlanungService` Zeile ~786, `AdminJoinRequestManagerScope::VIEW_ROLES`, `MiDataGroupImportService::ALLOWED_ROLES`). Frontend: GA-Routen, Feste Termine, Sidebar (GA-Menüs, Werkstatt, Buchhaltung, Lieferanten-Shop) und die Posteingänge im TopHeader lesen die Rechte aus der Session (`useDepartmentPermissions`, Route-Meta `requirePermission`); Rollenlisten bleiben u. a. in `useDepartmentMemberRole.ts`, `MaterialsView.vue`, `DashboardView.vue`, `useActivityCreateWizard.ts` und bei Buchhaltungs-/Shop-Routen (`requiredRoles`), nur UX | Backend weitgehend erfüllt, Frontend teilweise |
| Superadmin kann den Grossanlass bedienen | GA-Controller prüfen in `handle()`/`requireMember()` nur die Mitgliedschaft; der Superadmin kann Mitglied werden (Issue #491) | erfüllt mit Mitgliedschaft |

## Fünf Ebenen von Rechten

| Ebene | Speicher | Frage | Prüfstelle |
| --- | --- | --- | --- |
| 1. Mitgliedschaft | `membership` (`user_id`, `department_id`, `is_primary`, `is_helper`, `is_js_coach`, `notification_email`, `role` mit Default `u`) | Gehört die Person zum Department? | `GroupAccessService::userHasDepartmentMembership`, `DepartmentAccessGuard::canAccess` |
| 2. Department-Rolle | `membership.role` (Katalog `MembershipRoleCatalog`) | Was darf sie im Department? | `DepartmentPermissionChecker`, `DepartmentAccessGuard::canManage`, Fachservices |
| 3. Gruppenrolle | `group_membership` (Rolle `leader`/`member`, `is_primary`, `can_procure`) | Leitet sie eine Gruppe / ein Ressort? | `GroupAccessService::isGroupLeaderOfGroup`, `canManageGroupMembers`; GA: Zweig-Regeln in `GrossanlassAccessService` |
| 4. Globale Verwaltung | `profile.roles` (globale Rolle `superadmin`/`org`/`sub`), `profile.admin_capabilities` (Rechte + Scope) | Darf sie systemweit oder in einem Organisations-/Department-Baum verwalten? | `Service/Admin/AdminCapabilityChecker.php`, `AdminCapabilityRegistry.php` |
| 5. GA-Fachrechte | abgeleitet aus Ebene 2 (+3) des GA-Departments und `department_grossanlass_config` | Darf sie z. B. planen, beschaffen, disponieren? | `Service/Grossanlass/GrossanlassAccessRoles.php`, `GrossanlassAccessService.php` |

- `IMPLEMENTIERT` Ebene 4 gibt keine operative Department-Rolle (`User::getRoles()` enthält keine Membership-Rollen, Kommentar in `Entity/User.php`). Verwaltungsrecht im Scope ist ein eigener Zugang neben der Mitgliedschaft.

## Ablauf einer Anfrage

1. Firewall/`access_control`: `/api` und `/media` verlangen `ROLE_USER`, ausser öffentliche Pfade (`/api/public` = `PUBLIC_ACCESS`) — `backend/config/packages/security.yaml`.
2. Admin-MFA/Step-up für globale Admins: `EventSubscriber/AdminMfaGuardSubscriber.php` mit Regeltabelle `Service/Auth/AdminMfaPolicy.php` (siehe [01/07](../01_architecture/07_Sicherheit-und-Berechtigungen.md#berechtigungsprüfung-im-backend)).
3. GA-Einrichtungssperre: `EventSubscriber/GrossanlassSetupGateSubscriber.php` ([04_grossanlass/01](../04_grossanlass/01_Grundstruktur-und-Berechtigungen.md#anlegen-einrichtung-freigabe)).
4. Controller: `#[IsGranted('ROLE_USER')]` bzw. Voter; danach Department-Prüfung nach einem von drei Mustern (siehe unten).
5. Service: Fachrecht (Ebene 5 bzw. bereichsspezifisch) und Objektprüfung (gehört das Objekt zum Department im Pfad?).

### Muster der Department-Prüfung

| Muster | Lesen | Schreiben | Verwaltung ohne Mitgliedschaft | Verwendet in |
| --- | --- | --- | --- | --- |
| `DepartmentAccessGuard` | `canAccess`: Verwaltungsrecht im Scope **oder** Mitgliedschaft | `canManage`: Verwaltungsrecht **oder** Mitgliedschaft mit Recht `department.manage` (`DepartmentPermissionMatrix`: `dep-mw`, `dep-dc`; GA `ga-mw`, `ga-cmw`, `ga-dc`) | ja (`canAdministerDepartment`) | `CategoryController`, `DepartmentController`, `DepartmentSettingController`, `GroupController` (Lesen), `TemplateController` |
| Direkte Membership-Abfrage | je Controller/Service | je Controller/Service | je Implementierung | ca. 28 Controller, `ActivityAccessService`, `GroupAccessService` ([01/04](../01_architecture/04_Mandantenstruktur.md#datentrennung)) |
| GA-`handle()` / `requireMember()` | Mitgliedschaft (`userHasDepartmentMembership`) + GA-Department | wie Lesen; Rolle prüft der Service | **nein** – globale Admins ohne Mitgliedschaft erhalten 403; die Einrichtungssperre nimmt Admins im Scope zwar aus, die Mitgliedschaftsprüfung im Controller gilt trotzdem | alle `Grossanlass*Controller` ausser OAuth-Callbacks |

### Rollenvergabe

- `IMPLEMENTIERT` Massgebliche Vergaberegel ist `MembershipRoleCatalog::canAssign()` (verwendet in `DepartmentController` für Hinzufügen, Ändern, Entfernen von Mitgliedern und in `AdminJoinRequestManagerScope`). Department: nur Rollen mit höherem Rang (`dep-mw` 0, `dep-dc` 1, `dep-l1`–`dep-l3` 2–4, `dep-u` 5). Grossanlass gemäss festgelegter Tabelle ([04_grossanlass/01](../04_grossanlass/01_Grundstruktur-und-Berechtigungen.md#festgelegte-rechte-mitgliederverwaltung-zielbild)): `ga-mw`/`ga-dc` alle, `ga-cmw` alle ausser `ga-mw`/`ga-dc`, `ga-hv`/`ga-subhv` nur `ga-h`; mehrere `ga-mw` sind erlaubt. Aussperrschutz (`canRemoveHolder`, im `DepartmentController` beim Entfernen und Herabstufen): der letzte `ga-mw` und der letzte `ga-dc` bleiben für GA-Rollen unantastbar, Admin im Scope und Superadmin dürfen eingreifen. Globale Admins im Scope dürfen immer vergeben.
- `IMPLEMENTIERT` (Entscheid PO, 2026-10-27) API-Eingaben mit Rollen (Mitglieder, Beitritt, Einladung, Benutzerverwaltung) tragen nur qualifizierte Codes (`dep-…`/`ga-…`); `MembershipRoleCatalog::normalizeInput` bereinigt nur Leerraum und Schreibweise, Kurzformen lehnt die Prüfung mit 400 ab. Das Frontend rechnet intern mit der Kurzform (`normalizeDeptRole`) und sendet über `toRoleCode(role, isGrossanlass)`. Die Bereichsleitung (`ga-bl`) verwaltet nur Mitglieder im eigenen Ressort-Zweig.
- `IMPLEMENTIERT` `ga-bl` vergibt `ga-u`/`ga-b` nur im eigenen Ressort-Zweig (`MembershipRoleCatalog::canAssign` + `DepartmentController::branchDenies` mit `GrossanlassAccessService::isMemberInAssignedBranch`/`isGroupInAssignedBranch`).
- `IMPLEMENTIERT` `Enum/DepartmentRole.php` und `Service/RoleHierarchyService.php` (zweite, ungenutzte Stufung) sind entfernt.
- `IMPLEMENTIERT` Welche Rollen ein Department-Typ kennt, legt `MembershipRoleCatalog` fest (`dep-mw`, `dep-dc`, `dep-l1`–`dep-l3`, `dep-u`; GA: `ga-mw`, `ga-cmw`, `ga-dc`, `ga-komm`, `ga-spon`, `ga-lw`, `ga-clw`, `ga-bl`, `ga-hv`, `ga-subhv`, `ga-u`, `ga-b`, `ga-h`). Jeder Schreibweg ist durch `EventListener/MembershipRoleGuardSubscriber` geschützt (falscher Typ → `InvalidMembershipRoleException`); ein Profil hat höchstens eine Adminrolle (`ProfileAdminRoleGuardSubscriber`, `AdminCapabilityRegistry::withGlobalRole`; der Superadmin ersetzt `org`/`sub`, `ROLE_WEBADMIN` bleibt frei kombinierbar).
- `IMPLEMENTIERT` Gruppen voll verwalten (alle Gruppen eines Departments): Recht `groups.manage_all` (`dep-mw`, `dep-dc`; GA `ga-mw`, `ga-cmw`, `ga-dc`) über `GroupAccessService` und `DepartmentPermissionMatrix`; sonst nur als `leader` der Gruppe.

- `IMPLEMENTIERT` (Task 3/6) Neue Prüfstelle für Department-Rechte: `Security/Permission/DepartmentPermission` (Schlüssel), `DepartmentPermissionMatrix` (Rolle je Recht, getrennt für Department und GA, Admin-im-Scope-Flag) und `Service/Security/DepartmentPermissionChecker::can()/deny()`. Superadmin wie Admin im Scope nur, wo die Matrix es vorsieht, sonst über die Mitgliedsrolle; leere Department-ID liefert `false`. `grantedFor($user, $departmentId)` liefert alle Schlüssel, die `can()` gewährt, sortiert (Mitgliedsrolle einmal geladen; `grantedForRole()` mit bereits bekannter Rolle). Rollen mit Zielkürzeln und Vergaberegeln inkl. Aussperrschutz: `MembershipRoleCatalog` (`rolesFor`, `assertAllowed`, `canAssign`, `canRemoveHolder`). Die lokalen Rollenlisten der Controller und Services sind darauf umgestellt (Aufruf `DepartmentPermissionMatrix::allows($rolle, DepartmentPermission::…)`); `DepartmentAccessGuard::canManage` entspricht `department.manage`, im GA also nicht mehr jede Nicht-Basisrolle.

### Globale Verwaltung

- `IMPLEMENTIERT` Globale Rolle aus `profile.roles` (`AdminCapabilityRegistry::resolveGlobalRole`): `superadmin`, `org`, `sub`, sonst `none`. Superadmin hat alle Rechte und unbeschränkten Scope.
- `IMPLEMENTIERT` Rechte als Punkt-Schlüssel (`AdminCapabilityRegistry::allDotKeys`): `organisations.view|create|edit`, `departments.view|create|edit`, `support_requests.assign`, `users.global_manage`, `security_monitoring.view`, `mail.settings`, `integrations.manage`, `system_jobs.view`, `global_addresses.manage`, `system_monitoring.view|manage`; Scope `organisation_ids` und `department_root_ids` (Unterbaum über `AdminCapabilityDepartmentScope`).
- `IMPLEMENTIERT` `system_monitoring.view` und `system_monitoring.manage` sind nur für Superadmins: `sanitizePayload` verweigert die Vergabe, `normalizeStored` ignoriert gespeicherte Werte ([16 Systemmonitoring](./16_Systemmonitoring.md)).
- `IMPLEMENTIERT` `getAccessibleDepartmentIds()` liefert für globale Admins nur den Scope, nicht zusätzliche Mitgliedschaften; für alle anderen nur die Mitgliedschaften.

## Erweiterung im Grossanlass

- `IMPLEMENTIERT` GA-Rollen sind normale Department-Rollen im selben Katalog; die fachliche Bedeutung steht ausschliesslich in `GrossanlassAccessRoles` (statische Regeln je Rolle) und `GrossanlassAccessService` (Regeln mit Kontext: Zweig im Ressort-Baum, `can_procure`, Schalter in `department_grossanlass_config`). Rollentabelle: [04_grossanlass/01](../04_grossanlass/01_Grundstruktur-und-Berechtigungen.md#rollen).
- `IMPLEMENTIERT` Die GA-Regeln gelten nur in GA-Departments (`gaRole()` liefert sonst leer); dieselbe Rolle `mw` hat im Pfadi-Department keine GA-Fachrechte.
- `IMPLEMENTIERT` Schlüssel `ga.*` für die statischen Regeln: `Security/Permission/GrossanlassPermission.php` (`ga.setup.manage`, `ga.setup.release`, `ga.staffing.manage`, `ga.staffing.view`, `ga.mailbox.work`, `ga.company_contacts.view`, `ga.inquiry.take`, `ga.mail.draft`, `ga.mail.send`, `ga.gmail.connect`, `ga.einsatz.approve`, `ga.procurement.manage`, `ga.overview.view`, `ga.struktur.manage`, `ga.mail_settings.view`, `ga.ausgabe.operate`, `ga.drive_card.verify`, `ga.drive_details.view`, `ga.desk_shift.manage`, `ga.trip.release`, `ga.closure.view`, `ga.own_assignments.view`). Jeder Schlüssel ruft die passende `GrossanlassAccessRoles::can*`-Methode mit ihren Default-Parametern auf (keine zweite Rollenliste). Kontext (Ressort-Zweig, `can_procure`, GA-Einstellungen wie `staffing_mw_allowed` oder `material_logistics_separate`, Rollenchef) bildet der Schlüssel nicht ab; massgeblich bleibt `GrossanlassAccessService` je Anfrage. Nur GA-Mitglieder erhalten `ga.*`, auch der Superadmin nicht ohne Mitgliedschaft.
- `IMPLEMENTIERT` Kontextabhängig: `ga.procurement.delegate` (`GrossanlassPermission::PROCUREMENT_DELEGATE`), nicht aus der Rolle, sondern vergeben von `DepartmentPermissionChecker::grantedForRole`, wenn die Person im GA mindestens eine Ressort-Mitgliedschaft mit `can_procure` hat (gleiche Quelle wie `GrossanlassAccessService::resolveProcurementGroupScope`, eine Abfrage je GA-Department). Delegierte sehen Beschaffung (Offerten) und Kosten, das Backend beschränkt sie auf ihren Ressort-Zweig. `UNKLAR` Gruppenleiter ohne `can_procure` dürfen laut `canProcureInGroup` beschaffen, `resolveProcurementGroupScope` (Offerten-Liste) liefert ihnen aber nichts; sie erhalten den Schlüssel deshalb nicht.

### Rechte in der Sitzung

- `IMPLEMENTIERT` `GET /api/auth/session` (und die Login-/Refresh-Antwort, gleicher `SessionContextResolver`) liefert je Eintrag in `departments[]` das Feld `permissions`: sortierte Liste aus `DepartmentPermissionChecker::grantedFor()` (Department-Schlüssel nach Matrix inkl. Zusätze für Superadmin und Admin im Scope, im GA dazu `ga.*` der Mitgliedsrolle).
- `IMPLEMENTIERT` `admin_contexts.scopes[].permissions`: Rechte, die ein Admin im Scope ohne Mitgliedschaft in jedem Department dieses Scopes hat (`DepartmentPermissionMatrix::adminScopePermissions()`). Der globale Superadmin-Kontext hat keine Scopes; er darf alles.
- Die Felder steuern Anzeige und Menü. Das Backend autorisiert weiterhin jede Anfrage selbst.
- `IMPLEMENTIERT` Frontend: `authStore.departmentPermissions` (je Department-ID, aus Login/Session; `loadDepartments()` lädt sie über die Session nach) und `composables/useDepartmentPermissions.ts` mit `can(schlüssel, departmentId = aktives Department)` und `canAny(schlüssel[])`. Quelle: Mitgliedschafts-Rechte, vereinigt mit `admin_contexts.scopes[].permissions`, wenn das Department in `accessible_department_ids` (aufgelöster Scope) liegt; der Superadmin (`global_admin_role` `superadmin`, sein globaler Kontext hat keine Scopes) hat in jedem Department die Admin-Zusätze (`ADMIN_SCOPE_PERMISSIONS`, Spiegel von `adminScopePermissions()`), alles Weitere nur über eine Mitgliedschaft. Im Backend gilt für ihn dieselbe Regel wie für Admins im Scope (`AdminCapabilityChecker`, #491). Schlüssel als TS-Konstanten (`DepartmentPermission`, `GrossanlassPermission`), keine Rollenlogik.
- `IMPLEMENTIERT` Router: Meta `requirePermission` (Schlüssel oder Liste, einer genügt; `router/permissionGuard.ts`). GA: Übersicht, Logistik, Werkstatt, Gastvorschau, User-Karten → `ga.overview.view`; Planung, Material, Fahrzeuge, Displays → `ga.material.view`; Stammdaten, Ressorts, Standorte, Teilnehmende, Freigabe → `ga.struktur.manage`; Benutzer → `members.manage`; Beschaffung (Bedarf, Zusagen, Bestellungen), Kategorien → `ga.procurement.manage`; Kosten, Offerten → `ga.procurement.manage` oder `ga.procurement.delegate`; Ausgabe → `ga.ausgabe.operate`; Anfragen → `ga.company_contacts.view`; Anfragen-E-Mail → `ga.mail_settings.view`; Helferpool → `ga.staffing.view`; Feste Termine → `calendar.manage`. Die versteckten GA-Settings-Routen prüfen `ga.overview.view` bzw. `members.manage`. Ebenfalls auf Rechte umgestellt: sensible Department-Einstellungen (`useDepartmentSettingsManagerAccess`, `department.manage`), Displays (`displays.manage`), Einladungen/Beitrittsanfragen in der Benutzerverwaltung (`join_requests.manage`). GA-Abschluss → `ga.closure.view` (Freigeben prüft weiter `GrossanlassClosureService::approvalRole`), Meine Einsätze → `ga.own_assignments.view`; Lieferanten-Shop → `supplier_shop.use`; Buchhaltung → `accounting.manage`, ohne dieses Recht Umleitung auf die Gruppenkosten (`accounting.view` oder Gruppenchef ★, geprüft in `AccountingShellView`).
- `IMPLEMENTIERT` Hilfe-Touren (`utils/onboardingGate.ts`, `config/onboardingTours.ts`): Hub für jedes Mitglied und globale Admins; Einrichtungs-Checkliste und MW-Touren mit `inventory.manage`, Leiter-Touren mit `activities.create_camp_event` oder als Gruppenchef ★, GA-Einrichtung mit `ga.setup.manage`, Org-/Suborg-Touren nach globaler Rolle im Profil. Einzige Rollenprüfung: die Tour «Aktivität abschliessen» richtet sich an `dc` (kein eigenes Recht im Backend).

### Erweiterung

- Neue Rolle: `MembershipRoleCatalog` (Katalog, Vergaberegeln), `Entity/Membership.php` (erlaubte Werte), `DepartmentPermissionMatrix` (Rechte), `DepartmentRoleLabelService`, `locales/*.json`, neue Migration bei geänderter Werteliste; für GA zusätzlich `GrossanlassAccessRoles` und betroffene `GrossanlassAccessService`-Methoden; Frontend-Spiegel in `utils/departmentMemberRoles.ts` bzw. `utils/grossanlassAccess.ts`.
- Neuer Endpunkt: Muster des Nachbar-Controllers übernehmen (Department-Prüfung im Controller, Fachrecht im Service).

## Invarianten und Sicherheitsregeln

- Jede Abfrage muss die Department-Zugehörigkeit selbst einschränken; ein Objekt aus dem Pfad wird gegen das Department im Pfad geprüft (z. B. `$group->getDepartmentId() !== $departmentId` → 404 in `GrossanlassGroupController`).
- `AdminCapabilityChecker::canAccessDepartment()` und `canAccessOrganisation()` liefern bei leerer ID `true`; `canAdministerDepartment()` und `DepartmentAccessGuard` liefern dann `false`. Aufrufer dürfen keine leere ID an die `canAccess*`-Methoden des Checkers geben.
- Globale Rollen nie aus Department-Rollen ableiten und umgekehrt.
- Frontend-Rollenlogik ist nur Spiegel; bei Abweichung gilt das Backend.

## Fehlerfälle

| Fall | Antwort |
| --- | --- |
| nicht angemeldet | 401 (`Nicht authentifiziert`) |
| kein Zugriff aufs Department | 403 (`Kein Zugriff auf dieses Department` / `… diese Abteilung`) |
| Mitglied ohne Schreibrecht (Guard) | 403 (`Keine Berechtigung, diese Daten des Departments zu ändern`) |
| GA-Fachrecht fehlt | Service wirft `RuntimeException`, Controller antwortet meist 403 (Muster je Controller) |
| GA vor Freigabe | 403 `grossanlass_setup_pending` |

## Tests

Am 2026-10-25 ausgeführt, grün: `tests/Service/Admin/AdminDepartmentScopeAuthorizationTest.php`, `AdminJoinRequestManagerScopeTest`, `tests/Controller/JoinRequestControllerAdminScopeTest.php`, `tests/Integration/InboxMessageIsolationIntegrationTest.php`; GA: `GrossanlassAccessRolesTest`, `GrossanlassSetupIntegrationTest`, `GrossanlassStaffingApiTest` (Isolation je Department), `GrossanlassTourIntegrationTest`, `GrossanlassDispatchIntegrationTest`.

Seit 2026-12: `GrossanlassRolesGrantNoDepartmentRightsTest` (GA-Rollen ohne Rechte ausserhalb des eigenen GA) und Tests zu `DepartmentPermissionMatrix`/`MembershipRoleCatalog` aus dem Neuaufbau.

Lücke: kein Test, der systematisch alle Endpunkte auf Department-Prüfung abdeckt.

## Entscheidungen und Geplantes

- `ENTSCHIEDEN` (`AGENTS.md`) Backend autorisiert; keine Token im Browser-Speicher.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-25) GA-Fachrollen gelten im Grossanlass und erhalten keine automatischen allgemeinen Department-Verwaltungsrechte. Umgesetzt (Stand 2026-12-09, siehe [Abgleich](#abgleich-ist--zielbild-stand-code-2026-12-18)).
- Rollenarchitektur insgesamt: [Zielbild](#rollenarchitektur-zielbild-entscheid-po-2026-10-25).
- `GEPLANT` (Konzept `docs/grossanlass/rollen-postfach-fahrten.md` §3.5a, nicht bestätigt) Logistikrechte für `lw`/`clw`.

## Offen

- `UNKLAR` **Prüfauftrag (Organisationsphase, vor 2026-11-08):** Prüfen, ob jede schreibende GA-Aktion zusätzlich zur Mitgliedschaft das passende Fachrecht prüft (21 GA-Controller). Belegt sind Stichproben ohne Befund; eine Sicherheitslücke ist **nicht** nachgewiesen.
- `UNKLAR` Ob globale Admins (Scope) ohne Mitgliedschaft GA-Endpunkte nutzen können sollen; heute nicht (403).
- `GEPLANT` Restliche Frontend-Rollenlisten (`composables/useDepartmentMemberRole.ts`, `gaCan*` in Views, `denyDepartmentRoles` im Router, siehe Abgleich) auf `useDepartmentPermissions` umstellen.
