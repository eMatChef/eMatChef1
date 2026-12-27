<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\SupplierMaterialTemplate;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<SupplierMaterialTemplate>
 */
class SupplierMaterialTemplateRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, SupplierMaterialTemplate::class);
    }

    /**
     * @return list<SupplierMaterialTemplate>
     */
    public function findByCompanyId(string $companyId): array
    {
        return $this->createQueryBuilder('t')
            ->where('t.supplierCompanyId = :companyId')
            ->setParameter('companyId', $companyId)
            ->orderBy('t.name', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function findOneByCompanyAndId(string $companyId, string $templateId): ?SupplierMaterialTemplate
    {
        return $this->createQueryBuilder('t')
            ->where('t.supplierCompanyId = :companyId')
            ->andWhere('t.id = :templateId')
            ->setParameter('companyId', $companyId)
            ->setParameter('templateId', $templateId)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * @return list<SupplierMaterialTemplate>
     */
    public function findShopVisibleByCompanyId(string $companyId, bool $forFavorite): array
    {
        return $this->createQueryBuilder('t')
            ->where('t.supplierCompanyId = :companyId')
            ->andWhere('t.isActive = true')
            ->andWhere('t.status = :status')
            ->andWhere('t.visibility IN (:visibilities)')
            ->setParameter('companyId', $companyId)
            ->setParameter('status', SupplierMaterialTemplate::STATUS_PUBLISHED)
            ->setParameter('visibilities', $forFavorite ? [SupplierMaterialTemplate::VISIBILITY_GLOBAL, SupplierMaterialTemplate::VISIBILITY_DEPARTMENTS] : [SupplierMaterialTemplate::VISIBILITY_GLOBAL])
            ->orderBy('t.name', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function findShopVisibleById(string $templateId): ?SupplierMaterialTemplate
    {
        return $this->createQueryBuilder('t')
            ->where('t.id = :templateId')
            ->andWhere('t.isActive = true')
            ->andWhere('t.status = :status')
            ->andWhere('t.visibility != :private')
            ->setParameter('templateId', $templateId)
            ->setParameter('status', SupplierMaterialTemplate::STATUS_PUBLISHED)
            ->setParameter('private', SupplierMaterialTemplate::VISIBILITY_PRIVATE)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * @return list<string>
     */
    public function findImportedLegacyIdsByCompanyId(string $companyId): array
    {
        $rows = $this->createQueryBuilder('t')
            ->select('t.legacyMaterialTemplateId')
            ->where('t.supplierCompanyId = :companyId')
            ->andWhere('t.legacyMaterialTemplateId IS NOT NULL')
            ->setParameter('companyId', $companyId)
            ->getQuery()
            ->getScalarResult();

        return array_values(array_filter(array_map(
            static fn (array $row) => (string) ($row['legacyMaterialTemplateId'] ?? ''),
            $rows
        )));
    }

    /**
     * @return list<SupplierMaterialTemplate>
     */
    public function findPendingGlobalReview(): array
    {
        return $this->createQueryBuilder('t')
            ->where('t.visibility = :global')
            ->andWhere('t.status = :pending')
            ->andWhere('t.isActive = true')
            ->setParameter('global', SupplierMaterialTemplate::VISIBILITY_GLOBAL)
            ->setParameter('pending', SupplierMaterialTemplate::STATUS_PENDING_REVIEW)
            ->orderBy('t.updatedAt', 'DESC')
            ->getQuery()
            ->getResult();
    }
}
