# 01 Überblick über alle Phasen

Je Phase: was das Department kann, wo es im Code liegt und wie es zu den Entscheiden in `02_core/` und zum Grossanlass steht. **Aus der Dateistruktur zusammengestellt (Controller, Seiten, Entities); nicht im Detail geprüft.** Die Vertiefung je Phase folgt in `02` bis `10`.

## Phasen im Überblick

| Phase | Funktionen | Seiten (Frontend) | Backend (Auswahl) | Bezug zu Core und GA |
| --- | --- | --- | --- | --- |
| 0 Anlegen und Struktur | Organisation, Department-Baum, Primär-Department, Beitritt über Code, MiData-Import von Gruppen, Beitrittsanfragen | `AdminSettingsOrganisations`, `AdminSettingsDepartments`, `PendingAssignmentView`, Einstellungen «Beitritts-Code» | `OrganisationController`, `DepartmentController`, `JoinRequestController`, `MiDataGroupImportController`, `PrimaryDepartmentService` | Rollen und Verwaltungs-Scope: [02_core/01](../02_core/01_Benutzer-Rollen-und-Zugriffspruefung.md); GA wird als Department mit `is_grossanlass` angelegt |
| 1 Einrichtung | Module, Zeit, Kategorien, Lagerorte, Adresse, Rechnungsadresse, fixe Daten, Infoscreens, Druck, öffentliche Materialseite, Add-ons | `SettingsView` (Reiter `module`, `zeit`, `categories`, `my-department/…`, `print`, `addons`) | `DepartmentSettingController`, `CategoryController`, `StorageLocationController`, `AddressController`, `DepartmentPrintSettingsController`, `DepartmentCalendarController` | Adressen: [02_core/04](../02_core/04_Karte-und-Adressen.md); Infoscreen: [04/09](../04_grossanlass/09_Infoscreen-und-Displays.md) |
| 2 Mitglieder und Rollen | Mitglieder, Rollen, Gruppen, Gruppenchef, Benutzerkarten, Kontakte, Benachrichtigungs-E-Mail | `SettingsView` (`users`, `groups`, `user-karten`), `ContactsView` | `MembershipRoleCatalog`, `GroupController`, `MembershipNotificationEmailController`, `UserController`, `DepartmentDefaultCoachSyncService` | Rollenkatalog `dep-mw`, `dep-dc`, `dep-l1`–`l3`, `dep-u`: [02_core/01](../02_core/01_Benutzer-Rollen-und-Zugriffspruefung.md); Gruppenchef: [04/01](../04_grossanlass/01_Grundstruktur-und-Berechtigungen.md) |
| 3 Material aufbauen | Artikel, Chargen, Vorlagen, Kombinationen, Import, Lagerorte (Regal, Fach), QR-Etiketten, Lieferungen, Lieferanten-Shop | `MaterialsView`, `SettingsView` (`templates`, `material-import`, `storage`, `supplier-deliveries`), `SupplierShopView` | `MaterialController`, `MaterialImportController`, `TemplateController`, `StorageQrController`, `DepartmentSupplierDeliveryController`, `DepartmentSupplierShopController`, `BatchStorageMoveService` | Bestandsmodell: [02_core/07](../02_core/07_Material-Bestand-und-Chargen.md); QR: [02_core/02](../02_core/02_Public-Codes-und-QR.md) |
| 4 Aktivitäten | Aktivität anlegen und einreichen, Genehmigung, Packen, Transport, Anlass, Rückgabe, Einlagern, Abschluss; J+S-Bestellung; Fahrzeuge | `ActivitiesView`, `ActivityPackJourneyView` | `ActivityController`, `ActivityWorkflowController`, `ActivityPackSessionController`, `ActivityTransportTourController`, `ActivityJsOrderController`, `ActivityVehicleController`, `PackPipelineService` | Status: `draft`, `submitted`, `approved`, `packing`, `packed`, `transport_out`, `at_event`, `transport_back`, `returned`, `storing`, `completed`, `cancelled` (`Activity.php`); GA-Aktivität «Anlass» |
| 5 Alltag | Aufgaben (Inventar, Druck), Werkstatt, Reparaturvorlagen, Nachrichtenzentrale, Benachrichtigungen, Statistik, Suche | `TasksShellView`, `TasksInventoryView`, `TasksPrintView`, `WorkshopView`, `NotificationsCenterView`, `StatisticsView`, `GlobalSearchView` | `InventoryTaskController`, `PrintTaskController`, `WorkshopController`, `DepartmentRepairTemplateController`, `DepartmentInboxController` | Werkstatt-Ticket wird vom GA mitgenutzt: [04/11](../04_grossanlass/11_Gaeste-Werkstatt-Uebersicht.md) |
| 6 Finanzen | Buchhaltung, Buchungen, Kostenstellen und -regeln, Budget, Abschreibung, Aktivitätsrechnungen, erwartete Kosten, Beschaffungsnachverfolgung | `views/accounting/` | `Accounting*Controller` (Booking, CostCenter, Budget, Amortization, Overview …) | GA hat eigenes Kostenregister (`department_grossanlass_cost`) mit Verweis auf die Charge: [02_core/07](../02_core/07_Material-Bestand-und-Chargen.md) |
| 7 Zusammenarbeit | Ausleihe zwischen Departments, Lieferfirmen mit eigenem Portal, Lieferanten-Shop, Lieferungen | `SupplierShopView`, `views/supplier/` | `Supplier*Controller`, `DepartmentSupplierShopController`, `DepartmentMaterialUsageController` | Ausleihe in beide Richtungen und Vermietungsstufen: [02_core/07](../02_core/07_Material-Bestand-und-Chargen.md) |
| 8 Abschluss | Jahresabschluss, Archiv, Leitungswechsel, Export | nicht ermittelt | nicht ermittelt | Archiv/Abschluss GA: [04/13](../04_grossanlass/13_Abschluss-und-Archivierung.md) |

## Umfang

`IMPLEMENTIERT` Backend: rund 190 Tests (`backend/tests/**/*Test.php`), Frontend: rund 120 Specs, E2E in `frontend/e2e/` (überwiegend GA und Infoscreen; für das Department nur `smoke.spec.ts`).

## Beobachtungen

- `UNKLAR` Phase 8 (Abschluss) ist im Department nicht belegt: Ob es ein Archiv, einen Jahresabschluss oder einen Export gibt, ist nicht ermittelt.
- `UNKLAR` Die E2E-Abdeckung des Departments beschränkt sich auf einen Smoke-Test.
- Aus den Core-Entscheiden folgt Umbauarbeit am Department (Rollen `dep-`, Bestandsmodell, IDs, QR, URL `/dep/`); sie liegt im Arbeitsvorrat ([06_development/03](../06_development/03_Architektur-Arbeitsvorrat.md)), nicht hier.

## Offen

- Vertiefung je Phase (`02` bis `10`), jeweils mit Ist, Abweichungen zu den Core-Entscheiden und Fragen an den PO.
