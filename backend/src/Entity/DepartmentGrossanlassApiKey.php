<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Zugriffsschlüssel je Anlass für Fremdtools: darf ausschliesslich die Verfügbarkeit der Helfer dieses Anlasses
 * lesen und erfassen. Der Klartext erscheint nur einmal bei der Erstellung; gespeichert wird der SHA-256-Hash.
 */
#[ORM\Entity]
#[ORM\Table(name: 'department_grossanlass_api_key')]
#[ORM\UniqueConstraint(name: 'uniq_ga_api_key_hash', columns: ['key_hash'])]
#[ORM\Index(name: 'idx_ga_api_key_dept', columns: ['department_id'])]
class DepartmentGrossanlassApiKey
{
    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 25)]
    private string $id;

    #[ORM\Column(name: 'department_id', type: 'string', length: 25)]
    private string $departmentId;

    #[ORM\Column(type: 'string', length: 120)]
    private string $name;

    #[ORM\Column(name: 'key_hash', type: 'string', length: 64)]
    private string $keyHash;

    #[ORM\Column(name: 'created_by_user_id', type: 'string', length: 25, nullable: true)]
    private ?string $createdByUserId;

    #[ORM\Column(name: 'last_used_at', type: 'datetime', nullable: true)]
    private ?\DateTime $lastUsedAt = null;

    #[ORM\Column(name: 'revoked_at', type: 'datetime', nullable: true)]
    private ?\DateTime $revokedAt = null;

    #[ORM\Column(name: 'created_at', type: 'datetime')]
    private \DateTime $createdAt;

    public function __construct(string $departmentId, string $name, string $keyHash, ?string $createdByUserId)
    {
        $this->departmentId = $departmentId;
        $this->name = $name;
        $this->keyHash = $keyHash;
        $this->createdByUserId = $createdByUserId;
        $this->createdAt = new \DateTime();
    }

    public function getId(): string { return $this->id; }
    public function setId(string $id): self { $this->id = $id; return $this; }
    public function getDepartmentId(): string { return $this->departmentId; }
    public function getName(): string { return $this->name; }
    public function getLastUsedAt(): ?\DateTime { return $this->lastUsedAt; }
    public function getRevokedAt(): ?\DateTime { return $this->revokedAt; }
    public function getCreatedAt(): \DateTime { return $this->createdAt; }
    public function isActive(): bool { return $this->revokedAt === null; }
    public function touch(): void { $this->lastUsedAt = new \DateTime(); }
    public function revoke(): void { $this->revokedAt ??= new \DateTime(); }
}
