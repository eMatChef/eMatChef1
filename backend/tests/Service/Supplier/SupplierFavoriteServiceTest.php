<?php

declare(strict_types=1);

namespace App\Tests\Service\Supplier;

use App\Entity\Department;
use App\Entity\SupplierCompany;
use App\Entity\SupplierFavorite;
use App\Repository\SupplierFavoriteRepository;
use App\Service\Supplier\SupplierFavoriteService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

final class SupplierFavoriteServiceTest extends TestCase
{
    private const DEPT = 'de12345678901';

    private function company(string $id, string $name, bool $onlyFavorites = false, string $status = SupplierCompany::STATUS_ACTIVE, array $caps = [SupplierCompany::CAPABILITY_REPAIRS]): SupplierCompany
    {
        return (new SupplierCompany())->setId($id)->setName($name)->setStatus($status)->setCapabilities($caps)->setOnlyFavoriteOrders($onlyFavorites);
    }

    /** @param array<string, object> $entities */
    private function service(SupplierFavoriteRepository $repo, array $entities = [], ?EntityManagerInterface $em = null): SupplierFavoriteService
    {
        $em ??= $this->createMock(EntityManagerInterface::class);
        $em->method('find')->willReturnCallback(static fn (string $class, string $id): ?object => $entities[$id] ?? null);

        return new SupplierFavoriteService($em, $repo);
    }

    private function department(): Department
    {
        $d = $this->createMock(Department::class);
        $d->method('getId')->willReturn(self::DEPT);

        return $d;
    }

    public function testListPutsFavoritesFirstAndHidesOnlyFavoriteCompaniesThatDoNotFavorTheDepartment(): void
    {
        $repo = $this->createMock(SupplierFavoriteRepository::class);
        $repo->method('findCompanyIdsFavoredByDepartment')->willReturn(['sc3']);
        $favoring = (new SupplierFavorite($this->department(), $this->company('sc4', 'Gamma'), SupplierFavorite::OWNER_SUPPLIER))->setDefaultCostCap('250.00');
        $repo->method('findFavoringCompanies')->willReturn(['sc4' => $favoring]);

        $items = $this->service($repo)->rankRepairCompaniesForDepartment([
            $this->company('sc1', 'Alpha'),
            $this->company('sc2', 'Beta', onlyFavorites: true),
            $this->company('sc3', 'Zelt Zeta'),
            $this->company('sc4', 'Gamma', onlyFavorites: true),
            $this->company('sc5', 'Ohne Reparatur', caps: [SupplierCompany::CAPABILITY_CATALOG]),
            $this->company('sc6', 'Gesperrt', status: SupplierCompany::STATUS_SUSPENDED),
        ], self::DEPT);

        self::assertSame(['sc3', 'sc1', 'sc4'], array_column($items, 'id'));
        self::assertSame([true, false, false], array_column($items, 'is_favorite'));
        self::assertSame([null, null, '250.00'], array_column($items, 'default_cost_cap'));
    }

    public function testOnlyFavoriteOrdersBlocksDepartmentsTheCompanyDidNotMark(): void
    {
        $repo = $this->createMock(SupplierFavoriteRepository::class);
        $repo->method('findOne')->willReturnCallback(
            fn (string $d, string $c, string $side): ?SupplierFavorite => $c === 'sc2' && $side === SupplierFavorite::OWNER_SUPPLIER
                ? new SupplierFavorite($this->department(), $this->company('sc2', 'B', true), $side)
                : null,
        );
        $svc = $this->service($repo);

        self::assertTrue($svc->acceptsOrdersFrom($this->company('sc0', 'Offen'), self::DEPT));
        self::assertFalse($svc->acceptsOrdersFrom($this->company('sc1', 'Nur Favoriten', true), self::DEPT));
        self::assertTrue($svc->acceptsOrdersFrom($this->company('sc2', 'Favorit', true), self::DEPT));
    }

    public function testDepartmentCanOnlyMarkActiveRepairCompanies(): void
    {
        $repo = $this->createMock(SupplierFavoriteRepository::class);
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::never())->method('persist');
        $svc = $this->service($repo, [
            self::DEPT => $this->department(),
            'sc1' => $this->company('sc1', 'Gesperrt', status: SupplierCompany::STATUS_SUSPENDED),
        ], $em);

        $this->expectException(\InvalidArgumentException::class);
        $svc->setDepartmentFavorite(self::DEPT, 'sc1', true, null);
    }

    public function testMarkIsIdempotentAndUnmarkRemoves(): void
    {
        $existing = null;
        $repo = $this->createMock(SupplierFavoriteRepository::class);
        $repo->method('findOne')->willReturnCallback(static function () use (&$existing): ?SupplierFavorite {
            return $existing;
        });
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::once())->method('persist')->willReturnCallback(static function (object $f) use (&$existing): void {
            $existing = $f;
        });
        $em->expects(self::once())->method('remove');
        $svc = $this->service($repo, [self::DEPT => $this->department(), 'sc1' => $this->company('sc1', 'A')], $em);

        $svc->setDepartmentFavorite(self::DEPT, 'sc1', true, null);
        $svc->setDepartmentFavorite(self::DEPT, 'sc1', true, null);
        self::assertInstanceOf(SupplierFavorite::class, $existing);
        self::assertSame(SupplierFavorite::OWNER_DEPARTMENT, $existing->getOwnerSide());
        $svc->setDepartmentFavorite(self::DEPT, 'sc1', false, null);
    }

    public function testCompanyConditionsAreValidatedAndMissingFieldsStay(): void
    {
        $favorite = new SupplierFavorite($this->department(), $this->company('sc1', 'A'), SupplierFavorite::OWNER_SUPPLIER);
        $repo = $this->createMock(SupplierFavoriteRepository::class);
        $repo->method('findOne')->willReturn($favorite);
        $svc = $this->service($repo, [self::DEPT => $this->department(), 'sc1' => $this->company('sc1', 'A')]);

        $svc->setSupplierFavorite('sc1', self::DEPT, true, null, ['discount_percent' => '12.5', 'default_cost_cap' => 300]);
        self::assertSame(12.5, $svc->discountPercent('sc1', self::DEPT));
        $svc->setSupplierFavorite('sc1', self::DEPT, true, null, ['discount_percent' => '']);
        self::assertSame(0.0, $svc->discountPercent('sc1', self::DEPT));
        self::assertSame('300.00', $favorite->getDefaultCostCap());

        $this->expectException(\InvalidArgumentException::class);
        $svc->setSupplierFavorite('sc1', self::DEPT, true, null, ['discount_percent' => 101]);
    }

    public function testUnknownDepartmentOrCompanyIsNotFound(): void
    {
        $svc = $this->service($this->createMock(SupplierFavoriteRepository::class), ['sc1' => $this->company('sc1', 'A')]);

        $this->expectException(\DomainException::class);
        $svc->setSupplierFavorite('sc1', 'de-unbekannt', true, null);
    }
}
