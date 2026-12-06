<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\Department;
use App\Exception\InvalidMembershipRoleException;
use App\Service\MembershipRoleCatalog;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MembershipRoleCatalogTest extends TestCase
{
    public function testRolesPerDepartmentType(): void
    {
        self::assertSame(['dep-mw', 'dep-dc', 'dep-l1', 'dep-l2', 'dep-l3', 'dep-u'], MembershipRoleCatalog::rolesFor(false));
        self::assertSame(
            ['ga-mw', 'ga-cmw', 'ga-dc', 'ga-komm', 'ga-spon', 'ga-lw', 'ga-clw', 'ga-bl', 'ga-hv', 'ga-subhv', 'ga-u', 'ga-b', 'ga-h', 'ga-archiveviewer'],
            MembershipRoleCatalog::rolesFor(true),
        );
    }

    #[DataProvider('mixedRoles')]
    public function testAssertAllowedRejectsRolesOfTheOtherAreaAndOldCodes(bool $grossanlass, string $role): void
    {
        $department = (new Department())->setIsGrossanlass($grossanlass);
        $this->expectException(InvalidMembershipRoleException::class);
        MembershipRoleCatalog::assertAllowed($department, $role);
    }

    /** @return iterable<string, array{bool, string}> */
    public static function mixedRoles(): iterable
    {
        yield 'GA-Rolle im Department' => [false, 'ga-mw'];
        yield 'Department-Rolle im GA' => [true, 'dep-mw'];
        yield 'alter Code' => [false, 'mw'];
        yield 'Adminrolle' => [true, 'org'];
        yield 'Leiter im GA' => [true, 'dep-l1'];
    }

    public function testAssertAllowedAcceptsOwnRoles(): void
    {
        MembershipRoleCatalog::assertAllowed((new Department())->setIsGrossanlass(true), 'ga-b');
        MembershipRoleCatalog::assertAllowed((new Department())->setIsGrossanlass(false), 'dep-l3');
        $this->addToAssertionCount(2);
    }

    public function testDepartmentAssignFollowsTheRank(): void
    {
        self::assertTrue(MembershipRoleCatalog::canAssign('dep-mw', 'dep-dc', false));
        self::assertTrue(MembershipRoleCatalog::canAssign('dep-dc', 'dep-u', false));
        self::assertFalse(MembershipRoleCatalog::canAssign('dep-dc', 'dep-mw', false));
        self::assertFalse(MembershipRoleCatalog::canAssign('dep-l1', 'dep-l1', false), 'gleicher Rang');
        self::assertFalse(MembershipRoleCatalog::canAssign('dep-u', 'dep-u', false));
        self::assertFalse(MembershipRoleCatalog::canAssign('dep-mw', 'ga-u', false), 'fremder Bereich');
    }

    /** @return iterable<string, array{string, list<string>}> */
    public static function gaAssignTable(): iterable
    {
        $all = MembershipRoleCatalog::GA_ROLES;
        yield 'ga-mw' => ['ga-mw', $all];
        yield 'ga-dc' => ['ga-dc', $all];
        yield 'ga-cmw' => ['ga-cmw', array_values(array_diff($all, ['ga-mw', 'ga-dc']))];
        yield 'ga-bl' => ['ga-bl', ['ga-u', 'ga-b', 'ga-archiveviewer']];
        yield 'ga-hv' => ['ga-hv', ['ga-h', 'ga-archiveviewer']];
        yield 'ga-subhv' => ['ga-subhv', ['ga-h', 'ga-archiveviewer']];
        // Entscheid PO, 2026-10-27: Archiv-Leser vergeben ga-mw bis ga-bl sowie ga-hv und ga-subhv, sonst keine Mitgliederverwaltung.
        foreach (['ga-komm', 'ga-spon', 'ga-lw', 'ga-clw'] as $role) {
            yield $role => [$role, ['ga-archiveviewer']];
        }
        foreach (['ga-u', 'ga-b', 'ga-h', 'ga-archiveviewer'] as $role) {
            yield $role => [$role, []];
        }
    }

    /** @param list<string> $expected */
    #[DataProvider('gaAssignTable')]
    public function testGaAssignmentMatchesTheDecidedTable(string $actor, array $expected): void
    {
        $assignable = array_values(array_filter(
            MembershipRoleCatalog::GA_ROLES,
            static fn (string $target): bool => MembershipRoleCatalog::canAssign($actor, $target, true),
        ));
        self::assertSame($expected, $assignable);
    }

    public function testGaActorFromTheWrongAreaAssignsNothing(): void
    {
        self::assertFalse(MembershipRoleCatalog::canAssign('dep-mw', 'ga-u', true));
        self::assertFalse(MembershipRoleCatalog::canAssign('mw', 'ga-u', true));
    }

    public function testLastMwAndDcAreProtectedAgainstRemovalByGaRoles(): void
    {
        foreach (['ga-mw', 'ga-dc'] as $role) {
            self::assertFalse(MembershipRoleCatalog::canRemoveHolder($role, 0, false), "letzter $role");
            self::assertTrue(MembershipRoleCatalog::canRemoveHolder($role, 1, false), "es bleibt ein $role");
            self::assertTrue(MembershipRoleCatalog::canRemoveHolder($role, 0, true), "Admin greift ein bei $role");
        }
        self::assertTrue(MembershipRoleCatalog::canRemoveHolder('ga-cmw', 0, false));
        self::assertTrue(MembershipRoleCatalog::canRemoveHolder('ga-u', 0, false));
    }

    public function testInputIsNormalizedButNeverQualified(): void
    {
        $plain = (new Department())->setIsGrossanlass(false);
        $ga = (new Department())->setIsGrossanlass(true);

        self::assertSame('ga-mw', MembershipRoleCatalog::normalizeInput(' GA-MW '));
        self::assertSame('', MembershipRoleCatalog::normalizeInput(''));
        self::assertSame('mw', MembershipRoleCatalog::normalizeInput('mw'));
        self::assertFalse(MembershipRoleCatalog::isAllowed($plain, 'mw'), 'Kurzform wird nicht mehr ergänzt');
        self::assertFalse(MembershipRoleCatalog::isAllowed($ga, 'mw'));
        self::assertTrue(MembershipRoleCatalog::isAllowed($ga, 'ga-mw'));
    }

    public function testRoleChiefIsProtectedAgainstRemovalUnlessAdmin(): void
    {
        self::assertFalse(MembershipRoleCatalog::canRemoveHolder('ga-lw', 2, false, true), 'Rollenchef bleibt, auch wenn andere die Rolle haben');
        self::assertTrue(MembershipRoleCatalog::canRemoveHolder('ga-lw', 2, true, true), 'Admin darf');
        self::assertTrue(MembershipRoleCatalog::canRemoveHolder('ga-lw', 2, false, false), 'gewöhnlicher Logistikwart');
    }
}
