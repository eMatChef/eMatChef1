<?php

declare(strict_types=1);

namespace App\Tests\Service\Grossanlass;

use App\Entity\ActivityGrossanlassWishLine;
use App\Entity\Department;
use App\Entity\Group;
use App\Entity\Membership;
use App\Entity\User;
use App\Service\Grossanlass\GrossanlassWishService;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;

class GrossanlassWishOrganizerTest extends TestCase
{
    private function apply(ActivityGrossanlassWishLine $line, array $data, ?User $member = null): void
    {
        $dept = (new Department())->setId('dept1');
        $group = (new Group())->setId('grp1')->setDepartmentId('dept1');
        $repo = $this->createMock(EntityRepository::class);
        $repo->method('findOneBy')->willReturn($member ? new Membership() : null);
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('find')->willReturnCallback(static fn (string $class, string $id) => match (true) {
            $class === Group::class && $id === 'grp1' => $group,
            $class === User::class && $id === 'usr1' => $member,
            default => null,
        });
        $em->method('getRepository')->willReturn($repo);

        $service = (new \ReflectionClass(GrossanlassWishService::class))->newInstanceWithoutConstructor();
        $prop = new \ReflectionProperty(GrossanlassWishService::class, 'entityManager');
        $prop->setValue($service, $em);
        $method = new \ReflectionMethod(GrossanlassWishService::class, 'applyOrganizer');
        $method->invoke($service, $dept, $line, $data);
    }

    public function testSelfOrganizedDefaultsToOwnGroupAndPersonNeedsAGroup(): void
    {
        $own = (new Group())->setId('grp9')->setDepartmentId('dept1');
        $line = (new ActivityGrossanlassWishLine())->setGroup($own)->setSelfOrganized(true);
        $this->apply($line, []);
        self::assertSame('grp9', $line->getOrganizerGroupId());

        $central = new ActivityGrossanlassWishLine();
        $this->apply($central, ['organizer_group_id' => 'grp1']);
        self::assertSame('grp1', $central->getOrganizerGroupId());

        $this->expectException(\InvalidArgumentException::class);
        $this->apply(new ActivityGrossanlassWishLine(), ['organizer_user_id' => 'usr1'], (new User())->setId('usr1'));
    }

    public function testForeignGroupAndNonMemberAreRejected(): void
    {
        foreach ([['organizer_group_id' => 'other'], ['organizer_group_id' => 'grp1', 'organizer_user_id' => 'usr1']] as $bad) {
            try {
                $this->apply(new ActivityGrossanlassWishLine(), $bad, null);
                self::fail('muss abgelehnt werden');
            } catch (\InvalidArgumentException $e) {
                self::assertNotSame('', $e->getMessage());
            }
        }
    }
}
