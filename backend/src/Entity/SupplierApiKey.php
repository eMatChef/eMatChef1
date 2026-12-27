<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Zugriffsschlüssel einer Firma für ihr eigenes Tool (docs/supplier/firmen-api.md). Der Klartext erscheint nur einmal bei der
 * Erstellung; gespeichert wird der SHA-256-Hash. Änderungen über die API laufen im Verlauf unter der Person, die ihn erstellt hat.
 */
#[ORM\Entity]
#[ORM\Table(name: 'supplier_api_key')]
#[ORM\UniqueConstraint(name: 'uniq_supplier_api_key_hash', columns: ['key_hash'])]
#[ORM\Index(name: 'idx_supplier_api_key_company', columns: ['supplier_company_id'])]
#[ORM\Index(name: 'idx_supplier_api_key_created_by', columns: ['created_by_user_id'])]
class SupplierApiKey
{
    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 25)]
    #[ORM\GeneratedValue(strategy: 'NONE')]
    private ?string $id = null;

    #[ORM\ManyToOne(targetEntity: SupplierCompany::class)]
    #[ORM\JoinColumn(name: 'supplier_company_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private SupplierCompany $supplierCompany;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'created_by_user_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private User $createdBy;

    #[ORM\Column(type: 'string', length: 120)]
    private string $name;

    #[ORM\Column(name: 'key_hash', type: 'string', length: 64)]
    private string $keyHash;

    #[ORM\Column(name: 'last_used_at', type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $lastUsedAt = null;

    #[ORM\Column(name: 'revoked_at', type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $revokedAt = null;

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    public function __construct(SupplierCompany $supplierCompany, User $createdBy, string $name, string $keyHash)
    {
        $this->supplierCompany = $supplierCompany;
        $this->createdBy = $createdBy;
        $this->name = $name;
        $this->keyHash = $keyHash;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?string { return $this->id; }
    public function setId(string $id): self { $this->id = $id; return $this; }
    public function getSupplierCompany(): SupplierCompany { return $this->supplierCompany; }
    public function getCreatedBy(): User { return $this->createdBy; }
    public function getName(): string { return $this->name; }
    public function getKeyHash(): string { return $this->keyHash; }
    public function getLastUsedAt(): ?\DateTimeImmutable { return $this->lastUsedAt; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    public function isActive(): bool { return $this->revokedAt === null; }
    public function touch(): void { $this->lastUsedAt = new \DateTimeImmutable(); }
    public function revoke(): void { $this->revokedAt ??= new \DateTimeImmutable(); }
}
