<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Buchung im Bewegungsbuch einer Charge (knowledge/02_core/07_Material-Bestand-und-Chargen.md).
 * Wird nur angehängt, korrigiert wird per Gegenbuchung; geschrieben ausschliesslich über {@see \App\Service\Material\MaterialStockService}.
 */
#[ORM\Entity]
#[ORM\Table(name: 'material_movement')]
#[ORM\Index(name: 'idx_material_movement_item', columns: ['material_item_id', 'created_at'])]
#[ORM\Index(name: 'idx_material_movement_batch', columns: ['material_batch_id', 'created_at'])]
#[ORM\Index(name: 'idx_material_movement_department', columns: ['department_id', 'occurred_at'])]
#[ORM\Index(name: 'idx_material_movement_user', columns: ['created_by_user_id'])]
#[ORM\UniqueConstraint(name: 'uniq_material_movement_reverses', columns: ['reverses_id'])]
class MaterialMovement
{
    public const OPENING = 'opening';
    public const RECEIVED = 'received';
    public const CONSUMED = 'consumed';
    public const DISPOSED = 'disposed';
    /** Aufteilen einer Charge: Abgang und Zugänge haben dieselbe `ref_id` (`conversion_group_id`). */
    public const CONVERTED = 'converted';
    /** Gezählte Menge weicht ab; Grund ist Pflicht (Entscheid PO, 2026-12-26). */
    public const INVENTORY_DIFF = 'inventory_diff';
    public const REVERSAL = 'reversal';

    /** Einzeln aufhebbar; Aufteilen und Eröffnung nicht, sie gehören zu mehreren Chargen bzw. zum Anfangsbestand. */
    public const REVERSIBLE = [self::RECEIVED, self::CONSUMED, self::DISPOSED, self::INVENTORY_DIFF];

    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 25)]
    private ?string $id = null;

    #[ORM\ManyToOne(targetEntity: Department::class)]
    #[ORM\JoinColumn(name: 'department_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private Department $department;

    #[ORM\ManyToOne(targetEntity: MaterialItem::class)]
    #[ORM\JoinColumn(name: 'material_item_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private MaterialItem $materialItem;

    #[ORM\ManyToOne(targetEntity: MaterialBatch::class)]
    #[ORM\JoinColumn(name: 'material_batch_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private MaterialBatch $batch;

    #[ORM\Column(type: 'string', length: 20)]
    private string $kind;

    /** Mit Vorzeichen: Zugang positiv, Abgang negativ. */
    #[ORM\Column(type: 'integer')]
    private int $qty;

    /** Fachzeit des Departments (BusinessClock). */
    #[ORM\Column(name: 'occurred_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $occurredAt;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $reason;

    #[ORM\Column(name: 'ref_type', type: 'string', length: 32, nullable: true)]
    private ?string $refType;

    #[ORM\Column(name: 'ref_id', type: 'string', length: 40, nullable: true)]
    private ?string $refId;

    #[ORM\OneToOne(targetEntity: self::class)]
    #[ORM\JoinColumn(name: 'reverses_id', referencedColumnName: 'id', nullable: true, onDelete: 'CASCADE')]
    private ?MaterialMovement $reverses;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'created_by_user_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?User $createdBy;

    /** Reale Systemzeit: Reihenfolge der Buchungen. */
    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    public function __construct(
        MaterialBatch $batch,
        Department $department,
        string $kind,
        int $qty,
        \DateTimeImmutable $occurredAt,
        ?string $reason = null,
        ?string $refType = null,
        ?string $refId = null,
        ?self $reverses = null,
        ?User $createdBy = null,
    ) {
        $this->batch = $batch;
        $this->materialItem = $batch->getMaterialItem();
        $this->department = $department;
        $this->kind = $kind;
        $this->qty = $qty;
        $this->occurredAt = $occurredAt;
        $this->reason = $reason;
        $this->refType = $refType;
        $this->refId = $refId;
        $this->reverses = $reverses;
        $this->createdBy = $createdBy;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?string
    {
        return $this->id;
    }

    public function setId(string $id): void
    {
        $this->id = $id;
    }

    public function getDepartment(): Department
    {
        return $this->department;
    }

    public function getMaterialItem(): MaterialItem
    {
        return $this->materialItem;
    }

    public function getBatch(): MaterialBatch
    {
        return $this->batch;
    }

    public function getKind(): string
    {
        return $this->kind;
    }

    public function getQty(): int
    {
        return $this->qty;
    }

    public function getOccurredAt(): \DateTimeImmutable
    {
        return $this->occurredAt;
    }

    public function getReason(): ?string
    {
        return $this->reason;
    }

    public function getRefType(): ?string
    {
        return $this->refType;
    }

    public function getRefId(): ?string
    {
        return $this->refId;
    }

    public function getReverses(): ?self
    {
        return $this->reverses;
    }

    public function getCreatedBy(): ?User
    {
        return $this->createdBy;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
