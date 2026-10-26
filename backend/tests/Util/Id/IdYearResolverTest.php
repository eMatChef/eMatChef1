<?php

declare(strict_types=1);

namespace App\Tests\Util\Id;

use App\Entity\AccountingBooking;
use App\Entity\AccountingBudgetLine;
use App\Entity\Activity;
use App\Entity\ActivityItem;
use App\Entity\Department;
use App\Entity\DepartmentGrossanlassConfig;
use App\Entity\DepartmentGrossanlassPack;
use App\Entity\DepartmentGrossanlassPackLine;
use App\Entity\DepartmentGrossanlassTour;
use App\Entity\DepartmentGrossanlassTourStop;
use App\Entity\InventoryTask;
use App\Entity\SecurityAlertEvent;
use App\Service\Clock\BusinessClock;
use App\Util\Id\IdYearResolver;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\KernelInterface;

class IdYearResolverTest extends TestCase
{
    private Department $department;
    /** @var array<class-string, array<string, object>> */
    private array $store = [];

    protected function setUp(): void
    {
        $this->department = (new Department())->setId('dep000000001');
        $this->put(Department::class, 'dep000000001', $this->department);
    }

    public function testCreatedUsesBusinessClockOfDepartment(): void
    {
        // Demo-Uhr ein Jahr voraus: Entstehungsjahr folgt der Geschäftszeit, nicht der Systemzeit.
        $this->department->setDemoMode(true)->setDemoClockOffsetSeconds(366 * 86400);
        $task = (new InventoryTask())->setDepartment($this->department);

        self::assertSame((int) date('Y', time() + 366 * 86400), $this->resolver()->yearFor($task));
    }

    public function testCreatedWithoutDepartmentUsesRealTime(): void
    {
        self::assertSame((int) date('Y'), $this->resolver()->yearFor(new SecurityAlertEvent()));
    }

    public function testBookingUsesBookingDateAndBudgetYear(): void
    {
        $booking = (new AccountingBooking())->setDepartment($this->department)->setBookedAt(new \DateTimeImmutable('2025-12-31'));
        $line = (new AccountingBudgetLine())->setDepartment($this->department)->setCalendarYear(2028);

        self::assertSame(2025, $this->resolver()->yearFor($booking));
        self::assertSame(2028, $this->resolver()->yearFor($line));
    }

    public function testEventUsesPlannedEventStartIncludingParents(): void
    {
        $this->put(DepartmentGrossanlassConfig::class, 'dep000000001', $this->gaConfig('2027-07-24'));
        $pack = (new DepartmentGrossanlassPack())->setId('gpk000000001')->setDepartment($this->department);
        $line = (new DepartmentGrossanlassPackLine())->setPack($pack);
        $tour = (new DepartmentGrossanlassTour())->setId('gto000000001')->setDepartment($this->department);
        $this->put(DepartmentGrossanlassTour::class, 'gto000000001', $tour);
        $stop = (new DepartmentGrossanlassTourStop())->setTour($tour);

        self::assertSame(2027, $this->resolver()->yearFor($pack));
        self::assertSame(2027, $this->resolver()->yearFor($line));
        self::assertSame(2027, $this->resolver()->yearFor($stop));
    }

    public function testEventWithoutConfigThrows(): void
    {
        $this->expectException(\LogicException::class);
        $this->resolver()->yearFor((new DepartmentGrossanlassPack())->setDepartment($this->department));
    }

    public function testActivityYearFallsBackFromUsageToPlanningToCreation(): void
    {
        $activity = (new Activity())->setId('act000000001')->setDepartment($this->department);
        $item = (new ActivityItem())->setActivity($activity);
        self::assertSame((int) date('Y'), $this->resolver()->yearFor($item));

        $activity->setPlanningStart(new \DateTime('2029-03-01'));
        self::assertSame(2029, $this->resolver()->yearFor($item));

        $activity->setUsageStart(new \DateTime('2030-05-01'));
        self::assertSame(2030, $this->resolver()->yearFor($activity));
        self::assertSame(2030, $this->resolver()->yearFor($item));
    }

    public function testMasterDataHasNoYear(): void
    {
        $this->expectException(\LogicException::class);
        $this->resolver()->yearFor(new Department());
    }

    private function resolver(): IdYearResolver
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('find')->willReturnCallback(fn (string $class, mixed $id) => $this->store[$class][$id] ?? null);
        $em->method('getRepository')->willReturnCallback(function (string $class) {
            $repo = $this->createMock(EntityRepository::class);
            $repo->method('find')->willReturnCallback(fn (mixed $id) => $this->store[$class][$id] ?? null);

            return $repo;
        });
        $kernel = $this->createMock(KernelInterface::class);
        $kernel->method('getEnvironment')->willReturn('test');

        return new IdYearResolver(new BusinessClock($em, $kernel), $em);
    }

    private function gaConfig(string $start): DepartmentGrossanlassConfig
    {
        $config = $this->getMockBuilder(DepartmentGrossanlassConfig::class)->disableOriginalConstructor()->onlyMethods(['getPlannedEventStart'])->getMock();
        $config->method('getPlannedEventStart')->willReturn(new \DateTime($start));

        return $config;
    }

    private function put(string $class, string $id, object $entity): void
    {
        $this->store[$class][$id] = $entity;
    }
}
