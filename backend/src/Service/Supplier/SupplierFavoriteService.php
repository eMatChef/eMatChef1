<?php

declare(strict_types=1);

namespace App\Service\Supplier;

use App\Entity\Department;
use App\Entity\SupplierCompany;
use App\Entity\SupplierFavorite;
use App\Entity\User;
use App\Repository\SupplierFavoriteRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Favoriten Verein ↔ Firma (docs/supplier/reparaturen-firmen.md, 4.1). Jede Seite markiert für sich; die Gegenrichtung
 * wird der anderen Seite nie zurückgegeben. Berechtigung prüft der Controller (MW/DC bzw. Firmen-Admin).
 */
class SupplierFavoriteService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private SupplierFavoriteRepository $favoriteRepository,
    ) {
    }

    /** Verein markiert eine aktive Reparaturfirma als Favorit oder entfernt sie. */
    public function setDepartmentFavorite(string $departmentId, string $companyId, bool $favorite, ?User $user): void
    {
        $company = $this->requireCompany($companyId);
        if ($favorite && !$this->isActiveRepairCompany($company)) {
            throw new \InvalidArgumentException('Nur aktive Firmen mit Reparaturangebot können Favorit sein');
        }
        $this->toggle($this->requireDepartment($departmentId), $company, SupplierFavorite::OWNER_DEPARTMENT, $favorite, $user);
    }

    /** Firma markiert ein Department als Favorit oder entfernt es. */
    public function setSupplierFavorite(string $companyId, string $departmentId, bool $favorite, ?User $user): void
    {
        $this->toggle($this->requireDepartment($departmentId), $this->requireCompany($companyId), SupplierFavorite::OWNER_SUPPLIER, $favorite, $user);
    }

    /** @return list<array{id: string, name: string, organisation_name: string}> */
    public function listSupplierFavoriteDepartments(string $companyId): array
    {
        return array_map(static function (SupplierFavorite $f): array {
            $d = $f->getDepartment();

            return [
                'id' => (string) $d->getId(),
                'name' => $d->getName(),
                'organisation_name' => $d->getOrganisation()->getName(),
            ];
        }, $this->favoriteRepository->findDepartmentsFavoredByCompany($companyId));
    }

    /**
     * Firmenauswahl im Werkstatt-Dialog: aktive Reparaturfirmen, Favoriten des Departments zuerst. Firmen mit
     * «nur Aufträge von Favoriten», die das Department nicht als Favorit haben, fehlen (sie würden ablehnen).
     *
     * @param list<SupplierCompany> $companies
     *
     * @return list<array{id: string, name: string, manufacturer_key: ?string, is_favorite: bool}>
     */
    public function rankRepairCompaniesForDepartment(array $companies, string $departmentId): array
    {
        $favoriteIds = array_flip($this->favoriteRepository->findCompanyIdsFavoredByDepartment($departmentId));
        $favoringIds = array_flip($this->favoriteRepository->findCompanyIdsFavoringDepartment($departmentId));

        $items = [];
        foreach ($companies as $company) {
            $id = (string) $company->getId();
            if (!$this->isActiveRepairCompany($company)) {
                continue;
            }
            if ($company->isOnlyFavoriteOrders() && !isset($favoringIds[$id])) {
                continue;
            }
            $items[] = [
                'id' => $id,
                'name' => $company->getName(),
                'manufacturer_key' => $company->getManufacturerKey(),
                'is_favorite' => isset($favoriteIds[$id]),
            ];
        }

        usort($items, static fn (array $a, array $b): int => [$b['is_favorite'], mb_strtolower($a['name'])]
            <=> [$a['is_favorite'], mb_strtolower($b['name'])]);

        return $items;
    }

    /** Nimmt die Firma Aufträge dieses Departments an? (Einstellung «nur Aufträge von meinen Favoriten») */
    public function acceptsOrdersFrom(SupplierCompany $company, string $departmentId): bool
    {
        if (!$company->isOnlyFavoriteOrders()) {
            return true;
        }

        return $this->favoriteRepository->findOne($departmentId, (string) $company->getId(), SupplierFavorite::OWNER_SUPPLIER) !== null;
    }

    private function toggle(Department $department, SupplierCompany $company, string $side, bool $favorite, ?User $user): void
    {
        $existing = $this->favoriteRepository->findOne((string) $department->getId(), (string) $company->getId(), $side);
        if ($favorite && $existing === null) {
            $this->entityManager->persist(new SupplierFavorite($department, $company, $side, $user));
        } elseif (!$favorite && $existing !== null) {
            $this->entityManager->remove($existing);
        }
        $this->entityManager->flush();
    }

    private function isActiveRepairCompany(SupplierCompany $company): bool
    {
        return $company->getStatus() === SupplierCompany::STATUS_ACTIVE
            && $company->hasCapability(SupplierCompany::CAPABILITY_REPAIRS);
    }

    private function requireCompany(string $companyId): SupplierCompany
    {
        $company = $this->entityManager->find(SupplierCompany::class, $companyId);
        if (!$company instanceof SupplierCompany) {
            throw new \DomainException('Firma nicht gefunden');
        }

        return $company;
    }

    private function requireDepartment(string $departmentId): Department
    {
        $department = $this->entityManager->find(Department::class, $departmentId);
        if (!$department instanceof Department) {
            throw new \DomainException('Department nicht gefunden');
        }

        return $department;
    }
}
