<?php

declare(strict_types=1);

namespace App\Tests\EventListener;

use App\Entity\AccountingBooking;
use App\Entity\Department;
use App\Entity\Group;
use App\Entity\UserDriveLicense;
use App\EventListener\IdGeneratorSubscriber;
use App\Service\Clock\BusinessClock;
use App\Util\Id\EntityIdFactory;
use App\Util\Id\IdRegistry;
use App\Util\Id\IdYearResolver;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\PrePersistEventArgs;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\KernelInterface;

class IdGeneratorSubscriberTest extends TestCase
{
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->em = $this->createMock(EntityManagerInterface::class);
    }

    private function subscriber(): IdGeneratorSubscriber
    {
        $kernel = $this->createMock(KernelInterface::class);
        $kernel->method('getEnvironment')->willReturn('test');

        return new IdGeneratorSubscriber(new EntityIdFactory(new IdYearResolver(new BusinessClock($this->em, $kernel), $this->em)));
    }

    private function persist(object $entity): void
    {
        $this->subscriber()->prePersist(new PrePersistEventArgs($entity, $this->em));
    }

    public function testAssignsRegistryIdWithoutYear(): void
    {
        $group = new Group();
        $this->persist($group);

        self::assertMatchesRegularExpression('/^' . IdRegistry::prefixFor(Group::class) . '[0-9a-hjkmnp-tv-z]{17}$/', $group->getId());
    }

    public function testAssignsYearFromRuleWhenRegistered(): void
    {
        $department = (new Department())->setId('dep00000000000000001');
        $booking = (new AccountingBooking())->setDepartment($department)->setBookedAt(new \DateTimeImmutable('2025-03-01'));
        $this->persist($booking);

        self::assertMatchesRegularExpression('/^' . IdRegistry::prefixFor(AccountingBooking::class) . '2025[0-9a-hjkmnp-tv-z]{13}$/', $booking->getId());
    }

    public function testKeepsExistingId(): void
    {
        $group = (new Group())->setId('grpfixed000000000001');
        $this->persist($group);

        self::assertSame('grpfixed000000000001', $group->getId());
    }

    public function testIgnoresEntitiesOutsideTheRegister(): void
    {
        $license = new UserDriveLicense();
        $this->persist($license);

        self::assertFalse(IdRegistry::has(UserDriveLicense::class));
    }

    public function testIdsAreUnique(): void
    {
        $seen = [];
        for ($i = 0; $i < 5000; ++$i) {
            $group = new Group();
            $this->persist($group);
            $seen[$group->getId()] = true;
        }

        self::assertCount(5000, $seen);
    }
}
