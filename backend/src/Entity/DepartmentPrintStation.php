<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'department_print_station')]
#[ORM\Index(name: 'idx_print_station_department', columns: ['department_id', 'revoked_at'])]
class DepartmentPrintStation
{
    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 25)]
    private string $id;

    #[ORM\Column(name: 'department_id', type: 'string', length: 25)]
    private string $departmentId;

    #[ORM\Column(type: 'string', length: 120)]
    private string $name;

    #[ORM\Column(name: 'credential_hash', type: 'string', length: 64, options: ['fixed' => true])]
    private string $credentialHash;

    #[ORM\Column(name: 'created_by_user_id', type: 'string', length: 25, nullable: true)]
    private ?string $createdByUserId = null;

    #[ORM\Column(name: 'created_at', type: 'datetime')]
    private \DateTimeInterface $createdAt;

    #[ORM\Column(name: 'last_seen_at', type: 'datetime', nullable: true)]
    private ?\DateTimeInterface $lastSeenAt = null;

    #[ORM\Column(name: 'revoked_at', type: 'datetime', nullable: true)]
    private ?\DateTimeInterface $revokedAt = null;

    public function __construct(string $departmentId, string $name, string $credentialHash, ?string $createdByUserId)
    {
        $this->departmentId = $departmentId;
        $this->name = $name;
        $this->credentialHash = $credentialHash;
        $this->createdByUserId = $createdByUserId;
        $this->createdAt = new \DateTime();
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function setId(string $id): self
    {
        $this->id = $id;

        return $this;
    }

    public function getDepartmentId(): string
    {
        return $this->departmentId;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): self
    {
        $this->name = $name;

        return $this;
    }

    public function getCredentialHash(): string
    {
        return $this->credentialHash;
    }

    public function getCreatedByUserId(): ?string
    {
        return $this->createdByUserId;
    }

    public function getCreatedAt(): \DateTimeInterface
    {
        return $this->createdAt;
    }

    public function getLastSeenAt(): ?\DateTimeInterface
    {
        return $this->lastSeenAt;
    }

    public function touch(): self
    {
        $this->lastSeenAt = new \DateTime();

        return $this;
    }

    public function getRevokedAt(): ?\DateTimeInterface
    {
        return $this->revokedAt;
    }

    public function revoke(): self
    {
        $this->revokedAt ??= new \DateTime();

        return $this;
    }

    public function isActive(): bool
    {
        return $this->revokedAt === null;
    }
}