<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Einmalzugang für Helfer ohne Login: ein Link per Mail, 24 Stunden gültig und in dieser Zeit mehrfach nutzbar.
 * Gespeichert wird nur der Hash des Tokens; der Klartext existiert nur im Link der Mail.
 */
#[ORM\Entity]
#[ORM\Table(name: 'department_grossanlass_helper_access')]
#[ORM\UniqueConstraint(name: 'uniq_ga_helper_access_hash', columns: ['token_hash'])]
#[ORM\Index(name: 'idx_ga_helper_access_helper', columns: ['helper_id'])]
class DepartmentGrossanlassHelperAccess
{
    public const VALID_HOURS = 24;

    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 25)]
    private string $id;

    #[ORM\Column(name: 'department_id', type: 'string', length: 25)]
    private string $departmentId;

    #[ORM\Column(name: 'helper_id', type: 'string', length: 25)]
    private string $helperId;

    #[ORM\Column(name: 'token_hash', type: 'string', length: 64)]
    private string $tokenHash;

    #[ORM\Column(name: 'expires_at', type: 'datetime')]
    private \DateTime $expiresAt;

    #[ORM\Column(name: 'created_by_user_id', type: 'string', length: 25, nullable: true)]
    private ?string $createdByUserId;

    #[ORM\Column(name: 'last_used_at', type: 'datetime', nullable: true)]
    private ?\DateTime $lastUsedAt = null;

    #[ORM\Column(name: 'revoked_at', type: 'datetime', nullable: true)]
    private ?\DateTime $revokedAt = null;

    #[ORM\Column(name: 'created_at', type: 'datetime')]
    private \DateTime $createdAt;

    public function __construct(string $departmentId, string $helperId, string $tokenHash, ?string $createdByUserId)
    {
        $this->departmentId = $departmentId;
        $this->helperId = $helperId;
        $this->tokenHash = $tokenHash;
        $this->createdByUserId = $createdByUserId;
        $this->createdAt = new \DateTime();
        $this->expiresAt = new \DateTime('+' . self::VALID_HOURS . ' hours');
    }

    public function getId(): string { return $this->id; }
    public function setId(string $id): self { $this->id = $id; return $this; }
    public function getDepartmentId(): string { return $this->departmentId; }
    public function getHelperId(): string { return $this->helperId; }
    public function getExpiresAt(): \DateTime { return $this->expiresAt; }
    public function getLastUsedAt(): ?\DateTime { return $this->lastUsedAt; }
    public function getRevokedAt(): ?\DateTime { return $this->revokedAt; }

    public function isActive(\DateTime $now): bool
    {
        return $this->revokedAt === null && $this->expiresAt > $now;
    }

    public function touch(): void
    {
        $this->lastUsedAt = new \DateTime();
    }

    public function revoke(): void
    {
        $this->revokedAt ??= new \DateTime();
    }
}
