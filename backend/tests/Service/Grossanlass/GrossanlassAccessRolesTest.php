<?php

declare(strict_types=1);

namespace App\Tests\Service\Grossanlass;

use App\Entity\Department;
use App\Service\Grossanlass\GrossanlassAccessRoles;
use App\Service\Grossanlass\GrossanlassGmailAccountService;
use App\Service\MembershipRoleCatalog;
use PHPUnit\Framework\TestCase;

class GrossanlassAccessRolesTest extends TestCase
{
    public function testMailboxRoles(): void
    {
        self::assertTrue(GrossanlassAccessRoles::canWorkMailbox('mw'));
        self::assertTrue(GrossanlassAccessRoles::canWorkMailbox('cmw'));
        self::assertTrue(GrossanlassAccessRoles::canWorkMailbox('komm'));
        self::assertTrue(GrossanlassAccessRoles::canWorkMailbox('spon'));
        self::assertFalse(GrossanlassAccessRoles::canWorkMailbox('dc'));
        self::assertFalse(GrossanlassAccessRoles::canWorkMailbox('u'));
    }

    public function testManageStaffingDefaultsSwitchesAndHvAlways(): void
    {
        foreach (['hv', 'subhv', 'mw', 'dc'] as $role) {
            self::assertTrue(GrossanlassAccessRoles::canManageStaffing($role), $role);
        }
        self::assertFalse(GrossanlassAccessRoles::canManageStaffing('mw', false, true));
        self::assertTrue(GrossanlassAccessRoles::canManageStaffing('dc', false, true));
        self::assertTrue(GrossanlassAccessRoles::canManageStaffing('mw', true, false));
        self::assertFalse(GrossanlassAccessRoles::canManageStaffing('dc', true, false));
        foreach (['hv', 'subhv'] as $role) {
            self::assertTrue(GrossanlassAccessRoles::canManageStaffing($role, false, false), $role);
        }
        foreach (['cmw', 'bl', 'lw', 'komm', 'u', 'h', ''] as $role) {
            self::assertFalse(GrossanlassAccessRoles::canManageStaffing($role), $role);
        }
    }

    public function testCmwCannotStartWaveOrConnectOrSend(): void
    {
        self::assertTrue(GrossanlassAccessRoles::canTakeInquiry('cmw'));
        self::assertFalse(GrossanlassAccessRoles::canCreateMailDrafts('cmw'));
        self::assertFalse(GrossanlassAccessRoles::canSendMail('cmw'));
        self::assertFalse(GrossanlassAccessRoles::canConnectGmail('cmw'));
    }

    public function testKommCannotTake(): void
    {
        self::assertTrue(GrossanlassAccessRoles::canWorkMailbox('komm'));
        self::assertFalse(GrossanlassAccessRoles::canTakeInquiry('komm'));
        self::assertFalse(GrossanlassAccessRoles::canCreateMailDrafts('komm'));
    }

    public function testOkLeitungHasStructureNotGmailOrProcurement(): void
    {
        self::assertTrue(GrossanlassAccessRoles::canApproveEinsatz('dc'));
        self::assertTrue(GrossanlassAccessRoles::canSeeAnlassOverview('dc'));
        self::assertTrue(GrossanlassAccessRoles::canManageStruktur('dc'));
        self::assertTrue(GrossanlassAccessRoles::canManageStruktur('mw'));
        self::assertFalse(GrossanlassAccessRoles::canManageStruktur('bl'));
        self::assertFalse(GrossanlassAccessRoles::canManageStruktur('komm'));
        self::assertFalse(GrossanlassAccessRoles::canWorkMailbox('dc'));
        self::assertFalse(GrossanlassAccessRoles::canConnectGmail('dc'));
        self::assertFalse(GrossanlassAccessRoles::canManageProcurement('dc'));
        self::assertFalse(GrossanlassAccessRoles::canReleaseTrip('dc'));
        self::assertTrue(GrossanlassAccessRoles::submitsEinsatzDirectlyFree('dc'));
        self::assertFalse(GrossanlassAccessRoles::submitsEinsatzDirectlyFree('bl'));
        self::assertFalse(GrossanlassAccessRoles::submitsEinsatzDirectlyFree('u'));
        self::assertTrue(GrossanlassAccessRoles::isBereichsleitung('bl'));
        self::assertFalse(GrossanlassAccessRoles::isBereichsleitung('u'));
        self::assertFalse(GrossanlassAccessRoles::isBereichsleitung('dc'));
        self::assertFalse(GrossanlassAccessRoles::canSeeAnlassOverview('bl'));
        self::assertFalse(GrossanlassAccessRoles::canSeeAnlassOverview('u'));
        self::assertTrue(GrossanlassAccessRoles::canSeeMailSettings('dc'));
        self::assertTrue(GrossanlassAccessRoles::canSeeMailSettings('mw'));
        self::assertTrue(GrossanlassAccessRoles::canSeeMailSettings('komm'));
        self::assertFalse(GrossanlassAccessRoles::canSeeMailSettings('u'));
    }

