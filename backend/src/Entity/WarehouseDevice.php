<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Gekoppeltes Lager-Gerät auf `devices.` (Handy, Handheld, Lager-PC), gebunden an genau ein Department.
 * Ohne gültiges Geräte-Credential gibt es auf `devices.` kein Entsperren mit PIN (Entscheid PO, 2026-12-17).
 * Das Credential liegt nur als SHA-256-Hash in der Datenbank.
 */
#[ORM\Entity]
#[ORM\Table(name: 'warehouse_device')]
#[ORM\Index(name: 'idx_warehouse_device_department', columns: ['department_id', 'revoked_at'])]
class WarehouseDevice
{
    public const APPROVAL_DAYS = 90;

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

    #[ORM\Column(name: 'expires_at', type: 'datetime')]
    private \DateTimeInterface $expiresAt;

    #[ORM\Column(name: 'last_seen_at', type: 'datetime', nullable: true)]
    private ?\DateTimeInterface $lastSeenAt = null;

    #[ORM\Column(name: 'last_unlock_user_id', type: 'string', length: 25, nullable: true)]
    private ?string $lastUnlockUserId = null;

    #[ORM\Column(name: 'last_unlock_at', type: 'datetime', nullable: true)]
    private ?\DateTimeInterface $lastUnlockAt = null;

    #[ORM\Column(name: 'revoked_at', type: 'datetime', nullable: true)]
    private ?\DateTimeInterface $revokedAt = null;

    public function __construct(string $departmentId, string $name, string $credentialHash, ?string $createdByUserId)
    {
        $this->departmentId = $departmentId;
        $this->name = $name;
        $this->credentialHash = $credentialHash;
        $this->createdByUserId = $createdByUserId;
        $this->createdAt = new \DateTime();
        $this->expiresAt = new \DateTime('+' . self::APPROVAL_DAYS . ' days');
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

    public function getExpiresAt(): \DateTimeInterface
    {
        return $this->expiresAt;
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

    public function getLastUnlockUserId(): ?string
    {
        return $this->lastUnlockUserId;
    }

    public function getLastUnlockAt(): ?\DateTimeInterface
    {
        return $this->lastUnlockAt;
    }

    public function recordUnlock(string $userId): self
    {
        $this->lastUnlockUserId = $userId;
        $this->lastUnlockAt = new \DateTime();
        $this->lastSeenAt = $this->lastUnlockAt;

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
        return $this->revokedAt === null && $this->expiresAt > new \DateTime();
    }
}
