# 02 Mitglieder und Rollen

Rollen, Gruppen und Mitgliedschaften im normalen Department. Gemeinsames Rollenmodell und Zugriffsprüfung: [02_core/01](../02_core/01_Benutzer-Rollen-und-Zugriffspruefung.md); der Grossanlass hat eigene Rollen und Regeln: [04/01](../04_grossanlass/01_Grundstruktur-und-Berechtigungen.md).

## Zielbild

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-25) Rollen tragen das Präfix `dep-`: `dep-mw`, `dep-dc`, `dep-l1`, `dep-l2`, `dep-l3`, `dep-u`.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) `dep-mw` ist der **Materialwart**, `dep-dc` der **Vereinspräsident**. Ihre Rechte bleiben vorerst so, wie sie sind.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Die Leiterstufen `dep-l1` bis `dep-l3` haben vorerst gleiche Rechte. Die Bezeichnungen sind umbenennbar; später können einzelne Stufen eigene Rechte bekommen.

## Fachlicher Ablauf

1. **Beitritt:** Eine Person tritt über Code oder Anfrage bei, oder ein Admin/`dep-mw`/`dep-dc` fügt sie hinzu. Beitrittsanfragen bearbeiten `dep-mw` und `dep-dc`.
2. **Rolle vergeben:** `dep-mw` und `dep-dc` vergeben Rollen mit tieferem Rang; Admin im Scope und Superadmin dürfen immer.
3. **Gruppe zuordnen:** Mitglieder gehören einer oder mehreren Gruppen an, als Chef oder Mitglied.
4. **Laufender Betrieb:** Der Gruppenchef verwaltet die Mitglieder seiner Gruppe, aber nur als «Mitglied».
5. **Wechsel:** Das Chefamt gibt nur der Chef selbst weiter oder jemand mit höherem Rang.

## Fachliche Regeln

- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Pro Gruppe gibt es **genau einen Gruppenchef**. Nur der Chef kann das Amt weitergeben, oder jemand mit höherem Rang in der Rolle.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) **Aussperrschutz auch im Department:** Der letzte `dep-mw` und der letzte `dep-dc` können durch Department-Rollen weder entfernt noch herabgestuft werden; Admin im Scope und Superadmin dürfen eingreifen.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) `dep-mw` und `dep-dc` dürfen weitere `dep-mw` und `dep-dc` hinzufügen, aber nur als Mitglieder und nicht als Chef. Die Funktion **Rollenchef** gilt **je Rolle** (wie im GA, [04/01](../04_grossanlass/01_Grundstruktur-und-Berechtigungen.md)): nur der erste Inhaber einer Rolle trägt sie. Eine Person kann zugleich eine Rolle (z. B. `dep-mw`) haben und Mitglied oder Chef einer Gruppe sein; das gilt für alle Rollen.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Das Kennzeichen **«Helfer»** wird im Department **nicht angezeigt** (nicht gebraucht). Das Feld bleibt im Datenmodell, weil der Grossanlass es nutzt.
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) Ist der Gruppenchef nicht mehr erreichbar, gibt das Chefamt `dep-mw` oder `dep-dc` weiter, oder jemand weiter oben im Baum (Chef einer übergeordneten Gruppe).
- `ENTSCHIEDEN` (Entscheid PO, 2026-10-27) J+S-Coach: Das Kennzeichen erlaubt, im Lager zu sehen, welches Material J+S braucht; der Coach bekommt die Mail des Departments, um sie an J+S weiterzuleiten.

## Ist

- `IMPLEMENTIERT` Rollenkatalog mit Präfix `dep-` (`Service/MembershipRoleCatalog.php`); Vergabe nur an Rollen mit tieferem Rang (`DEPARTMENT_ASSIGN_RANK`).
- `IMPLEMENTIERT` Rechte als benannte Rechte (`Security/Permission/DepartmentPermissionMatrix.php`): `dep-mw` und `dep-dc` fast überall gleich; allein `dep-mw` hat Import und Export von Vorlagen. `dep-l1` bis `dep-l3` dürfen Aktivitäten (Lager, Anlass) anlegen, die Gruppenstufe wählen und die Buchhaltung ansehen; `dep-u` hat nur Basisrechte. Admin im Scope hat nur Struktur und Mitglieder.
- `IMPLEMENTIERT` Gruppen als Baum (`Group.parent_id`); Mitgliedschaft `leader` oder `member` (`GroupMembership`); Gruppenverwaltung (alle Gruppen) `dep-mw`, `dep-dc`; Gruppenchef verwaltet seine Mitglieder nur als `member` (`GroupController::addMember`).
- `IMPLEMENTIERT` Gruppen und ihre Mitglieder lesen nur Mitglieder des Departments und Verwaltungszuständige im Scope-Baum (`GroupController::list`, `GroupController::get` über `DepartmentAccessGuard::deny`; Test `GroupControllerAccessTest`).
- `IMPLEMENTIERT` Kennzeichen an der Mitgliedschaft: Primär-Department, J+S-Coach, Helfer, Benachrichtigungsadresse (`Entity/Membership.php`); Standard-Coach-Abgleich `DepartmentDefaultCoachSyncService`.
- Abweichung: **Mehrere Gruppenchefs** sind möglich (die API liefert eine Liste von Chefs); die Einmaligkeit ist nicht erzwungen.
- Abweichung: **Aussperrschutz** gilt nur im GA (`MembershipRoleCatalog::canRemoveHolder`), nicht im Department.
- Abweichung: `dep-mw` darf kein weiteres `dep-mw` vergeben (nur Admin).

## Tests

Nicht in diesem Durchgang ausgeführt.

## Offen

- `UNKLAR` Wie die Mail für J+S zusammengestellt wird und was der J+S-Coach genau sieht (Details in der Phase Aktivitäten).
