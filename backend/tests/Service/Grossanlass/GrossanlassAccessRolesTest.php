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
        self::assertTrue(GrossanlassAccessRoles::canConnectGmail('cmw'), 'jede Person verbindet ihr eigenes Postfach');
    }

    public function testTripReleaseIsLogisticsAndMaterialOnlyWhenOneRessort(): void
    {
        foreach (['lw', 'clw'] as $role) {
            self::assertTrue(GrossanlassAccessRoles::canReleaseTrip($role, true), $role);
            self::assertTrue(GrossanlassAccessRoles::canReleaseTrip($role, false), $role);
        }
        foreach (['mw', 'cmw'] as $role) {
            self::assertTrue(GrossanlassAccessRoles::canReleaseTrip($role, false), $role);
            self::assertFalse(GrossanlassAccessRoles::canReleaseTrip($role, true), $role);
        }
        foreach (['dc', 'bl', 'u', 'hv'] as $role) {
            self::assertFalse(GrossanlassAccessRoles::canReleaseTrip($role, false), $role);
        }
    }

    public function testLogisticsSeesStaffingOverviewButCannotManage(): void
    {
        foreach (['lw', 'clw'] as $role) {
            self::assertTrue(GrossanlassAccessRoles::canSeeStaffingOverview($role), $role);
            self::assertFalse(GrossanlassAccessRoles::canManageStaffing($role), $role);
        }
    }

    public function testEinsatzApprovalSplitsByKindWhenMaterialAndLogisticsAreSeparate(): void
    {
        foreach (['lw', 'clw'] as $role) {
            self::assertTrue(GrossanlassAccessRoles::canApproveEinsatz($role, true, true), $role);
            self::assertFalse(GrossanlassAccessRoles::canApproveEinsatz($role, false, true), $role);
        }
        foreach (['mw', 'cmw'] as $role) {
            self::assertTrue(GrossanlassAccessRoles::canApproveEinsatz($role, false, true), $role);
            self::assertFalse(GrossanlassAccessRoles::canApproveEinsatz($role, true, true), $role);
        }
        foreach (['mw', 'cmw', 'lw', 'clw'] as $role) {
            self::assertTrue(GrossanlassAccessRoles::canApproveEinsatz($role, true, false), $role);
            self::assertTrue(GrossanlassAccessRoles::canApproveEinsatz($role, false, false), $role);
        }
        foreach (['dc', 'hv', 'bl', 'u'] as $role) {
            self::assertFalse(GrossanlassAccessRoles::canApproveEinsatz($role, true, false), $role);
        }
        self::assertTrue(GrossanlassAccessRoles::canSeeAnlassOverview('lw'));
        self::assertFalse(GrossanlassAccessRoles::canSeeMailSettings('lw'));
    }

    public function testDriveCardCheckRoles(): void
    {
        foreach (['mw', 'cmw', 'lw', 'clw', 'dc', 'hv', 'subhv'] as $role) {
            self::assertTrue(GrossanlassAccessRoles::canVerifyDriveCard($role), $role);
        }
        foreach (['bl', 'komm', 'spon', 'u', 'b', 'h'] as $role) {
            self::assertFalse(GrossanlassAccessRoles::canVerifyDriveCard($role), $role);
        }
    }

    public function testKommCannotTake(): void
    {
        self::assertTrue(GrossanlassAccessRoles::canWorkMailbox('komm'));
        self::assertFalse(GrossanlassAccessRoles::canTakeInquiry('komm'));
        self::assertFalse(GrossanlassAccessRoles::canCreateMailDrafts('komm'));
    }

    public function testOkLeitungHasStructureNotGmailOrProcurement(): void
    {
        self::assertFalse(GrossanlassAccessRoles::canApproveEinsatz('dc'));
        self::assertTrue(GrossanlassAccessRoles::canSeeAnlassOverview('dc'));
        self::assertTrue(GrossanlassAccessRoles::canManageStruktur('dc'));
        self::assertTrue(GrossanlassAccessRoles::canManageStruktur('mw'));
        self::assertFalse(GrossanlassAccessRoles::canManageStruktur('bl'));
        self::assertFalse(GrossanlassAccessRoles::canManageStruktur('komm'));
        self::assertFalse(GrossanlassAccessRoles::canWorkMailbox('dc'));
        self::assertTrue(GrossanlassAccessRoles::canConnectGmail('dc'), 'jede Person darf ihr eigenes Postfach verbinden');
        self::assertFalse(GrossanlassAccessRoles::canManageProcurement('dc'));
        self::assertFalse(GrossanlassAccessRoles::canReleaseTrip('dc'));
        self::assertTrue(GrossanlassAccessRoles::submitsEinsatzDirectly('dc'));
        self::assertFalse(GrossanlassAccessRoles::submitsEinsatzDirectly('bl'));
        self::assertFalse(GrossanlassAccessRoles::submitsEinsatzDirectly('u'));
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

    public function testLogisticsRolesHaveNoMailboxRights(): void
    {
        foreach (['ga-lw', 'ga-clw'] as $role) {
            self::assertTrue(MembershipRoleCatalog::isAllowed((new Department())->setIsGrossanlass(true), $role));
            self::assertFalse(MembershipRoleCatalog::isAllowed(null, $role));
            self::assertFalse(GrossanlassAccessRoles::canWorkMailbox($role));
            self::assertFalse(GrossanlassAccessRoles::canTakeInquiry($role));
        }
        self::assertFalse(MembershipRoleCatalog::isAllowed(null, 'ga-cmw'));
    }

    public function testNormalizeStripsTheGaPrefixAndKeepsOtherAreasUnmatched(): void
    {
        self::assertSame('mw', GrossanlassAccessRoles::normalize('ga-mw'));
        self::assertSame('mw', GrossanlassAccessRoles::normalize(' GA-MW '));
        self::assertSame('mw', GrossanlassAccessRoles::normalize('mw'), 'idempotent');
        self::assertSame('dep-mw', GrossanlassAccessRoles::normalize('dep-mw'));
        self::assertFalse(GrossanlassAccessRoles::canSetup('dep-mw'));
        self::assertTrue(GrossanlassAccessRoles::canSetup('ga-mw'));
        self::assertTrue(GrossanlassAccessRoles::canSetup('ga-cmw'));
        self::assertFalse(GrossanlassAccessRoles::canSetup('ga-lw'));
    }

    /**
     * Rollenmatrix (A19): alle 14 GA-Rollen gegen jede Rollenprüfung. Die Soll-Mengen stehen in den Moduldokumenten
     * (knowledge/04_grossanlass/01, 04, 05, 07, 08); eine neue Rolle oder ein geändertes Recht muss hier bewusst eingetragen werden.
     */
    public function testRoleMatrixOfAllGaRoles(): void
    {
        $roles = ['mw', 'cmw', 'dc', 'lw', 'clw', 'hv', 'subhv', 'bl', 'komm', 'spon', 'u', 'b', 'h', 'archiveviewer'];
        $mailbox = ['mw', 'cmw', 'komm', 'spon'];
        $expected = [
            'canSetup' => [fn (string $r) => GrossanlassAccessRoles::canSetup($r), ['mw', 'cmw', 'dc']],
            'canReleaseSetup' => [fn (string $r) => GrossanlassAccessRoles::canReleaseSetup($r), ['mw', 'dc']],
            'canManageStaffing' => [fn (string $r) => GrossanlassAccessRoles::canManageStaffing($r), ['mw', 'dc', 'hv', 'subhv']],
            'canSeeStaffingOverview' => [fn (string $r) => GrossanlassAccessRoles::canSeeStaffingOverview($r), ['mw', 'cmw', 'dc', 'lw', 'clw', 'hv', 'subhv']],
            'canWorkMailbox' => [fn (string $r) => GrossanlassAccessRoles::canWorkMailbox($r), $mailbox],
            'canSeeCompanyContacts' => [fn (string $r) => GrossanlassAccessRoles::canSeeCompanyContacts($r), [...$mailbox, 'dc']],
            'canTakeInquiry' => [fn (string $r) => GrossanlassAccessRoles::canTakeInquiry($r), ['mw', 'cmw']],
            'canCreateMailDrafts' => [fn (string $r) => GrossanlassAccessRoles::canCreateMailDrafts($r), ['mw']],
            'canSendMail' => [fn (string $r) => GrossanlassAccessRoles::canSendMail($r), ['mw']],
            'canConnectGmail' => [fn (string $r) => GrossanlassAccessRoles::canConnectGmail($r), $roles],
            'canApproveEinsatz (gemeinsames Ressort)' => [fn (string $r) => GrossanlassAccessRoles::canApproveEinsatz($r), ['mw', 'cmw', 'lw', 'clw']],
            'canApproveEinsatz (getrennt, Material)' => [fn (string $r) => GrossanlassAccessRoles::canApproveEinsatz($r, false, true), ['mw', 'cmw']],
            'canApproveEinsatz (getrennt, Fahrzeug)' => [fn (string $r) => GrossanlassAccessRoles::canApproveEinsatz($r, true, true), ['lw', 'clw']],
            'submitsEinsatzDirectly' => [fn (string $r) => GrossanlassAccessRoles::submitsEinsatzDirectly($r), ['mw', 'cmw', 'lw', 'clw', 'dc']],
            'canReleaseTrip (gemeinsames Ressort)' => [fn (string $r) => GrossanlassAccessRoles::canReleaseTrip($r), ['mw', 'cmw', 'lw', 'clw']],
            'canReleaseTrip (getrennt)' => [fn (string $r) => GrossanlassAccessRoles::canReleaseTrip($r, true), ['lw', 'clw']],
            'canManageProcurement' => [fn (string $r) => GrossanlassAccessRoles::canManageProcurement($r), ['mw', 'cmw']],
            'canSeeAnlassOverview' => [fn (string $r) => GrossanlassAccessRoles::canSeeAnlassOverview($r), ['mw', 'cmw', 'dc', 'lw', 'clw']],
            'canManageStruktur' => [fn (string $r) => GrossanlassAccessRoles::canManageStruktur($r), ['mw', 'cmw', 'dc']],
            'canSeeMailSettings' => [fn (string $r) => GrossanlassAccessRoles::canSeeMailSettings($r), [...$mailbox, 'dc']],
            'canOperateAusgabe' => [fn (string $r) => GrossanlassAccessRoles::canOperateAusgabe($r), ['mw', 'cmw']],
            'canVerifyDriveCard' => [fn (string $r) => GrossanlassAccessRoles::canVerifyDriveCard($r), ['mw', 'cmw', 'lw', 'clw', 'dc', 'hv', 'subhv']],
            'canSeeDriveDetails' => [fn (string $r) => GrossanlassAccessRoles::canSeeDriveDetails($r), ['mw', 'cmw', 'lw', 'clw', 'dc']],
            'canManageDeskShift' => [fn (string $r) => GrossanlassAccessRoles::canManageDeskShift($r), ['mw', 'cmw', 'lw', 'clw']],
            'isBereichsleitung' => [fn (string $r) => GrossanlassAccessRoles::isBereichsleitung($r), ['bl']],
        ];
        $wrong = [];
        foreach ($expected as $name => [$check, $allowed]) {
            foreach ($roles as $role) {
                foreach ([$role, 'ga-' . $role] as $spelling) {
                    if ($check($spelling) !== in_array($role, $allowed, true)) {
                        $wrong[] = sprintf('%s für %s', $name, $spelling);
                    }
                }
            }
        }
        self::assertSame([], $wrong, implode("\n", $wrong));
    }
}
