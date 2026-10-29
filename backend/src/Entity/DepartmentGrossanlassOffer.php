<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Angebot im Weiterverkaufs-Shop (`shop.ematchef.ch`): eine Menge Material des Anlasses mit Preis und Zustand. Die
 * Menge, die noch reserviert werden kann, ist Menge minus aktive Reservierungen. Ein Angebot endet nicht später als
 * das Shop-Fenster des Anlasses (Entscheid PO, 2026-10-27).
 */
#[ORM\Entity]
#[ORM\Table(name: 'department_grossanlass_offer')]
#[ORM\Index(name: 'idx_ga_offer_dept', columns: ['department_id', 'status'])]
class DepartmentGrossanlassOffer
{
    public const STATUS_DRAFT = 'draft';
    public const STATUS_PUBLISHED = 'published';
    public const STATUS_CLOSED = 'closed';

    public const VISIBILITY_ORGANISATION = 'organisation';
    public const VISIBILITY_EMATCHEF = 'ematchef';
    public const VISIBILITY_PUBLIC = 'public';

    public const CONDITION_NEW = 'new';
    public const CONDITION_GOOD = 'good';
    public const CONDITION_USED = 'used';

    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 25)]
    private string $id;

    #[ORM\Column(name: 'department_id', type: 'string', length: 25)]
    private string $departmentId;

    #[ORM\Column(name: 'commitment_id', type: 'string', length: 25, nullable: true)]
    private ?string $commitmentId = null;

    #[ORM\Column(type: 'string', length: 255)]
    private string $title = '';

    #[ORM\Column(type: 'text', options: ['default' => ''])]
    private string $description = '';

    #[ORM\Column(name: 'price_chf', type: 'decimal', precision: 12, scale: 2)]
    private string $priceChf = '0.00';

    #[ORM\Column(type: 'integer')]
    private int $quantity = 1;

    #[ORM\Column(name: 'item_condition', type: 'string', length: 12, options: ['default' => self::CONDITION_GOOD])]
    private string $condition = self::CONDITION_GOOD;

    #[ORM\Column(name: 'pickup_place', type: 'string', length: 255, options: ['default' => ''])]
    private string $pickupPlace = '';

    #[ORM\Column(type: 'string', length: 16, options: ['default' => self::VISIBILITY_PUBLIC])]
    private string $visibility = self::VISIBILITY_PUBLIC;

    #[ORM\Column(type: 'string', length: 12, options: ['default' => self::STATUS_DRAFT])]
    private string $status = self::STATUS_DRAFT;

    #[ORM\Column(name: 'available_until', type: 'datetime', nullable: true)]
    private ?\DateTime $availableUntil = null;

    #[ORM\Column(name: 'created_by_user_id', type: 'string', length: 25, nullable: true)]
    private ?string $createdByUserId = null;

    #[ORM\Column(name: 'created_at', type: 'datetime')]
    private \DateTime $createdAt;

    #[ORM\Column(name: 'updated_at', type: 'datetime')]
    private \DateTime $updatedAt;

    public function __construct(string $departmentId)
    {
        $this->departmentId = $departmentId;
        $this->createdAt = new \DateTime();
        $this->updatedAt = new \DateTime();
    }

    public function getId(): string { return $this->id; }
    public function setId(string $id): self { $this->id = $id; return $this; }
    public function getDepartmentId(): string { return $this->departmentId; }
    public function getCommitmentId(): ?string { return $this->commitmentId; }
    public function setCommitmentId(?string $id): self { $this->commitmentId = $id; return $this; }
    public function getTitle(): string { return $this->title; }
    public function setTitle(string $title): self { $this->title = $title; return $this; }
    public function getDescription(): string { return $this->description; }
    public function setDescription(string $description): self { $this->description = $description; return $this; }
    public function getPriceChf(): string { return $this->priceChf; }
    public function setPriceChf(string $price): self { $this->priceChf = $price; return $this; }
    public function getQuantity(): int { return $this->quantity; }
    public function setQuantity(int $quantity): self { $this->quantity = $quantity; return $this; }
    public function getCondition(): string { return $this->condition; }
    public function setCondition(string $condition): self { $this->condition = $condition; return $this; }
    public function getPickupPlace(): string { return $this->pickupPlace; }
    public function setPickupPlace(string $place): self { $this->pickupPlace = $place; return $this; }
    public function getVisibility(): string { return $this->visibility; }
    public function setVisibility(string $visibility): self { $this->visibility = $visibility; return $this; }
    public function getStatus(): string { return $this->status; }
    public function setStatus(string $status): self { $this->status = $status; return $this; }
    public function getAvailableUntil(): ?\DateTime { return $this->availableUntil; }
    public function setAvailableUntil(?\DateTime $until): self { $this->availableUntil = $until; return $this; }
    public function getCreatedByUserId(): ?string { return $this->createdByUserId; }
    public function setCreatedByUserId(?string $id): self { $this->createdByUserId = $id; return $this; }
    public function getCreatedAt(): \DateTime { return $this->createdAt; }
    public function getUpdatedAt(): \DateTime { return $this->updatedAt; }
    public function touch(): void { $this->updatedAt = new \DateTime(); }
}
