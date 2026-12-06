<?php

declare(strict_types=1);

namespace App\Tests\EventListener;

use App\Entity\Department;
use App\Entity\Membership;
use App\EventListener\MembershipRoleGuardSubscriber;
use App\Exception\InvalidMembershipRoleException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\PrePersistEventArgs;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MembershipRoleGuardSubscriberTest extends TestCase
{
    /** @return iterable<string, array{bool, string, bool}> */
    public static function cases(): iterable
    {
        yield 'dep-mw im Department' => [false, 'dep-mw', true];
        yield 'ga-mw im GA' => [true, 'ga-mw', true];
        yield 'ga-b im GA' => [true, 'ga-b', true];
        yield 'ga-mw im Department' => [false, 'ga-mw', false];
        yield 'dep-mw im GA' => [true, 'dep-mw', false];
        yield 'alter Code mw' => [false, 'mw', false];
        yield 'alter Code u im GA' => [true, 'u', false];
        yield 'Admin-Kürzel org' => [false, 'org', false];
        yield 'l2 im GA' => [true, 'dep-l2', false];
    }

    #[DataProvider('cases')]
    public function testOnlyRolesOfTheDepartmentTypeAreWritable(bool $grossanlass, string $role, bool $valid): void
    {
        $membership = (new Membership())
            ->setDepartment((new Department())->setId('dept000000g1')->setIsGrossanlass($grossanlass))
            ->setRole($role);
        if (!$valid) {
            $this->expectException(InvalidMembershipRoleException::class);
        }
        (new MembershipRoleGuardSubscriber())->prePersist(new PrePersistEventArgs($membership, $this->createStub(EntityManagerInterface::class)));
        $this->addToAssertionCount(1);
    }
}
