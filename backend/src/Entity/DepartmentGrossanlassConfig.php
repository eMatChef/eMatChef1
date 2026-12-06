<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'department_grossanlass_config')]
class DepartmentGrossanlassConfig
{
    public const STATUS_DRAFT = 'draft';
    public const STATUS_PUBLISHED = 'published';

    public const STRUKTUR_OFFEN = 'offen';
    public const STRUKTUR_VERSCHACHTELT = 'verschachtelt';
    public const STRUKTUR_PARALLEL = 'parallel';

    public const GUEST_ACTIVITY_CAMP = 'camp';
    public const GUEST_ACTIVITY_EVENT = 'event';

    #[ORM\Id]
    #[ORM\Column(name: 'department_id', type: 'string', length: 25)]
    private string $departmentId;

    #[ORM\OneToOne(targetEntity: Department::class, inversedBy: 'grossanlassConfig')]
    #[ORM\JoinColumn(name: 'department_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private Department $department;

    #[ORM\Column(name: 'main_activity_id', type: 'string', length: 25, nullable: true)]
    private ?string $mainActivityId = null;

    #[ORM\ManyToOne(targetEntity: Activity::class)]
    #[ORM\JoinColumn(name: 'main_activity_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?Activity $mainActivity = null;

    #[ORM\Column(type: 'string', length: 20, options: ['default' => self::STATUS_DRAFT])]
    private string $status = self::STATUS_DRAFT;

    #[ORM\Column(name: 'published_at', type: 'datetime', nullable: true)]
    private ?\DateTime $publishedAt = null;

    #[ORM\Column(name: 'published_by_user_id', type: 'string', length: 25, nullable: true)]
    private ?string $publishedByUserId = null;

    #[ORM\Column(name: 'struktur_modus', type: 'string', length: 20, options: ['default' => self::STRUKTUR_OFFEN])]
    private string $strukturModus = self::STRUKTUR_OFFEN;

    #[ORM\Column(name: 'planned_event_start', type: 'datetime')]
    private \DateTime $plannedEventStart;

    #[ORM\Column(name: 'planned_event_end', type: 'datetime', nullable: true)]
    private ?\DateTime $plannedEventEnd = null;

    #[ORM\Column(name: 'location_text', type: 'string', length: 255, options: ['default' => ''])]
    private string $locationText = '';

    #[ORM\Column(type: 'text', options: ['default' => ''])]
    private string $notes = '';

    #[ORM\Column(name: 'guest_activity_type', type: 'string', length: 20, options: ['default' => self::GUEST_ACTIVITY_CAMP])]
    private string $guestActivityType = self::GUEST_ACTIVITY_CAMP;

    #[ORM\Column(name: 'has_guest_departments', type: 'boolean', options: ['default' => false])]
    private bool $hasGuestDepartments = false;

    /** @var list<string> */
    #[ORM\Column(name: 'invite_group_ids', type: 'json', options: ['default' => '[]'])]
    private array $inviteGroupIds = [];

    #[ORM\Column(name: 'venue_address_id', type: 'string', length: 25, nullable: true)]
    private ?string $venueAddressId = null;

    #[ORM\ManyToOne(targetEntity: Address::class)]
    #[ORM\JoinColumn(name: 'venue_address_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?Address $venueAddress = null;

    /** Material und Logistik als zwei getrennte Bereiche führen (Beschaffung trennt dann Fahrzeuge und Material). */
    #[ORM\Column(name: 'material_logistics_separate', type: 'boolean', options: ['default' => false])]
    private bool $materialLogisticsSeparate = false;

    /** Bis zu diesem Betrag darf ohne weitere Freigabe bestellt werden; leer = keine Freigrenze. */
    #[ORM\Column(name: 'procurement_approval_limit', type: 'decimal', precision: 12, scale: 2, nullable: true)]
    private ?string $procurementApprovalLimit = null;

    #[ORM\Column(name: 'procurement_approver_user_id', type: 'string', length: 25, nullable: true)]
    private ?string $procurementApproverUserId = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'procurement_approver_user_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?User $procurementApprover = null;

    /** Weiterverkaufs-Shop: Name am Anlass und Zeitfenster, in dem er offen ist (Angebote enden nicht später). */
    #[ORM\Column(name: 'shop_name', type: 'string', length: 120, nullable: true)]
    private ?string $shopName = null;

    #[ORM\Column(name: 'shop_opens_at', type: 'datetime', nullable: true)]
    private ?\DateTime $shopOpensAt = null;

    #[ORM\Column(name: 'shop_closes_at', type: 'datetime', nullable: true)]
    private ?\DateTime $shopClosesAt = null;

