<?php

declare(strict_types=1);

namespace App\Security\Permission;

use App\Service\MembershipRoleCatalog;

/**
 * Welche Department- bzw. GA-Rolle welche Funktion darf. Anfangsstand = heutige Rechte, abgebildet auf die neuen
 * Kürzel. Im Grossanlass (`ga-*`) sind sie vorläufig und werden je Funktion festgelegt (Entscheid PO, 2026-10-25);
 * `department.manage` im GA gilt bis dahin nur für `ga-mw`, `ga-cmw`, `ga-dc`.
 * `admin` = Admin im Scope (org/sub) darf ohne Mitgliedschaft; der Superadmin darf immer.
 */
final class DepartmentPermissionMatrix
{
    /** Basis-Mitgliedsrollen: Mitglied, Leiter 1–3, Helfer und GA-Benutzer (kein Zugang zu Verwaltungsfunktionen). */
    public const BASIC_MEMBER_ROLES = ['dep-u', 'dep-l1', 'dep-l2', 'dep-l3', 'ga-u', 'ga-b', 'ga-h'];

    /**
     * `admin` = Superadmin, Orgchef und Suborgchef im Scope haben das Recht ohne Mitgliedschaft. Nur Struktur und Mitglieder
     * (Entscheid PO, 2026-10-27); Arbeit im Department läuft über die Mitgliedschaft, ein Admin kann zusätzlich Mitglied sein.
     *
     * @return array<string, array{dep: list<string>, ga: list<string>, admin: bool}>
     */
    public static function all(): array
    {
        $mwDc = ['dep' => ['dep-mw', 'dep-dc'], 'ga' => ['ga-mw', 'ga-dc']];
        $mwCmwDc = ['dep' => ['dep-mw', 'dep-dc'], 'ga' => ['ga-mw', 'ga-cmw', 'ga-dc']];

        return [
            DepartmentPermission::DEPARTMENT_MANAGE => $mwCmwDc + ['admin' => true],
            DepartmentPermission::DEPARTMENT_DATA_RESET => $mwDc + ['admin' => true],
            DepartmentPermission::GROUPS_VIEW_ALL => $mwDc + ['admin' => true],
            // Rollenvergabe im Einzelnen: MembershipRoleCatalog::canAssign()
            DepartmentPermission::MEMBERS_MANAGE => [
                'dep' => ['dep-mw', 'dep-dc'],
                'ga' => ['ga-mw', 'ga-cmw', 'ga-dc', 'ga-bl', 'ga-hv', 'ga-subhv'],
                'admin' => true,
            ],
            DepartmentPermission::GROUPS_MANAGE_ALL => $mwCmwDc + ['admin' => true],
            // Entscheid PO, 2026-10-27: Co-Logistikwart bearbeitet Beitrittsanfragen und wird benachrichtigt.
            DepartmentPermission::JOIN_REQUESTS_MANAGE => ['dep' => ['dep-mw', 'dep-dc'], 'ga' => ['ga-mw', 'ga-cmw', 'ga-dc', 'ga-clw'], 'admin' => true],
            DepartmentPermission::INVENTORY_MANAGE => $mwDc + ['admin' => false],
            DepartmentPermission::REPAIR_TEMPLATES_MANAGE => $mwDc + ['admin' => false],
            DepartmentPermission::CALENDAR_MANAGE => $mwDc + ['admin' => false],
            DepartmentPermission::DEPARTMENT_INBOX_MANAGE => $mwDc + ['admin' => false],
            DepartmentPermission::FOUND_ITEMS_MANAGE => $mwDc + ['admin' => false],
            DepartmentPermission::ACCOUNTING_MANAGE => $mwDc + ['admin' => false],
            DepartmentPermission::ACCOUNTING_VIEW => [
                'dep' => ['dep-mw', 'dep-dc', 'dep-l1', 'dep-l2', 'dep-l3'],
                'ga' => ['ga-mw', 'ga-dc'],
                'admin' => false,
            ],
            DepartmentPermission::ADDRESSES_MANAGE => $mwDc + ['admin' => false],
            DepartmentPermission::SUPPLIER_SHOP_USE => $mwDc + ['admin' => false],
            DepartmentPermission::SUPPLIER_DELIVERIES_VIEW => $mwDc + ['admin' => false],
            // Material, Regale/Fächer, QR und Druckliste schreiben (Entscheid PO, 2026-12-07). Im GA bleibt es bei jedem Mitglied ausser der Archiv-Leserolle.
            DepartmentPermission::MATERIAL_MANAGE => ['dep' => ['dep-mw', 'dep-dc'], 'ga' => array_values(array_diff(MembershipRoleCatalog::GA_ROLES, [MembershipRoleCatalog::ARCHIVE_VIEWER])), 'admin' => false],
            // Entscheid PO, 2026-12-20
            DepartmentPermission::MATERIAL_OWNERSHIP_CHANGE => ['dep' => ['dep-mw'], 'ga' => ['ga-mw'], 'admin' => false],
            // Entscheid PO, 2026-10-26
            DepartmentPermission::MATERIAL_REMOVAL_BOOK => ['dep' => ['dep-mw'], 'ga' => ['ga-mw'], 'admin' => false],
            DepartmentPermission::MATERIAL_PHOTOS_MANAGE => $mwDc + ['admin' => false],
            DepartmentPermission::MATERIAL_IMPORT => $mwDc + ['admin' => false],
            DepartmentPermission::TEMPLATES_IMPORT_EXPORT => ['dep' => ['dep-mw'], 'ga' => ['ga-mw'], 'admin' => false],
            DepartmentPermission::WORKSHOP_MANAGE => $mwDc + ['admin' => false],
            DepartmentPermission::WORKSHOP_PHOTOS_UPLOAD => $mwDc + ['admin' => false],
            DepartmentPermission::ISSUE_PHOTOS_MANAGE => $mwDc + ['admin' => false],
            DepartmentPermission::PRINT_CATALOG_MANAGE => $mwDc + ['admin' => false],
            DepartmentPermission::DISPLAYS_MANAGE => $mwDc + ['admin' => false],
            // Lager-Geräte (Entscheid PO, 2026-12-17): koppeln nur mw/dc, nutzen alle Lagerrollen; Admins nicht automatisch.
            DepartmentPermission::WAREHOUSE_DEVICES_MANAGE => $mwDc + ['admin' => false],
            DepartmentPermission::WAREHOUSE_DEVICES_USE => [
                'dep' => ['dep-mw', 'dep-dc'],
                'ga' => ['ga-mw', 'ga-cmw', 'ga-dc', 'ga-lw', 'ga-clw'],
                'admin' => false,
            ],
            // Aktivitäten: alle Aktivitäten des Departments sehen und verwalten, externe anlegen
            DepartmentPermission::ACTIVITIES_MANAGE_ALL => $mwDc + ['admin' => false],
            DepartmentPermission::ACTIVITIES_CREATE_CAMP_EVENT => [
                'dep' => ['dep-mw', 'dep-dc', 'dep-l1', 'dep-l2', 'dep-l3'],
                'ga' => ['ga-mw', 'ga-dc'],
                'admin' => false,
            ],
            DepartmentPermission::ACTIVITIES_SELECT_GROUP_LEVEL => [
                'dep' => ['dep-mw', 'dep-dc', 'dep-l1', 'dep-l2', 'dep-l3'],
                'ga' => ['ga-mw', 'ga-dc'],
                'admin' => false,
            ],
        ];
    }

