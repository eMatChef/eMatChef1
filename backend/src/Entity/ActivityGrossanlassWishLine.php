<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'activity_grossanlass_wish_line')]
#[ORM\Index(name: 'idx_grossanlass_wish_round', columns: ['round_id'])]
#[ORM\Index(name: 'idx_grossanlass_wish_group', columns: ['group_id'])]
#[ORM\Index(name: 'idx_grossanlass_wish_category', columns: ['category_id'])]
class ActivityGrossanlassWishLine
{
    public const KIND_MATERIAL = 'material';
    public const KIND_FAHRZEUG = 'fahrzeug';
    public const KIND_BEIDES = 'beides';

    public const RESPONSIBILITY_DEPARTMENT = 'department';
    public const RESPONSIBILITY_CENTRAL = 'central';

    public const STATUS_REQUESTED = 'requested';
    public const STATUS_ACCEPTED = 'accepted';
    public const STATUS_DISCARDED = 'discarded';

    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 25)]
    private string $id;

    #[ORM\Column(name: 'round_id', type: 'string', length: 25)]
    private string $roundId;

    #[ORM\ManyToOne(targetEntity: ActivityGrossanlassRound::class)]
    #[ORM\JoinColumn(name: 'round_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private ActivityGrossanlassRound $round;

    #[ORM\Column(name: 'group_id', type: 'string', length: 25)]
    private string $groupId;

    #[ORM\ManyToOne(targetEntity: Group::class)]
    #[ORM\JoinColumn(name: 'group_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private Group $group;

    /** Wer das Material organisiert (Entscheid PO, 2026-10-27): Ressort oder Bereich (Pflicht im Wunsch-Ablauf), Person optional. */
    #[ORM\Column(name: 'organizer_group_id', type: 'string', length: 25, nullable: true)]
    private ?string $organizerGroupId = null;

    #[ORM\ManyToOne(targetEntity: Group::class)]
    #[ORM\JoinColumn(name: 'organizer_group_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?Group $organizerGroup = null;

    #[ORM\Column(name: 'organizer_user_id', type: 'string', length: 25, nullable: true)]
    private ?string $organizerUserId = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'organizer_user_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?User $organizerUser = null;

    #[ORM\Column(name: 'wish_kind', type: 'string', length: 20)]
    private string $wishKind;

    #[ORM\Column(name: 'last_stage', type: 'string', length: 8, options: ['default' => 'grob'])]
    private string $lastStage = 'grob';

    #[ORM\Column(type: 'string', length: 255)]
    private string $label;

    #[ORM\Column(type: 'integer')]
    private int $quantity;

    #[ORM\Column(type: 'string', length: 255)]
    private string $location;

    #[ORM\Column(name: 'valid_from', type: 'datetime')]
    private \DateTime $validFrom;

    #[ORM\Column(name: 'valid_to', type: 'datetime')]
    private \DateTime $validTo;

    #[ORM\Column(name: 'timeframe_notes', type: 'text', nullable: true)]
    private ?string $timeframeNotes = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $notes = null;

    /** can | must — Abholung beim Partner, sonst null */
    #[ORM\Column(name: 'pickup_need', type: 'string', length: 8, nullable: true)]
    private ?string $pickupNeed = null;

    #[ORM\Column(name: 'pickup_place', type: 'string', length: 255, nullable: true)]
    private ?string $pickupPlace = null;

    #[ORM\Column(name: 'return_needed', type: 'boolean', options: ['default' => false])]
    private bool $returnNeeded = false;

    #[ORM\Column(name: 'quantity_unit', type: 'string', length: 8, options: ['default' => 'Stk'])]
    private string $quantityUnit = 'Stk';

    /** Ressort organisiert selbst — dann nicht in der Beschaffung des Materialwarts. */
    #[ORM\Column(name: 'self_organized', type: 'boolean', options: ['default' => false])]
    private bool $selfOrganized = false;

    /** department | central | null (noch nicht festgelegt). Bei «department» ist self_organized synchron true. */
    #[ORM\Column(name: 'procurement_responsibility', type: 'string', length: 12, nullable: true)]
    private ?string $procurementResponsibility = null;

    #[ORM\Column(name: 'enough_on_hand', type: 'boolean', options: ['default' => false])]
    private bool $enoughOnHand = false;

    /** stock | commitment */
    #[ORM\Column(name: 'enough_on_hand_source', type: 'string', length: 20, nullable: true)]
    private ?string $enoughOnHandSource = null;

    #[ORM\Column(name: 'enough_on_hand_detail', type: 'string', length: 255, nullable: true)]
    private ?string $enoughOnHandDetail = null;

    #[ORM\Column(name: 'enough_on_hand_ref_id', type: 'string', length: 25, nullable: true)]
    private ?string $enoughOnHandRefId = null;

    #[ORM\Column(name: 'category_id', type: 'string', length: 25, nullable: true)]
    private ?string $categoryId = null;

    #[ORM\ManyToOne(targetEntity: ActivityGrossanlassProcurementCategory::class)]
    #[ORM\JoinColumn(name: 'category_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?ActivityGrossanlassProcurementCategory $category = null;

    #[ORM\Column(type: 'string', length: 20, options: ['default' => 'requested'])]
    private string $status = self::STATUS_REQUESTED;

    #[ORM\Column(name: 'created_by_user_id', type: 'string', length: 25)]
    private string $createdByUserId;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'created_by_user_id', referencedColumnName: 'id', nullable: false, onDelete: 'RESTRICT')]
    private User $createdByUser;

    #[ORM\Column(name: 'response_id', type: 'string', length: 25, nullable: true)]
    private ?string $responseId = null;

    #[ORM\OneToOne(targetEntity: ActivityGrossanlassWishResponse::class)]
    #[ORM\JoinColumn(name: 'response_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?ActivityGrossanlassWishResponse $response = null;

    #[ORM\Column(name: 'created_at', type: 'datetime')]
    private \DateTime $createdAt;

    #[ORM\Column(name: 'updated_at', type: 'datetime')]
    private \DateTime $updatedAt;

    public function __construct()
    {
        $this->createdAt = new \DateTime();
        $this->updatedAt = new \DateTime();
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

    public function getRoundId(): string
    {
        return $this->roundId;
    }

    public function getRound(): ActivityGrossanlassRound
    {
        return $this->round;
    }

    public function setRound(ActivityGrossanlassRound $round): self
    {
        $this->round = $round;
        $this->roundId = $round->getId();

        return $this;
    }

    public function getGroupId(): string
    {
        return $this->groupId;
    }

    public function getGroup(): Group
    {
        return $this->group;
    }

    public function setGroup(Group $group): self
    {
        $this->group = $group;
        $this->groupId = $group->getId();

        return $this;
    }

    public function getWishKind(): string
    {
        return $this->wishKind;
    }

    public function setWishKind(string $wishKind): self
    {
        $this->wishKind = $wishKind;

        return $this;
    }

    public function getOrganizerGroupId(): ?string
    {
        return $this->organizerGroupId;
    }

    public function getOrganizerUserId(): ?string
    {
        return $this->organizerUserId;
    }

    public function setOrganizer(?Group $group, ?User $user = null): self
    {
        $this->organizerGroup = $group;
        $this->organizerGroupId = $group?->getId();
        $this->organizerUser = $user;
        $this->organizerUserId = $user?->getId();

        return $this;
    }

    public function getLastStage(): string
    {
        return $this->lastStage;
    }

    public function setLastStage(string $lastStage): self
    {
        $this->lastStage = $lastStage;

        return $this;
    }

    public function getLabel(): string
    {
        return $this->label;
    }

    public function setLabel(string $label): self
    {
        $this->label = $label;

        return $this;
    }

    public function getQuantity(): int
    {
        return $this->quantity;
    }

    public function setQuantity(int $quantity): self
    {
        $this->quantity = $quantity;

        return $this;
    }

    public function getLocation(): string
    {
        return $this->location;
    }

    public function setLocation(string $location): self
    {
        $this->location = $location;

        return $this;
    }

    public function getValidFrom(): \DateTime
    {
        return $this->validFrom;
    }

    public function setValidFrom(\DateTime $validFrom): self
    {
        $this->validFrom = $validFrom;

        return $this;
    }

    public function getValidTo(): \DateTime
    {
        return $this->validTo;
    }

    public function setValidTo(\DateTime $validTo): self
    {
        $this->validTo = $validTo;

        return $this;
    }

    public function getTimeframeNotes(): ?string
    {
        return $this->timeframeNotes;
    }

    public function setTimeframeNotes(?string $timeframeNotes): self
    {
        $this->timeframeNotes = $timeframeNotes;

        return $this;
    }

    public function getNotes(): ?string
    {
        return $this->notes;
    }

    public function setNotes(?string $notes): self
    {
        $this->notes = $notes;

        return $this;
    }

    public function getPickupNeed(): ?string
    {
        return $this->pickupNeed;
    }

    public function setPickupNeed(?string $pickupNeed): self
    {
        $this->pickupNeed = $pickupNeed;

        return $this;
    }

    public function getPickupPlace(): ?string
    {
        return $this->pickupPlace;
    }

    public function setPickupPlace(?string $pickupPlace): self
    {
        $this->pickupPlace = $pickupPlace;

        return $this;
    }

    public function isReturnNeeded(): bool
    {
        return $this->returnNeeded;
    }

    public function setReturnNeeded(bool $returnNeeded): self
    {
        $this->returnNeeded = $returnNeeded;

        return $this;
    }

    public function getQuantityUnit(): string
    {
        return $this->quantityUnit !== '' ? $this->quantityUnit : 'Stk';
    }

    public function setQuantityUnit(?string $quantityUnit): self
    {
        $this->quantityUnit = strtolower(trim((string) $quantityUnit)) === 'm' ? 'm' : 'Stk';

        return $this;
    }

    public function isSelfOrganized(): bool
    {
        return $this->selfOrganized;
    }

    public function setSelfOrganized(bool $selfOrganized): self
    {
        $this->selfOrganized = $selfOrganized;
        if ($selfOrganized) {
            $this->procurementResponsibility = self::RESPONSIBILITY_DEPARTMENT;
        } elseif ($this->procurementResponsibility === self::RESPONSIBILITY_DEPARTMENT) {
            $this->procurementResponsibility = null;
        }

        return $this;
    }

    /** Wirksame Zuständigkeit; bestehende self_organized-Wünsche zählen als Ressortbeschaffung. */
    public function getProcurementResponsibility(): ?string
    {
        if ($this->procurementResponsibility !== null) {
            return $this->procurementResponsibility;
        }

        return $this->selfOrganized ? self::RESPONSIBILITY_DEPARTMENT : null;
    }

    public function setProcurementResponsibility(?string $responsibility): self
    {
        if ($responsibility !== null && !in_array($responsibility, [self::RESPONSIBILITY_DEPARTMENT, self::RESPONSIBILITY_CENTRAL], true)) {
            throw new \InvalidArgumentException('Beschaffungszuständigkeit ist ungültig');
        }
        $this->procurementResponsibility = $responsibility;
        $this->selfOrganized = $responsibility === self::RESPONSIBILITY_DEPARTMENT;

        return $this;
    }

    public function isEnoughOnHand(): bool
    {
        return $this->enoughOnHand;
    }

    public function setEnoughOnHand(bool $enoughOnHand): self
    {
        $this->enoughOnHand = $enoughOnHand;

        return $this;
    }

    public function getEnoughOnHandSource(): ?string
    {
        return $this->enoughOnHandSource;
    }

    public function setEnoughOnHandSource(?string $enoughOnHandSource): self
    {
        $this->enoughOnHandSource = $enoughOnHandSource;

        return $this;
    }

    public function getEnoughOnHandDetail(): ?string
    {
        return $this->enoughOnHandDetail;
    }

    public function setEnoughOnHandDetail(?string $enoughOnHandDetail): self
    {
        $this->enoughOnHandDetail = $enoughOnHandDetail;

        return $this;
    }

    public function getEnoughOnHandRefId(): ?string
    {
        return $this->enoughOnHandRefId;
    }

    public function setEnoughOnHandRefId(?string $enoughOnHandRefId): self
    {
        $this->enoughOnHandRefId = $enoughOnHandRefId;

        return $this;
    }

    /**
     * @return array{enough_on_hand: bool, enough_on_hand_source: ?string, enough_on_hand_detail: ?string, enough_on_hand_ref_id: ?string}
     */
    public function enoughOnHandPayload(): array
    {
        return [
            'enough_on_hand' => $this->enoughOnHand,
            'enough_on_hand_source' => $this->enoughOnHandSource,
            'enough_on_hand_detail' => $this->enoughOnHandDetail,
            'enough_on_hand_ref_id' => $this->enoughOnHandRefId,
        ];
    }

    public function getCategoryId(): ?string
    {
        return $this->categoryId;
    }

    public function getCategory(): ?ActivityGrossanlassProcurementCategory
    {
        return $this->category;
    }

    public function setCategory(?ActivityGrossanlassProcurementCategory $category): self
    {
        $this->category = $category;
        $this->categoryId = $category?->getId();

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

    public function getCreatedByUserId(): string
    {
        return $this->createdByUserId;
    }

    public function getCreatedByUser(): User
    {
        return $this->createdByUser;
    }

    public function setCreatedByUser(User $user): self
    {
        $this->createdByUser = $user;
        $this->createdByUserId = $user->getId();

        return $this;
    }

    public function getResponseId(): ?string
    {
        return $this->responseId;
    }

    public function getResponse(): ?ActivityGrossanlassWishResponse
    {
        return $this->response;
    }

    public function setResponse(?ActivityGrossanlassWishResponse $response): self
    {
        $this->response = $response;
        $this->responseId = $response?->getId();

        return $this;
    }

    public function getCreatedAt(): \DateTime
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): \DateTime
    {
        return $this->updatedAt;
    }

    public function touchUpdatedAt(): self
    {
        $this->updatedAt = new \DateTime();

        return $this;
    }
}
