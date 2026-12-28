<?php

declare(strict_types=1);

namespace App\Tests\Service\Security;

use App\Security\Permission\DepartmentPermission;
use App\Security\Permission\DepartmentPermissionMatrix;
use App\Service\MembershipRoleCatalog;
use PHPUnit\Framework\TestCase;

final class DepartmentPermissionMatrixTest extends TestCase
{
    public function testEveryPermissionHasARow(): void
    {
        $all = DepartmentPermission::all();
        self::assertCount(32, $all);
        self::assertEqualsCanonicalizing($all, array_keys(DepartmentPermissionMatrix::all()));
    }

    public function testRowsOnlyUseRolesOfTheirOwnArea(): void
    {
        foreach (DepartmentPermissionMatrix::all() as $permission => $row) {
            self::assertSame([], array_diff($row['dep'], MembershipRoleCatalog::DEPARTMENT_ROLES), "$permission dep");
            self::assertSame([], array_diff($row['ga'], MembershipRoleCatalog::GA_ROLES), "$permission ga");
        }
    }

    public function testSnapshot(): void
    {
        $lines = [];
        foreach (DepartmentPermissionMatrix::all() as $permission => $row) {
            $lines[] = sprintf('%s | %s | %s | %s', $permission, implode(',', $row['dep']), implode(',', $row['ga']), $row['admin'] ? 'admin' : '-');
        }
        self::assertSame([
            'department.manage | dep-mw,dep-dc | ga-mw,ga-cmw,ga-dc | admin',
            'department.data_reset | dep-mw,dep-dc | ga-mw,ga-dc | admin',
            'groups.view_all | dep-mw,dep-dc | ga-mw,ga-dc | admin',
            'members.manage | dep-mw,dep-dc | ga-mw,ga-cmw,ga-dc,ga-bl,ga-hv,ga-subhv | admin',
            'groups.manage_all | dep-mw,dep-dc | ga-mw,ga-cmw,ga-dc | admin',
            'join_requests.manage | dep-mw,dep-dc | ga-mw,ga-cmw,ga-dc,ga-clw | admin',
            'inventory.manage | dep-mw,dep-dc | ga-mw,ga-dc | -',
            'repair_templates.manage | dep-mw,dep-dc | ga-mw,ga-dc | -',
            'calendar.manage | dep-mw,dep-dc | ga-mw,ga-dc | -',
            'department_inbox.manage | dep-mw,dep-dc | ga-mw,ga-dc | -',
            'found_items.manage | dep-mw,dep-dc | ga-mw,ga-dc | -',
            'accounting.manage | dep-mw,dep-dc | ga-mw,ga-dc | -',
            'accounting.view | dep-mw,dep-dc,dep-l1,dep-l2,dep-l3 | ga-mw,ga-dc | -',
            'addresses.manage | dep-mw,dep-dc | ga-mw,ga-dc | -',
            'supplier_shop.use | dep-mw,dep-dc | ga-mw,ga-dc | -',
            'supplier_deliveries.view | dep-mw,dep-dc | ga-mw,ga-dc | -',
            'material.manage | dep-mw,dep-dc | ga-mw,ga-cmw,ga-dc,ga-komm,ga-spon,ga-lw,ga-clw,ga-bl,ga-hv,ga-subhv,ga-u,ga-b,ga-h | -',
            'material.ownership.change | dep-mw | ga-mw | -',
            'material.removal.book | dep-mw | ga-mw | -',
            'material.photos.manage | dep-mw,dep-dc | ga-mw,ga-dc | -',
            'material.import | dep-mw,dep-dc | ga-mw,ga-dc | -',
            'templates.import_export | dep-mw | ga-mw | -',
            'workshop.manage | dep-mw,dep-dc | ga-mw,ga-dc | -',
            'workshop.photos.upload | dep-mw,dep-dc | ga-mw,ga-dc | -',
            'issue.photos.manage | dep-mw,dep-dc | ga-mw,ga-dc | -',
            'print_catalog.manage | dep-mw,dep-dc | ga-mw,ga-dc | -',
            'displays.manage | dep-mw,dep-dc | ga-mw,ga-dc | -',
            'warehouse_devices.manage | dep-mw,dep-dc | ga-mw,ga-dc | -',
            'warehouse_devices.use | dep-mw,dep-dc | ga-mw,ga-cmw,ga-dc,ga-lw,ga-clw | -',
            'activities.manage_all | dep-mw,dep-dc | ga-mw,ga-dc | -',
            'activities.create_camp_event | dep-mw,dep-dc,dep-l1,dep-l2,dep-l3 | ga-mw,ga-dc | -',
            'activities.select_group_level | dep-mw,dep-dc,dep-l1,dep-l2,dep-l3 | ga-mw,ga-dc | -',
        ], $lines);
    }

    public function testUnknownPermissionThrows(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        DepartmentPermissionMatrix::rolesFor('nope', false);
    }

    public function testArchiveViewerHasNoRights(): void
    {
        foreach (DepartmentPermission::all() as $permission) {
            self::assertFalse(DepartmentPermissionMatrix::allows('ga-archiveviewer', $permission), $permission);
        }
        self::assertNotContains('ga-archiveviewer', DepartmentPermissionMatrix::BASIC_MEMBER_ROLES);
    }
}
