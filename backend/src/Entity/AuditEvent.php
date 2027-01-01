<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Nicht mehr beschrieben: Sicherheit steht seit Version20270101100000 in {@see LogSystemSecurity}, Mitgliedschaft und Department in
 * {@see LogDepMember}. Die alten Zeilen bleiben, IP und Browser werden weiter nach 90 Tagen geleert.
 */
#[ORM\Entity]
#[ORM\Table(name: 'audit_event')]
#[ORM\Index(name: 'idx_audit_entity', columns: ['entity_type', 'entity_id', 'created_at'])]
#[ORM\Index(name: 'idx_audit_actor', columns: ['actor_user_id', 'created_at'])]
#[ORM\Index(name: 'idx_audit_target', columns: ['target_user_id', 'created_at'])]
#[ORM\Index(name: 'idx_audit_department', columns: ['department_id', 'created_at'])]
#[ORM\Index(name: 'idx_audit_created', columns: ['created_at'])]
class AuditEvent
{
    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 25)]
    #[ORM\GeneratedValue(strategy: 'NONE')]
    private ?string $id = null;

    #[ORM\Column(name: 'entity_type', type: 'string', length: 40)]
    private string $entityType;

    #[ORM\Column(name: 'entity_id', type: 'string', length: 64)]
    private string $entityId;

    #[ORM\Column(type: 'string', length: 64)]
    private string $action;

    #[ORM\Column(name: 'actor_user_id', type: 'string', length: 25, nullable: true)]
    private ?string $actorUserId = null;

    #[ORM\Column(name: 'target_user_id', type: 'string', length: 25, nullable: true)]
    private ?string $targetUserId = null;

    #[ORM\Column(name: 'department_id', type: 'string', length: 25, nullable: true)]
    private ?string $departmentId = null;

    #[ORM\Column(type: 'json')]
    private array $changes = [];

    /** Nur serverseitig ermittelt (Trusted-Proxy-geprüft); nur bei Sicherheitsereignissen, nach der Aufbewahrungsfrist geleert. */
    #[ORM\Column(name: 'ip_address', type: 'string', length: 45, nullable: true)]
    private ?string $ipAddress = null;

    #[ORM\Column(name: 'user_agent', type: 'string', length: 255, nullable: true)]
    private ?string $userAgent = null;

    #[ORM\Column(name: 'created_at', type: 'datetime')]
    private \DateTime $createdAt;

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

    public function getAction(): string
    {
        return $this->action;
    }

    public function setAction(string $action): self
    {
        $this->action = $action;
        return $this;
    }

    public function getActorUserId(): ?string
    {
        return $this->actorUserId;
    }

    public function setActorUserId(?string $actorUserId): self
    {
        $this->actorUserId = $actorUserId;
        return $this;
    }

    public function getTargetUserId(): ?string
    {
        return $this->targetUserId;
    }

    public function setTargetUserId(?string $targetUserId): self
    {
        $this->targetUserId = $targetUserId;
        return $this;
    }

    public function getDepartmentId(): ?string
    {
        return $this->departmentId;
    }

    public function setDepartmentId(?string $departmentId): self
    {
        $this->departmentId = $departmentId;
        return $this;
    }

    public function getChanges(): array
    {
        return $this->changes;
    }

    public function setChanges(array $changes): self
    {
        $this->changes = $changes;
        return $this;
    }

    public function getIpAddress(): ?string
    {
        return $this->ipAddress;
    }

    public function setIpAddress(?string $ipAddress): self
    {
        $this->ipAddress = $ipAddress;
        return $this;
    }

    public function getUserAgent(): ?string
    {
        return $this->userAgent;
    }

    public function setUserAgent(?string $userAgent): self
    {
        $this->userAgent = $userAgent;
        return $this;
    }

    public function getCreatedAt(): \DateTime
    {
        return $this->createdAt;
    }
}
