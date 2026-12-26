<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\SupplierFavoriteRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Favorit zwischen Verein (Department) und Firma, eine Zeile je Richtung (docs/supplier/reparaturen-firmen.md, 4.1).
 * Die andere Seite sieht nicht, dass sie Favorit ist.
 */
#[ORM\Entity(repositoryClass: SupplierFavoriteRepository::class)]
#[ORM\Table(name: 'supplier_favorite')]
class SupplierFavorite
{
    public const OWNER_DEPARTMENT = 'department';
    public const OWNER_SUPPLIER = 'supplier';

    #[ORM\Id]
    #[ORM\Column(name: 'department_id', type: 'string', length: 25)]
    private string $departmentId;

    #[ORM\Id]
    #[ORM\Column(name: 'supplier_company_id', type: 'string', length: 25)]
    private string $supplierCompanyId;

    #[ORM\Id]
    #[ORM\Column(name: 'owner_side', type: 'string', length: 20)]
    #[Assert\Choice(choices: [self::OWNER_DEPARTMENT, self::OWNER_SUPPLIER])]
    private string $ownerSide;

    #[ORM\ManyToOne(targetEntity: Department::class)]
    #[ORM\JoinColumn(name: 'department_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private Department $department;

    #[ORM\ManyToOne(targetEntity: SupplierCompany::class)]
    #[ORM\JoinColumn(name: 'supplier_company_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private SupplierCompany $supplierCompany;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'created_by', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?User $createdBy;

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    /** Rabatt der Firma auf ihre Reparaturpreise; nur bei OWNER_SUPPLIER. */
    #[ORM\Column(name: 'discount_percent', type: 'decimal', precision: 5, scale: 2, nullable: true)]
    private ?string $discountPercent = null;

    /** Vorschlag für das Kostendach neuer Reparaturaufträge (CHF); nur bei OWNER_SUPPLIER. */
    #[ORM\Column(name: 'default_cost_cap', type: 'decimal', precision: 10, scale: 2, nullable: true)]
    private ?string $defaultCostCap = null;

    public function __construct(Department $department, SupplierCompany $supplierCompany, string $ownerSide, ?User $createdBy = null)
    {
        if (!\in_array($ownerSide, [self::OWNER_DEPARTMENT, self::OWNER_SUPPLIER], true)) {
            throw new \InvalidArgumentException('Ungültige Seite: ' . $ownerSide);
        }
        $this->department = $department;
        $this->departmentId = (string) $department->getId();
        $this->supplierCompany = $supplierCompany;
        $this->supplierCompanyId = (string) $supplierCompany->getId();
        $this->ownerSide = $ownerSide;
        $this->createdBy = $createdBy;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getDepartmentId(): string
    {
        return $this->departmentId;
    }

    public function getDepartment(): Department
    {
        return $this->department;
    }

    public function getSupplierCompanyId(): string
    {
        return $this->supplierCompanyId;
    }

    public function getSupplierCompany(): SupplierCompany
    {
        return $this->supplierCompany;
    }

    public function getOwnerSide(): string
    {
        return $this->ownerSide;
    }

    public function getCreatedBy(): ?User
    {
        return $this->createdBy;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getDiscountPercent(): ?string
    {
        return $this->discountPercent;
    }

    public function setDiscountPercent(?string $discountPercent): self
    {
        $this->discountPercent = $discountPercent;

        return $this;
    }

    public function getDefaultCostCap(): ?string
    {
        return $this->defaultCostCap;
    }

    public function setDefaultCostCap(?string $defaultCostCap): self
    {
        $this->defaultCostCap = $defaultCostCap;

        return $this;
    }
}
