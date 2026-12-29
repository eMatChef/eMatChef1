<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Position einer Inventur: ein Artikel (bei Seriennummern ein Stück) an einem Lagerort.
 * `countedQty` null = noch nicht gezählt, 0 = gezählt und nichts da. `expectedQty` ist das Soll im Moment der Zählung,
 * ohne das, was dann unterwegs war (`awayQty`).
 */
#[ORM\Entity]
#[ORM\Table(name: 'inventory_task_line')]
#[ORM\Index(name: 'idx_inventory_task_line_task', columns: ['inventory_task_id'])]
#[ORM\Index(name: 'idx_inventory_task_line_item', columns: ['material_item_id'])]
#[ORM\Index(name: 'idx_inventory_task_line_batch', columns: ['material_batch_id'])]
#[ORM\Index(name: 'idx_inventory_task_line_user', columns: ['counted_by_user_id'])]
class InventoryTaskLine
{
    /** Lagerort aus der Zeit vor der Zählung nach Orten: Menge über alle Orte. */
    public const PLACE_ALL = 'all';

    public const REASON_LOSS = 'loss';
    public const REASON_FOUND = 'found';
    public const REASON_WRONG_RECORD = 'wrong_record';
    public const REASON_CONSUMED = 'consumed';
    public const REASON_OTHER = 'other';

    /** Text im Bewegungsbuch. */
    public const REASONS = [
        self::REASON_LOSS => 'Verlust',
        self::REASON_FOUND => 'Gefunden',
        self::REASON_WRONG_RECORD => 'Falsch erfasst',
        self::REASON_CONSUMED => 'Verbraucht',
        self::REASON_OTHER => 'Anderer Grund',
    ];

    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 25)]
    private ?string $id = null;

    #[ORM\ManyToOne(targetEntity: InventoryTask::class, inversedBy: 'lines')]
    #[ORM\JoinColumn(name: 'inventory_task_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private InventoryTask $task;

    #[ORM\ManyToOne(targetEntity: MaterialItem::class)]
    #[ORM\JoinColumn(name: 'material_item_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?MaterialItem $materialItem = null;

    #[ORM\Column(name: 'material_name', type: 'string', length: 160)]
    private string $materialName;

    /** Nur bei Artikeln mit Seriennummer: das Stück. */
    #[ORM\ManyToOne(targetEntity: MaterialBatch::class)]
    #[ORM\JoinColumn(name: 'material_batch_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?MaterialBatch $batch = null;

    /** Lagerort nach {@see \App\Service\Inventory\WarehouseStock}: `s:<Fach>`, `r:<Gestell>`, `c:<Kiste>`, `a:<Standort>`, `none`. */
    #[ORM\Column(name: 'place_key', type: 'string', length: 40)]
    private string $placeKey;

    /** Name des Lagerorts zum Zeitpunkt der Erfassung; bleibt lesbar, wenn der Ort gelöscht wird. */
    #[ORM\Column(name: 'place_label', type: 'string', length: 400)]
    private string $placeLabel;

    #[ORM\Column(name: 'expected_qty', type: 'integer')]
    private int $expectedQty = 0;

    #[ORM\Column(name: 'away_qty', type: 'integer', options: ['default' => 0])]
    private int $awayQty = 0;

    #[ORM\Column(name: 'counted_qty', type: 'integer', nullable: true)]
    private ?int $countedQty = null;

    /** Anderswo gefunden und zurückgelegt, bevor dieser Ort gezählt ist. */
    #[ORM\Column(name: 'put_back_qty', type: 'integer', options: ['default' => 0])]
    private int $putBackQty = 0;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'counted_by_user_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?User $countedBy = null;

    #[ORM\Column(name: 'counted_at', type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $countedAt = null;

    #[ORM\Column(type: 'string', length: 20, nullable: true)]
    private ?string $reason = null;

    #[ORM\Column(name: 'reason_note', type: 'text', nullable: true)]
    private ?string $reasonNote = null;

    public function __construct(InventoryTask $task, MaterialItem $materialItem, ?MaterialBatch $batch, string $placeKey, string $placeLabel)
    {
        $this->task = $task;
        $this->materialItem = $materialItem;
        $this->materialName = $materialItem->getName();
        $this->batch = $batch;
        $this->setPlace($placeKey, $placeLabel);
    }

    public function getId(): ?string
    {
        return $this->id;
    }

    public function setId(string $id): void
    {
        $this->id = $id;
    }

    public function getTask(): InventoryTask
    {
        return $this->task;
    }

    public function getMaterialItem(): ?MaterialItem
    {
        return $this->materialItem;
    }

    public function getMaterialName(): string
    {
        return $this->materialName;
    }

    public function getBatch(): ?MaterialBatch
    {
        return $this->batch;
    }

    public function getPlaceKey(): string
    {
        return $this->placeKey;
    }

    public function getPlaceLabel(): string
    {
        return $this->placeLabel;
    }

    public function setPlace(string $key, string $label): void
    {
        $this->placeKey = $key;
        $this->placeLabel = mb_substr($label, 0, 400);
    }

    public function getExpectedQty(): int
    {
        return $this->expectedQty;
    }

    public function getAwayQty(): int
    {
        return $this->awayQty;
    }

    public function setExpected(int $expectedQty, int $awayQty): void
    {
        $this->expectedQty = $expectedQty;
        $this->awayQty = $awayQty;
    }

    public function getCountedQty(): ?int
    {
        return $this->countedQty;
    }

    public function getPutBackQty(): int
    {
        return $this->putBackQty;
    }

    public function addPutBack(int $qty): void
    {
        $this->putBackQty += $qty;
    }

    public function count(int $qty, ?User $user, \DateTimeImmutable $at): void
    {
        $this->countedQty = $qty;
        $this->countedBy = $user;
        $this->countedAt = $at;
        $this->putBackQty = 0;
        $this->setReason(null, null);
    }

    /** Zurück auf «nicht gezählt». */
    public function resetCount(): void
    {
        $this->countedQty = null;
        $this->countedBy = null;
        $this->countedAt = null;
        $this->setReason(null, null);
    }

    public function getCountedBy(): ?User
    {
        return $this->countedBy;
    }

    public function getCountedAt(): ?\DateTimeImmutable
    {
        return $this->countedAt;
    }

    /** Abweichung in Stück; 0, solange nicht gezählt ist. */
    public function difference(): int
    {
        return $this->countedQty === null ? 0 : $this->countedQty - $this->expectedQty;
    }

    public function getReason(): ?string
    {
        return $this->reason;
    }

    public function getReasonNote(): ?string
    {
        return $this->reasonNote;
    }

    public function setReason(?string $reason, ?string $note): void
    {
        $this->reason = $reason;
        $this->reasonNote = $note;
    }
}
