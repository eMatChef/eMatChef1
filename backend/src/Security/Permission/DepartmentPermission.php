<?php

declare(strict_types=1);

namespace App\Security\Permission;

/**
 * Berechtigungsschlüssel für Department-Funktionen. Wer sie hat, steht in {@see DepartmentPermissionMatrix}.
 */
final class DepartmentPermission
{
    public const DEPARTMENT_MANAGE = 'department.manage';
    public const MEMBERS_MANAGE = 'members.manage';
    public const GROUPS_MANAGE_ALL = 'groups.manage_all';
    public const JOIN_REQUESTS_MANAGE = 'join_requests.manage';
    public const INVENTORY_MANAGE = 'inventory.manage';
    public const REPAIR_TEMPLATES_MANAGE = 'repair_templates.manage';
    public const CALENDAR_MANAGE = 'calendar.manage';
    public const DEPARTMENT_INBOX_MANAGE = 'department_inbox.manage';
    public const FOUND_ITEMS_MANAGE = 'found_items.manage';
    public const ACCOUNTING_MANAGE = 'accounting.manage';
    public const ACCOUNTING_VIEW = 'accounting.view';
    public const ADDRESSES_MANAGE = 'addresses.manage';
    public const SUPPLIER_SHOP_USE = 'supplier_shop.use';
    public const SUPPLIER_DELIVERIES_VIEW = 'supplier_deliveries.view';
    public const MATERIAL_PHOTOS_MANAGE = 'material.photos.manage';
    public const MATERIAL_IMPORT = 'material.import';
    public const TEMPLATES_IMPORT_EXPORT = 'templates.import_export';
    public const WORKSHOP_MANAGE = 'workshop.manage';
    public const WORKSHOP_PHOTOS_UPLOAD = 'workshop.photos.upload';
    public const ISSUE_PHOTOS_MANAGE = 'issue.photos.manage';
    public const PRINT_CATALOG_MANAGE = 'print_catalog.manage';
    public const DISPLAYS_MANAGE = 'displays.manage';

    /**
     * @return list<string>
     */
    public static function all(): array
    {
        return array_values((new \ReflectionClass(self::class))->getConstants());
    }
}
