# 05 Anlegen und Struktur

Organisation, Department-Baum, Primär-Department, Beitritt. Gilt, wie es ist; kein Vergleich mit dem Grossanlass (Entscheid PO, 2026-10-27, [README](./README.md)). Aus Controllern, Seiten und Entities zusammengestellt, nicht im Detail geprüft.

## Zielbild

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Das Department bleibt, wie es ist. Rollen und Verwaltungs-Scope: [02_core/01](../02_core/01_Benutzer-Rollen-und-Zugriffspruefung.md).

## Fachlicher Ablauf

1. **Organisation und Department anlegen:** durch Admin (`org`, `sub`, Superadmin) im Scope; Departments bilden einen Baum.
2. **Personen verbinden:** Beitritt über Code oder Einladung, Beitrittsanfrage an die Leitung, MiData-Onboarding mit Kandidatenliste, Zuweisung nicht zugeordneter Benutzer durch Admins.
3. **Primär-Department:** Jede Person hat ein Primär-Department; es kann gewechselt werden.
4. **Gruppen aus MiData:** Gruppen können aus MiData importiert werden.

## Fachliche Regeln

- `IMPLEMENTIERT` Mitglieder hinzufügen, ändern, entfernen und Passwort-Reset auslösen: `DepartmentController` (`/api/departments/{id}/members`); Rechte `members.manage` ([02](./02_Mitglieder-und-Rollen.md)).
- `IMPLEMENTIERT` Einladungen per Code (`/api/join-requests/invite`, neu erzeugen), Einladungen an Personen (annehmen/ablehnen), Meldungen dazu.
- `IMPLEMENTIERT` Admin-Anfragen und nicht zugeordnete Benutzer (`/admin-request`, `/unassigned-users/{id}/assign|dismiss`).
- `IMPLEMENTIERT` MiData-Beitritt nach Rolle (`MiDataDepartmentOnboardingService`, `DepartmentJoinFlowService`):
  - Materialwart, Abteilungsleitung oder deren Stellvertretung (wird `dc`) in MiData, Abteilung existiert: direkter Beitritt als `mw`/`dc`, die bestehenden `mw`/`dc` erhalten eine E-Mail.
  - Materialwart oder Abteilungsleitung, Abteilung fehlt: automatische Einrichtung inkl. übergeordneter Struktur aus MiData, die Org-Admins erhalten eine E-Mail. Nur bei einem Strukturkonflikt (z. B. Bund nicht zugeordnet, Namenskonflikt) entsteht eine Admin-Anfrage mit MiData-Nachweis; nach Behebung legt ein globaler Admin die Struktur aus dem Nachweis an (`/admin-request/{id}/midata-approve`).
  - Normales Mitglied, Abteilung existiert: Beitrittsanfrage mit Vermerk «von MiData bestätigt», Freigabe durch `mw` oder `dc`.
  - Normales Mitglied, Abteilung fehlt: Vormerkung; sobald die Abteilung aus MiData eingerichtet wird, entsteht die Beitrittsanfrage automatisch.
  - Die Liste der eigenen MiData-Abteilungen zeigt, ob es die Abteilung in eMatChef schon gibt, mit Filter «nur bestehende».
  - Voraussetzung: Der Superadmin wählt in der MiData-Login-Konfiguration die «Organisation für MiData (Bund)» (Zuordnung `midata`/Gruppe 1). Sobald Abteilungen aus MiData eingerichtet sind, ist sie nicht mehr änderbar.
- `IMPLEMENTIERT` Department-Zurücksetzen (`reset-db`, `reset-activities`) für Entwicklung und Demo.

## Ist

- `IMPLEMENTIERT` Backend: `OrganisationController`, `DepartmentController`, `JoinRequestController`, `MiDataGroupImportController`, `MiDataOAuthController`, `PrimaryDepartmentService`, `UnassignedUserCleanupService`.
- `IMPLEMENTIERT` Frontend: Verwaltung `AdminSettingsOrganisations`, `AdminSettingsDepartments`, `PendingAssignmentView`, Beitritts-Code in den Einstellungen.

## Tests

Nicht in diesem Durchgang ausgeführt.

## Offen

- Keine fachlichen Fragen offen; Vertiefung nur bei Bedarf.