    /** Werkstatt-Ort des Anlasses; leer = Standort des Artikels. */
    #[ORM\Column(name: 'workshop_place_id', type: 'string', length: 25, nullable: true)]
    private ?string $workshopPlaceId = null;

    #[ORM\ManyToOne(targetEntity: DepartmentGrossanlassPlace::class)]
    #[ORM\JoinColumn(name: 'workshop_place_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?DepartmentGrossanlassPlace $workshopPlace = null;

    #[ORM\Column(name: 'logistics_group_id', type: 'string', length: 25, nullable: true)]
    private ?string $logisticsGroupId = null;

    /**
     * Freigabe der Ersteinrichtung (unabhängig von `status`, der Freigabe an Gast-Departments). NULL = Einrichtung offen:
     * nur MW/CMW/OK-Leitung dürfen einrichten, alle anderen GA-Rollen haben noch keinen Zugang. Bestehende Anlässe wurden
     * bei der Einführung freigegeben.
     */
    /** Helferpool-Verwaltung für GA-MW erlaubt (GA-HV/GA-SUBHV immer). */
    #[ORM\Column(name: 'staffing_mw_allowed', type: 'boolean', options: ['default' => true])]
    private bool $staffingMwAllowed = true;

    /** Helferpool-Verwaltung für GA-OK (OK-Leitung) erlaubt. */
    #[ORM\Column(name: 'staffing_ok_allowed', type: 'boolean', options: ['default' => true])]
    private bool $staffingOkAllowed = true;

    #[ORM\Column(name: 'setup_released_at', type: 'datetime', nullable: true)]
    private ?\DateTime $setupReleasedAt = null;

    #[ORM\Column(name: 'setup_released_by_user_id', type: 'string', length: 25, nullable: true)]
    private ?string $setupReleasedByUserId = null;

    #[ORM\ManyToOne(targetEntity: Group::class)]
    #[ORM\JoinColumn(name: 'logistics_group_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?Group $logisticsGroup = null;

    public function isStaffingMwAllowed(): bool
    {
        return $this->staffingMwAllowed;
    }

    public function setStaffingMwAllowed(bool $allowed): self
    {
        $this->staffingMwAllowed = $allowed;

        return $this;
    }

    public function isStaffingOkAllowed(): bool
    {
        return $this->staffingOkAllowed;
    }

    public function setStaffingOkAllowed(bool $allowed): self
    {
        $this->staffingOkAllowed = $allowed;

        return $this;
    }

    public function isSetupReleased(): bool
    {
        return $this->setupReleasedAt !== null;
    }

    public function getSetupReleasedAt(): ?\DateTime
    {
        return $this->setupReleasedAt;
    }

    public function getSetupReleasedByUserId(): ?string
    {
        return $this->setupReleasedByUserId;
    }

    public function setSetupReleased(?\DateTime $at, ?string $byUserId = null): self
    {
        $this->setupReleasedAt = $at;
        $this->setupReleasedByUserId = $at === null ? null : $byUserId;

        return $this;
    }

