<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\SupplierFavorite;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<SupplierFavorite>
 */
class SupplierFavoriteRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, SupplierFavorite::class);
    }

    public function findOne(string $departmentId, string $supplierCompanyId, string $ownerSide): ?SupplierFavorite
    {
        return $this->findOneBy([
            'departmentId' => $departmentId,
            'supplierCompanyId' => $supplierCompanyId,
            'ownerSide' => $ownerSide,
        ]);
    }

    /** @return list<string> */
    public function findCompanyIdsFavoredByDepartment(string $departmentId): array
    {
        return array_map(
            static fn (SupplierFavorite $f): string => $f->getSupplierCompanyId(),
            $this->findBy(['departmentId' => $departmentId, 'ownerSide' => SupplierFavorite::OWNER_DEPARTMENT]),
        );
    }

    /** @return array<string, SupplierFavorite> Firmen-ID → Favorit der Firmen, die dieses Department als Favorit haben */
    public function findFavoringCompanies(string $departmentId): array
    {
        $result = [];
        foreach ($this->findBy(['departmentId' => $departmentId, 'ownerSide' => SupplierFavorite::OWNER_SUPPLIER]) as $favorite) {
            $result[$favorite->getSupplierCompanyId()] = $favorite;
        }

        return $result;
    }

    /** @return list<SupplierFavorite> */
    public function findDepartmentsFavoredByCompany(string $supplierCompanyId): array
    {
        return $this->createQueryBuilder('f')
            ->innerJoin('f.department', 'd')
            ->addSelect('d')
            ->where('f.supplierCompanyId = :c')
            ->andWhere('f.ownerSide = :side')
            ->setParameter('c', $supplierCompanyId)
            ->setParameter('side', SupplierFavorite::OWNER_SUPPLIER)
            ->orderBy('d.name', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
