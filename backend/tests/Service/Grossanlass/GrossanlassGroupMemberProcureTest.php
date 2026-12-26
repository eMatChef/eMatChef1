<?php

declare(strict_types=1);

namespace App\Tests\Service\Grossanlass;

use App\Entity\Department;
use App\Entity\Group;
use App\Entity\GroupMembership;
use App\Entity\User;
use App\Service\Grossanlass\GrossanlassAccessService;
use App\Service\Grossanlass\GrossanlassDependencyService;
use App\Service\Grossanlass\GrossanlassGroupService;
use App\Service\Grossanlass\GrossanlassOrderAcceptanceService;
use App\Service\Grossanlass\GrossanlassOrderArchiveService;
use App\Service\Grossanlass\GrossanlassPlaceService;
use App\Service\Grossanlass\GrossanlassProcurementProgress;
use App\Service\GroupAccessService;
use App\Service\GroupHierarchyService;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;

/** Beschaffungsrecht weitergeben (Entscheid PO, 2026-12-21): wer in der Gruppe beschaffen darf, setzt nur `can_procure`. */
final class GrossanlassGroupMemberProcureTest extends TestCase
{
    private Department $department;
    private Group $own;
    private Group $foreign;
    private User $delegate;
    private User $logistics;
    private GroupMembership $target;

    protected function setUp(): void
    {
        $this->department = (new Department())->setId('dept000000ga')->setName('GA')->setIsGrossanlass(true);
        $this->own = (new Group())->setId('grp000000own')->setName('Bau')->setDepartment($this->department);
        $this->foreign = (new Group())->setId('grp0000other')->setName('Fremd')->setDepartment($this->department);
        $this->delegate = (new User())->setId('usr00000dele');
        $this->logistics = (new User())->setId('usr000000lw0');
        $this->target = (new GroupMembership())->setUser((new User())->setId('usr00000targ'))->setGroup($this->own);
    }

    public function testDelegateGrantsCanProcureInOwnGroup(): void
    {
        $result = $this->service()->updateMember($this->department, $this->delegate, $this->own, 'usr00000targ', ['can_procure' => true]);

        self::assertTrue($result['can_procure']);
        self::assertTrue($this->target->getCanProcure());
    }

    public function testDelegateIsRefusedInForeignGroup(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->service()->updateMember($this->department, $this->delegate, $this->foreign, 'usr00000targ', ['can_procure' => true]);
    }

    public function testDelegateMayNotChangeRoleOrPrimary(): void
    {
        foreach ([['role' => 'leader'], ['can_procure' => true, 'role' => 'leader'], ['can_procure' => true, 'is_primary' => true]] as $data) {
            try {
                $this->service()->updateMember($this->department, $this->delegate, $this->own, 'usr00000targ', $data);
                self::fail('ohne Fehler: ' . json_encode($data));
            } catch (\RuntimeException) {
                self::assertSame('member', $this->target->getRole());
                self::assertFalse($this->target->getCanProcure());
            }
        }
    }

    public function testLogisticsWithoutCanProcureIsRefused(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->service()->updateMember($this->department, $this->logistics, $this->own, 'usr00000targ', ['can_procure' => true]);
    }

    private function service(): GrossanlassGroupService
    {
        $memberships = $this->createStub(EntityRepository::class);
        $memberships->method('findOneBy')->willReturn($this->target);
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('getRepository')->willReturn($memberships);

        $access = $this->createStub(GrossanlassAccessService::class);
        $access->method('canManageGroupMembers')->willReturn(false);
        $access->method('canProcureInGroup')->willReturnCallback(
            fn (User $user, Department $d, Group $group): bool => $user === $this->delegate && $group === $this->own,
        );

        return new GrossanlassGroupService(
            $em,
            $access,
            $this->createStub(GroupAccessService::class),
            $this->createStub(GroupHierarchyService::class),
            $this->createStub(GrossanlassPlaceService::class),
            $this->createStub(GrossanlassProcurementProgress::class),
            $this->createStub(GrossanlassDependencyService::class),
            $this->createStub(GrossanlassOrderAcceptanceService::class),
            $this->createStub(GrossanlassOrderArchiveService::class),
        );
    }
}
