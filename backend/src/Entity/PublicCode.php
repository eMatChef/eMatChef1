<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'public_code')]
#[ORM\Index(name: 'idx_public_code_entity', columns: ['entity_type', 'entity_id'])]
#[ORM\UniqueConstraint(name: 'uq_public_code_active_per_entity', columns: ['entity_type', 'entity_id', 'department_id'], options: ['where' => "((status)::text = 'active'::text)"])]
#[ORM\Index(name: 'idx_public_code_department_type', columns: ['department_id', 'entity_type'])]
class PublicCode
{
    public const STATUS_ACTIVE = 'active';
    public const STATUS_REVOKED = 'revoked';
    public const STATUS_INACTIVE = 'inactive';

    public const TYPE_GA_PLACE = 'ga_place';
    public const TYPE_GA_PACK = 'ga_pack';
    public const TYPE_GA_USER_CARD = 'ga_user_card';
    /** Weiterverkaufs-Angebot am Anlass (Shop-Adresse, QR-Aktion «gehört X»). */
    public const TYPE_OFFER = 'offer';

    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 25)]
    #[ORM\GeneratedValue(strategy: 'NONE')]
    private ?string $id = null;

    #[ORM\Column(name: 'entity_type', type: 'string', length: 32)]
    private string $entityType;

    #[ORM\Column(name: 'entity_id', type: 'string', length: 25)]
    private string $entityId;

    #[ORM\Column(name: 'department_id', type: 'string', length: 25)]
    private string $departmentId;

    #[ORM\Column(name: 'public_code', type: 'string', length: 18, unique: true)]
    private string $publicCode;

    #[ORM\Column(name: 'is_public', type: 'boolean', options: ['default' => true])]
    private bool $isPublic = true;

    /** active, revoked (verloren/missbraucht: «nicht mehr gültig»), inactive (Objekt gelöscht: «nicht mehr aktiv»). */
    #[ORM\Column(type: 'string', length: 16, options: ['default' => self::STATUS_ACTIVE])]
    private string $status = self::STATUS_ACTIVE;

    /** Überführte Charge: alter Code leitet auf diesen Code weiter. */
    #[ORM\Column(name: 'redirect_to_code', type: 'string', length: 18, nullable: true)]
    private ?string $redirectToCode = null;

    #[ORM\Column(type: 'integer', options: ['default' => 1])]
    private int $version = 1;

    #[ORM\Column(name: 'created_at', type: 'datetime')]
    private \DateTime $createdAt;

    #[ORM\Column(name: 'created_by_user_id', type: 'string', length: 25, nullable: true)]
    private ?string $createdByUserId = null;

    #[ORM\Column(name: 'revoked_at', type: 'datetime', nullable: true)]
    private ?\DateTime $revokedAt = null;

    #[ORM\Column(name: 'expires_at', type: 'datetime', nullable: true)]
    private ?\DateTime $expiresAt = null;

    #[ORM\Column(name: 'last_scanned_at', type: 'datetime', nullable: true)]
    private ?\DateTime $lastScannedAt = null;

    #[ORM\Column(name: 'scan_count', type: 'integer', options: ['default' => 0])]
    private int $scanCount = 0;

    public function __construct()
    {
        $this->createdAt = new \DateTime();
    }

    public function getId(): ?string
    {
        return $this->id;
    }

    public function setId(string $id): self
    {
        $this->id = $id;
        return $this;
    }

    public function getEntityType(): string
    {
        return $this->entityType;
    }

    public function setEntityType(string $entityType): self
    {
        $this->entityType = $entityType;
        return $this;
    }

    public function getEntityId(): string
    {
        return $this->entityId;
    }

    public function setEntityId(string $entityId): self
    {
        $this->entityId = $entityId;
        return $this;
    }

    public function getDepartmentId(): string
    {
        return $this->departmentId;
    }

    public function setDepartmentId(string $departmentId): self
    {
        $this->departmentId = $departmentId;
        return $this;
    }

    public function getPublicCode(): string
    {
        return $this->publicCode;
    }

    public function setPublicCode(string $publicCode): self
    {
        $this->publicCode = $publicCode;
        return $this;
    }

    public function getIsPublic(): bool
    {
        return $this->isPublic;
    }

    public function setIsPublic(bool $isPublic): self
    {
        $this->isPublic = $isPublic;
        return $this;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function setStatus(string $status): self
    {
        if (!in_array($status, [self::STATUS_ACTIVE, self::STATUS_REVOKED, self::STATUS_INACTIVE], true)) {
            throw new \InvalidArgumentException('Unbekannter Status: ' . $status);
        }
        $this->status = $status;
        return $this;
    }

    public function getIsActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function setIsActive(bool $isActive): self
    {
        $this->status = $isActive ? self::STATUS_ACTIVE : self::STATUS_INACTIVE;
        return $this;
    }

    public function getRedirectToCode(): ?string
    {
        return $this->redirectToCode;
    }

    public function setRedirectToCode(?string $redirectToCode): self
    {
        $this->redirectToCode = $redirectToCode;
        return $this;
    }

    public function getVersion(): int
    {
        return $this->version;
    }

    public function setVersion(int $version): self
    {
        $this->version = $version;
        return $this;
    }

    public function getCreatedAt(): \DateTime
    {
        return $this->createdAt;
    }

    public function getCreatedByUserId(): ?string
    {
        return $this->createdByUserId;
    }

    public function setCreatedByUserId(?string $createdByUserId): self
    {
        $this->createdByUserId = $createdByUserId;
        return $this;
    }

    public function getRevokedAt(): ?\DateTime
    {
        return $this->revokedAt;
    }

    public function setRevokedAt(?\DateTime $revokedAt): self
    {
        $this->revokedAt = $revokedAt;
        return $this;
    }

    public function getExpiresAt(): ?\DateTime
    {
        return $this->expiresAt;
    }

    public function setExpiresAt(?\DateTime $expiresAt): self
    {
        $this->expiresAt = $expiresAt;
        return $this;
    }

    public function getLastScannedAt(): ?\DateTime
    {
        return $this->lastScannedAt;
    }

    public function setLastScannedAt(?\DateTime $lastScannedAt): self
    {
        $this->lastScannedAt = $lastScannedAt;
        return $this;
    }

    public function getScanCount(): int
    {
        return $this->scanCount;
    }

    public function setScanCount(int $scanCount): self
    {
        $this->scanCount = $scanCount;
        return $this;
    }
}

