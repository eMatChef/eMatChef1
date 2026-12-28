<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Kontrolle des Inhalts einer Kiste oder physischen Kombo. Der neueste Eintrag sagt, wann sie zuletzt kontrolliert wurde;
 * `unchecked` hält fest, dass sie ohne Kontrolle zurückkam. Wird nur angehängt ({@see \App\Service\Material\MaterialCheckService}).
 */
#[ORM\Entity]
#[ORM\Table(name: 'material_check')]
#[ORM\Index(name: 'idx_material_check_department', columns: ['department_id'])]
#[ORM\Index(name: 'idx_material_check_item', columns: ['material_item_id', 'created_at'])]
#[ORM\Index(name: 'idx_material_check_container', columns: ['container_batch_id'])]
#[ORM\Index(name: 'idx_material_check_activity', columns: ['activity_id'])]
#[ORM\Index(name: 'idx_material_check_task', columns: ['inventory_task_id'])]
#[ORM\Index(name: 'idx_material_check_user', columns: ['checked_by_user_id'])]
class MaterialCheck
{
    public const OCCASION_ISSUE = 'issue';
    public const OCCASION_RETURN = 'return';
    public const OCCASION_STORE = 'store';
    public const OCCASION_INVENTORY = 'inventory';

    public const RESULT_COMPLETE = 'complete';
    public const RESULT_DEVIATIONS = 'deviations';
    public const RESULT_UNCHECKED = 'unchecked';

    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 25)]
    private ?string $id = null;

    #[ORM\ManyToOne(targetEntity: Department::class)]
    #[ORM\JoinColumn(name: 'department_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private Department $department;

    /** Artikel der Kiste oder die Kombo selbst. */
    #[ORM\ManyToOne(targetEntity: MaterialItem::class)]
    #[ORM\JoinColumn(name: 'material_item_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private MaterialItem $materialItem;

    /** Die konkrete Kiste; null bei einer Kombo ohne Kiste. */
    #[ORM\ManyToOne(targetEntity: MaterialBatch::class)]
    #[ORM\JoinColumn(name: 'container_batch_id', referencedColumnName: 'id', nullable: true, onDelete: 'CASCADE')]
    private ?MaterialBatch $containerBatch;

    #[ORM\Column(type: 'string', length: 20)]
    private string $occasion;

    #[ORM\Column(type: 'string', length: 20)]
    private string $result;

    /** Kontrolle ohne Materialchef: zählt als Kontrolle, hebt aber «nach der Rückgabe nicht kontrolliert» nicht auf. */
    #[ORM\Column(type: 'boolean', options: ['default' => false])]
    private bool $lightweight;

    #[ORM\ManyToOne(targetEntity: Activity::class)]
    #[ORM\JoinColumn(name: 'activity_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?Activity $activity;

    #[ORM\ManyToOne(targetEntity: InventoryTask::class)]
    #[ORM\JoinColumn(name: 'inventory_task_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?InventoryTask $inventoryTask;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'checked_by_user_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?User $checkedBy;

    /** Echte Zeit in UTC wie im Verlauf (`log_*`). */
    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    public function __construct(
        MaterialItem $materialItem,
        ?MaterialBatch $containerBatch,
        string $occasion,
        string $result,
        ?User $checkedBy,
        ?Activity $activity = null,
        ?InventoryTask $inventoryTask = null,
        bool $lightweight = false,
        ?\DateTimeImmutable $at = null,
    ) {
        $this->department = $materialItem->getDepartment();
        $this->materialItem = $materialItem;
        $this->containerBatch = $containerBatch;
        $this->occasion = $occasion;
        $this->result = $result;
        $this->checkedBy = $checkedBy;
        $this->activity = $activity;
        $this->inventoryTask = $inventoryTask;
        $this->lightweight = $lightweight;
        $this->createdAt = $at ?? new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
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

    public function getContainerBatch(): ?MaterialBatch
    {
        return $this->containerBatch;
    }

    public function getOccasion(): string
    {
        return $this->occasion;
    }

    public function getResult(): string
    {
        return $this->result;
    }

    public function getActivity(): ?Activity
    {
        return $this->activity;
    }

    public function getInventoryTask(): ?InventoryTask
    {
        return $this->inventoryTask;
    }

    public function getCheckedBy(): ?User
    {
        return $this->checkedBy;
    }

    public function isLightweight(): bool
    {
        return $this->lightweight;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