    public function testMwOnlyMailCampaign(): void
    {
        self::assertTrue(GrossanlassAccessRoles::canCreateMailDrafts('mw'));
        self::assertTrue(GrossanlassAccessRoles::canSendMail('mw'));
        self::assertTrue(GrossanlassAccessRoles::canConnectGmail('mw'));
    }

    public function testTakeReplyKindsAreMailboxTakeNotWave(): void
    {
        self::assertContains('nehmen', GrossanlassGmailAccountService::TAKE_REPLY_KINDS);
        self::assertContains('nicht_genommen', GrossanlassGmailAccountService::TAKE_REPLY_KINDS);
        self::assertNotContains('praezisieren', GrossanlassGmailAccountService::TAKE_REPLY_KINDS);
        self::assertNotContains('nachfassen', GrossanlassGmailAccountService::TAKE_REPLY_KINDS);
        foreach (GrossanlassGmailAccountService::TAKE_REPLY_KINDS as $kind) {
            self::assertContains($kind, GrossanlassGmailAccountService::REPLY_KINDS);
        }
    }

    public function testGrossanlassAssignmentRanks(): void
    {
        self::assertTrue(MembershipRoleCatalog::canAssignLegacy('mw', 'cmw', true));
        self::assertTrue(MembershipRoleCatalog::canAssignLegacy('cmw', 'dc', true));
        self::assertTrue(MembershipRoleCatalog::canAssignLegacy('dc', 'cmw', true));
        self::assertTrue(MembershipRoleCatalog::canAssignLegacy('dc', 'dc', true));
        self::assertTrue(MembershipRoleCatalog::canAssignLegacy('dc', 'bl', true));
        self::assertTrue(MembershipRoleCatalog::canAssignLegacy('cmw', 'cmw', true));
        self::assertFalse(MembershipRoleCatalog::canAssignLegacy('dc', 'mw', true));
        self::assertFalse(MembershipRoleCatalog::canAssignLegacy('bl', 'u', true));
        self::assertFalse(MembershipRoleCatalog::canAssignLegacy('bl', 'dc', true));
        self::assertFalse(MembershipRoleCatalog::canAssignLegacy('komm', 'spon', true));
        self::assertTrue(MembershipRoleCatalog::canAssignLegacy('komm', 'u', true));
        foreach (['lw', 'clw'] as $role) {
            self::assertTrue(MembershipRoleCatalog::canAssignLegacy('mw', $role, true));
            self::assertTrue(MembershipRoleCatalog::canAssignLegacy('cmw', $role, true));
            self::assertTrue(MembershipRoleCatalog::canAssignLegacy('dc', $role, true));
            self::assertFalse(MembershipRoleCatalog::canAssignLegacy($role, 'dc', true));
            self::assertTrue(MembershipRoleCatalog::isAllowed((new Department())->setIsGrossanlass(true), $role));
            self::assertFalse(MembershipRoleCatalog::isAllowed(null, $role));
            self::assertFalse(GrossanlassAccessRoles::canWorkMailbox($role));
            self::assertFalse(GrossanlassAccessRoles::canTakeInquiry($role));
        }
        self::assertSame('lw', GrossanlassAccessRoles::normalize('logistikwart'));
        self::assertSame('clw', GrossanlassAccessRoles::normalize('co_logistikwart'));
        self::assertFalse(MembershipRoleCatalog::isAllowed(null, 'cmw'));
        self::assertFalse(MembershipRoleCatalog::isAllowed(null, 'bl'));
    }
}