    /**
     * @return list<string>
     */
    public static function rolesFor(string $permission, bool $grossanlass): array
    {
        $row = self::all()[$permission] ?? throw new \InvalidArgumentException('Unbekanntes Recht: ' . $permission);

        return $row[$grossanlass ? 'ga' : 'dep'];
    }

    /** Die Rolle bestimmt über ihr Präfix (`dep-`/`ga-`), in welchem Bereich sie gilt; fremde oder alte Kürzel erhalten nie ein Recht. */
    public static function allows(?string $role, string $permission): bool
    {
        if ($role === null) {
            return false;
        }
        $grossanlass = str_starts_with($role, 'ga-');

        return \in_array($role, self::rolesFor($permission, $grossanlass), true);
    }

    public static function adminScopeGrants(string $permission): bool
    {
        return (self::all()[$permission] ?? throw new \InvalidArgumentException('Unbekanntes Recht: ' . $permission))['admin'];
    }

    /**
     * Rechte, die ein Admin im Scope ohne Mitgliedschaft hat (sortiert).
     *
     * @return list<string>
     */
    public static function adminScopePermissions(): array
    {
        $permissions = array_keys(array_filter(self::all(), static fn (array $row): bool => $row['admin']));
        sort($permissions);

        return $permissions;
    }
}
