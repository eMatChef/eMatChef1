<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

/**
 * Reparaturauftrag: bündelt Werkstatt-Tickets eines Departments an eine Firma (docs/supplier/reparaturen-firmen.md, 4.3).
 * Die Firma repariert bis zum Kostendach ohne Rückfrage; liegt ihre Schätzung darüber, wartet der Auftrag auf die Freigabe.
 */
#[ORM\Entity]
#[ORM\Table(name: 'repair_order')]
#[ORM\Index(name: 'idx_repair_order_department', columns: ['department_id'])]
class RepairOrder
{
    public const STATUS_DRAFT = 'draft';
    public const STATUS_SUBMITTED = 'submitted';
    public const STATUS_RECEIVED = 'received';
    public const STATUS_IN_PROGRESS = 'in_progress';
    public const STATUS_QUOTE_NEEDED = 'quote_needed';
    public const STATUS_SHIPPED = 'shipped';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_CANCELLED = 'cancelled';

    public const DELIVERY_SHIPPING = 'shipping';
    public const DELIVERY_DROPOFF = 'dropoff';
    public const DELIVERY_METHODS = [self::DELIVERY_SHIPPING, self::DELIVERY_DROPOFF];

    /** Übergänge, die die Firma auslöst (quote_needed entsteht nur über die Schätzung). */
    public const SUPPLIER_TRANSITIONS = [
        self::STATUS_SUBMITTED => [self::STATUS_RECEIVED],
        self::STATUS_RECEIVED => [self::STATUS_IN_PROGRESS],
        self::STATUS_IN_PROGRESS => [self::STATUS_SHIPPED],
    ];