    public function getDepartmentId(): string
    {
        return $this->departmentId;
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

    public function getMainActivityId(): ?string
    {
        return $this->mainActivityId;
    }

    public function getMainActivity(): ?Activity
    {
        return $this->mainActivity;
    }

    public function setMainActivity(?Activity $activity): self
    {
        $this->mainActivity = $activity;
        $this->mainActivityId = $activity?->getId();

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

    public function getPublishedAt(): ?\DateTime
    {
        return $this->publishedAt;
    }

    public function getPublishedByUserId(): ?string
    {
        return $this->publishedByUserId;
    }

    public function getStrukturModus(): string
    {
        return $this->strukturModus;
    }

    public function setStrukturModus(string $strukturModus): self
    {
        $this->strukturModus = $strukturModus;

        return $this;
    }

    public function getPlannedEventStart(): \DateTime
    {
        return $this->plannedEventStart;
    }

    public function setPlannedEventStart(\DateTime $plannedEventStart): self
    {
        $this->plannedEventStart = $plannedEventStart;

        return $this;
    }

    public function getPlannedEventEnd(): ?\DateTime
    {
        return $this->plannedEventEnd;
    }

    public function setPlannedEventEnd(?\DateTime $plannedEventEnd): self
    {
        $this->plannedEventEnd = $plannedEventEnd;

        return $this;
    }

    public function getLocationText(): string
    {
        return $this->locationText;
    }

    public function setLocationText(string $locationText): self
    {
        $this->locationText = mb_substr(trim($locationText), 0, 255);

        return $this;
    }

    public function getNotes(): string
    {
        return $this->notes;
    }

    public function setNotes(string $notes): self
    {
        $this->notes = $notes;

        return $this;
    }

    public function getGuestActivityType(): string
    {
        return $this->guestActivityType;
    }

    public function setGuestActivityType(string $guestActivityType): self
    {
        $this->guestActivityType = $guestActivityType;

        return $this;
    }

    public function hasGuestDepartments(): bool
    {
        return $this->hasGuestDepartments;
    }

    public function setHasGuestDepartments(bool $hasGuestDepartments): self
    {
        $this->hasGuestDepartments = $hasGuestDepartments;

        return $this;
    }

    /** @return list<string> */
    public function getInviteGroupIds(): array
    {
        return array_values(array_filter($this->inviteGroupIds, static fn ($id) => \is_string($id) && $id !== ''));
    }

    /** @param list<string> $inviteGroupIds */
    public function setInviteGroupIds(array $inviteGroupIds): self
    {
        $ids = [];
        foreach ($inviteGroupIds as $id) {
            if (!\is_string($id)) {
                continue;
            }
            $trim = trim($id);
            if ($trim !== '' && !in_array($trim, $ids, true)) {
                $ids[] = $trim;
            }
        }
        $this->inviteGroupIds = $ids;

        return $this;
    }

    public function getVenueAddressId(): ?string
    {
        return $this->venueAddressId;
    }

    public function setVenueAddressId(?string $venueAddressId): self
    {
        $this->venueAddressId = $venueAddressId;

        return $this;
    }

    public function getVenueAddress(): ?Address
    {
        return $this->venueAddress;
    }

    public function setVenueAddress(?Address $venueAddress): self
    {
        $this->venueAddress = $venueAddress;
        $this->venueAddressId = $venueAddress?->getId();

        return $this;
    }

    public function isMaterialLogisticsSeparate(): bool
    {
        return $this->materialLogisticsSeparate;
    }

    public function setMaterialLogisticsSeparate(bool $separate): self
    {
        $this->materialLogisticsSeparate = $separate;

        return $this;
    }

    public function getProcurementApprovalLimit(): ?string
    {
        return $this->procurementApprovalLimit;
    }

    public function getProcurementApproverUserId(): ?string
    {
        return $this->procurementApproverUserId;
    }

    public function getProcurementApprover(): ?User
    {
        return $this->procurementApprover;
    }

    public function setProcurementApproval(?string $limit, ?User $approver): self
    {
        $this->procurementApprovalLimit = $limit;
        $this->procurementApprover = $approver;
        $this->procurementApproverUserId = $approver?->getId();

        return $this;
    }

    public function getShopName(): ?string { return $this->shopName; }
    public function getShopOpensAt(): ?\DateTime { return $this->shopOpensAt; }
    public function getShopClosesAt(): ?\DateTime { return $this->shopClosesAt; }

    public function setShop(?string $name, ?\DateTime $opensAt, ?\DateTime $closesAt): self
    {
        $this->shopName = $name;
        $this->shopOpensAt = $opensAt;
        $this->shopClosesAt = $closesAt;

        return $this;
    }

    public function isShopOpen(\DateTime $now): bool
    {
        return $this->shopOpensAt !== null && $this->shopClosesAt !== null && $this->shopOpensAt <= $now && $now <= $this->shopClosesAt;
    }

    public function getWorkshopPlaceId(): ?string
    {
        return $this->workshopPlaceId;
    }

    public function setWorkshopPlace(?DepartmentGrossanlassPlace $place): self
    {
        $this->workshopPlace = $place;
        $this->workshopPlaceId = $place?->getId();

        return $this;
    }

    public function getLogisticsGroupId(): ?string
    {
        return $this->logisticsGroupId;
    }

    public function getLogisticsGroup(): ?Group
    {
        return $this->logisticsGroup;
    }

    public function setLogisticsGroup(?Group $group): self
    {
        $this->logisticsGroup = $group;
        $this->logisticsGroupId = $group?->getId();

        return $this;
    }

    public function setPublishedAt(?\DateTime $publishedAt): self
    {
        $this->publishedAt = $publishedAt;

        return $this;
    }

    public function setPublishedByUserId(?string $publishedByUserId): self
    {
        $this->publishedByUserId = $publishedByUserId;

        return $this;
    }

    public function markPublished(string $userId): self
    {
        $this->status = self::STATUS_PUBLISHED;
        $this->publishedAt = new \DateTime();
        $this->publishedByUserId = $userId;

        return $this;
    }
}
