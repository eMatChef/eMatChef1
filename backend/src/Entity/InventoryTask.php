<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

/**
 * Inventur eines Departments (z. B. Jahresinventur) mit ihren Positionen, optional verknüpft mit einem Inspektions-Ticket.
 */
#[ORM\Entity]
#[ORM\Table(name: 'inventory_task')]
#[ORM\Index(name: 'idx_inventory_task_department', columns: ['department_id'])]
#[ORM\Index(name: 'idx_inventory_task_status', columns: ['status'])]
#[ORM\Index(name: 'idx_inventory_task_workshop_ticket', columns: ['workshop_ticket_id'])]
class InventoryTask
{
    public const STATUS_OPEN = 'open';
    public const STATUS_IN_PROGRESS = 'in_progress';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_CANCELLED = 'cancelled';

    public const ALL_STATUSES = [
        self::STATUS_OPEN,
        self::STATUS_IN_PROGRESS,
        self::STATUS_COMPLETED,
        self::STATUS_CANCELLED,
    ];

    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 25)]
    private string $id;

    #[ORM\Column(name: 'department_id', type: 'string', length: 25)]
    private string $departmentId;

    #[ORM\ManyToOne(targetEntity: Department::class)]
    #[ORM\JoinColumn(name: 'department_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private Department $department;

    #[ORM\Column(type: 'string', length: 200)]
    private string $title;

    #[ORM\Column(type: 'string', length: 20, options: ['default' => 'open'])]
    private string $status = self::STATUS_OPEN;

    /** @var array<string, mixed>|null Auswahl beim Anlegen ({@see \App\Service\Inventory\InventoryScope}); null bei alten Inventuren */
    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $scope = null;

    /** @var Collection<int, InventoryTaskLine> */
    #[ORM\OneToMany(targetEntity: InventoryTaskLine::class, mappedBy: 'task', cascade: ['persist'], orphanRemoval: true)]
    private Collection $lines;

    #[ORM\Column(name: 'completed_at', type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $completedAt = null;

    #[ORM\Column(name: 'workshop_ticket_id', type: 'string', length: 25, nullable: true)]
    private ?string $workshopTicketId = null;

    #[ORM\ManyToOne(targetEntity: WorkshopTicket::class)]
    #[ORM\JoinColumn(name: 'workshop_ticket_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?WorkshopTicket $workshopTicket = null;

    #[ORM\Column(name: 'created_by_user_id', type: 'string', length: 25, nullable: true)]
    private ?string $createdByUserId = null;

    #[ORM\Column(name: 'created_at', type: 'datetime')]
    private \DateTimeInterface $createdAt;

    #[ORM\Column(name: 'updated_at', type: 'datetime')]
    private \DateTimeInterface $updatedAt;

    public function __construct()
    {
        $this->createdAt = new \DateTime();
        $this->updatedAt = new \DateTime();
        $this->lines = new ArrayCollection();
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

    public function setDepartmentId(string $departmentId): self
    {
        $this->departmentId = $departmentId;

        return $this;
    }

    public function getDepartment(): Department
    {
        return $this->department;
    }

    public function setDepartment(Department $department): self
    {
        $this->department = $department;
        $this->departmentId = $department->getId();

        return $this;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function setTitle(string $title): self
    {
        $this->title = $title;

        return $this;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function setStatus(string $status): self
    {
        $this->status = $status;

        return $this;
    }

    /** @return array<string, mixed>|null */
    public function getScope(): ?array
    {
        return $this->scope;
    }

    /** @param array<string, mixed>|null $scope */
    public function setScope(?array $scope): self
    {
        $this->scope = $scope;

        return $this;
    }

    /** @return Collection<int, InventoryTaskLine> */
    public function getLines(): Collection
    {
        return $this->lines;
    }

    public function isEditable(): bool
    {
        return $this->status === self::STATUS_OPEN || $this->status === self::STATUS_IN_PROGRESS;
    }

    public function getCompletedAt(): ?\DateTimeImmutable
    {
        return $this->completedAt;
    }

    public function complete(\DateTimeImmutable $at): void
    {
        $this->status = self::STATUS_COMPLETED;
        $this->completedAt = $at;
    }

    public function getWorkshopTicketId(): ?string
    {
        return $this->workshopTicketId;
    }

    public function setWorkshopTicketId(?string $workshopTicketId): self
    {
        $this->workshopTicketId = $workshopTicketId;

        return $this;
    }

    public function getWorkshopTicket(): ?WorkshopTicket
    {
        return $this->workshopTicket;
    }

    public function setWorkshopTicket(?WorkshopTicket $workshopTicket): self
    {
        $this->workshopTicket = $workshopTicket;
        $this->workshopTicketId = $workshopTicket?->getId();

        return $this;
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

    public function getCreatedAt(): \DateTimeInterface
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): \DateTimeInterface
    {
        return $this->updatedAt;
    }

    public function updateTimestamps(): self
    {
        $this->updatedAt = new \DateTime();

        return $this;
    }

    public function getStatusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_OPEN => 'Offen',
            self::STATUS_IN_PROGRESS => 'In Bearbeitung',
            self::STATUS_COMPLETED => 'Abgeschlossen',
            self::STATUS_CANCELLED => 'Abgebrochen',
            default => $this->status,
        };
    }
}