    /** Übergänge, die der Verein auslöst. */
    public const DEPARTMENT_TRANSITIONS = [
        self::STATUS_DRAFT => [self::STATUS_SUBMITTED, self::STATUS_CANCELLED],
        self::STATUS_SUBMITTED => [self::STATUS_CANCELLED],
        self::STATUS_QUOTE_NEEDED => [self::STATUS_IN_PROGRESS],
        self::STATUS_SHIPPED => [self::STATUS_COMPLETED],
    ];

    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 25)]
    #[ORM\GeneratedValue(strategy: 'NONE')]
    private ?string $id = null;

    #[ORM\ManyToOne(targetEntity: Department::class)]
    #[ORM\JoinColumn(name: 'department_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private Department $department;

    /** SET NULL wie bei den Tickets: Löschen einer Firma soll die Aufträge des Vereins nicht mitnehmen. */
    #[ORM\ManyToOne(targetEntity: SupplierCompany::class)]
    #[ORM\JoinColumn(name: 'supplier_company_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?SupplierCompany $supplierCompany = null;

    /** Kontakt beim Verein (wer den Auftrag angelegt hat). */
    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'created_by_user_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?User $createdBy = null;

    #[ORM\Column(type: 'string', length: 20)]
    private string $status = self::STATUS_DRAFT;

    #[ORM\Column(name: 'delivery_method', type: 'string', length: 20, nullable: true)]
    private ?string $deliveryMethod = null;

    #[ORM\Column(name: 'return_address', type: 'text', nullable: true)]
    private ?string $returnAddress = null;

    #[ORM\Column(name: 'cost_cap', type: 'decimal', precision: 10, scale: 2, nullable: true)]
    private ?string $costCap = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $note = null;

    /** Schätzung der Firma für den ganzen Auftrag. */
    #[ORM\Column(name: 'estimated_total', type: 'decimal', precision: 10, scale: 2, nullable: true)]
    private ?string $estimatedTotal = null;

    /** Schlussbetrag laut Rechnung der Firma. */
    #[ORM\Column(name: 'final_amount', type: 'decimal', precision: 10, scale: 2, nullable: true)]
    private ?string $finalAmount = null;

    /** @var array<string, mixed>|null Rechnung als PDF (Metadaten aus MediaStorageService::storeAttachment) */
    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $invoice = null;

    #[ORM\Column(name: 'submitted_at', type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $submittedAt = null;

    #[ORM\Column(name: 'completed_at', type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $completedAt = null;

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'updated_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $updatedAt;

    /** @var Collection<int, WorkshopTicket> */
    #[ORM\OneToMany(mappedBy: 'repairOrder', targetEntity: WorkshopTicket::class)]
    private Collection $tickets;

    public function __construct(Department $department, ?SupplierCompany $supplierCompany, ?User $createdBy)
    {
        $this->department = $department;
        $this->supplierCompany = $supplierCompany;
        $this->createdBy = $createdBy;
        $this->createdAt = new \DateTimeImmutable();
        $this->updatedAt = $this->createdAt;
        $this->tickets = new ArrayCollection();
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

    public function getDepartment(): Department
    {
        return $this->department;
    }

    public function getSupplierCompany(): ?SupplierCompany
    {
        return $this->supplierCompany;
    }

    public function setSupplierCompany(?SupplierCompany $supplierCompany): self
    {
        $this->supplierCompany = $supplierCompany;
        return $this;
    }

    public function getCreatedBy(): ?User
    {
        return $this->createdBy;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    public function isOpen(): bool
    {
        return !\in_array($this->status, [self::STATUS_COMPLETED, self::STATUS_CANCELLED], true);
    }

    /** @param 'supplier'|'department' $side */
    public function canTransition(string $side, string $to): bool
    {
        $map = $side === 'supplier' ? self::SUPPLIER_TRANSITIONS : self::DEPARTMENT_TRANSITIONS;

        return \in_array($to, $map[$this->status] ?? [], true);
    }

    /** @param 'supplier'|'department' $side */
    public function transition(string $side, string $to): void
    {
        if (!$this->canTransition($side, $to)) {
            throw new \DomainException(sprintf('Statuswechsel %s → %s ist nicht erlaubt', $this->status, $to));
        }
        if ($to === self::STATUS_SUBMITTED) {
            $this->submittedAt = new \DateTimeImmutable();
        }
        if ($to === self::STATUS_IN_PROGRESS && $this->status === self::STATUS_QUOTE_NEEDED) {
            // Freigabe: der Verein akzeptiert die Schätzung als neues Kostendach.
            $this->costCap = $this->estimatedTotal;
        }
        if ($to === self::STATUS_COMPLETED) {
            $this->completedAt = new \DateTimeImmutable();
        }
        $this->status = $to;
        $this->touch();
    }

    /**
     * Schätzung der Firma setzen. Über dem Kostendach wartet der Auftrag auf die Freigabe des Vereins (F7);
     * sinkt die Schätzung wieder darunter, geht die Arbeit ohne Freigabe weiter.
     */
    public function applyEstimate(?string $estimatedTotal): void
    {
        if (!\in_array($this->status, [self::STATUS_RECEIVED, self::STATUS_IN_PROGRESS, self::STATUS_QUOTE_NEEDED], true)) {
            throw new \DomainException('Eine Schätzung ist nur bei angenommenen Aufträgen möglich');
        }
        $this->estimatedTotal = $estimatedTotal;
        $over = $estimatedTotal !== null && $this->costCap !== null
            && (int) round((float) $estimatedTotal * 100) > (int) round((float) $this->costCap * 100);
        if ($over) {
            $this->status = self::STATUS_QUOTE_NEEDED;
        } elseif ($this->status === self::STATUS_QUOTE_NEEDED) {
            $this->status = self::STATUS_IN_PROGRESS;
        }
        $this->touch();
    }

    public function getDeliveryMethod(): ?string
    {
        return $this->deliveryMethod;
    }

    public function setDeliveryMethod(?string $deliveryMethod): self
    {
        $this->deliveryMethod = $deliveryMethod;
        return $this;
    }

    public function getReturnAddress(): ?string
    {
        return $this->returnAddress;
    }

    public function setReturnAddress(?string $returnAddress): self
    {
        $this->returnAddress = $returnAddress;
        return $this;
    }

    public function getCostCap(): ?string
    {
        return $this->costCap;
    }

    public function setCostCap(?string $costCap): self
    {
        $this->costCap = $costCap;
        return $this;
    }

    public function getNote(): ?string
    {
        return $this->note;
    }

    public function setNote(?string $note): self
    {
        $this->note = $note;
        return $this;
    }

    public function getEstimatedTotal(): ?string
    {
        return $this->estimatedTotal;
    }

    public function getFinalAmount(): ?string
    {
        return $this->finalAmount;
    }

    public function setFinalAmount(?string $finalAmount): self
    {
        $this->finalAmount = $finalAmount;
        return $this;
    }

    /** @return array<string, mixed>|null */
    public function getInvoice(): ?array
    {
        return $this->invoice;
    }

    /** @param array<string, mixed>|null $invoice */
    public function setInvoice(?array $invoice): self
    {
        $this->invoice = $invoice;
        return $this;
    }

    public function getSubmittedAt(): ?\DateTimeImmutable
    {
        return $this->submittedAt;
    }

    public function getCompletedAt(): ?\DateTimeImmutable
    {
        return $this->completedAt;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function touch(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }

    /** @return Collection<int, WorkshopTicket> */
    public function getTickets(): Collection
    {
        return $this->tickets;
    }
}
