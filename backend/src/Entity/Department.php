<?php

namespace App\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'department')]
#[ORM\Index(name: 'idx_department_merged_into', columns: ['merged_into_id'])]
#[ORM\UniqueConstraint(name: 'uniq_department_demo_scenario_key', columns: ['demo_scenario_key'])]
class Department
{
    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 25)]
    #[ORM\GeneratedValue(strategy: 'NONE')]
    private ?string $id = null; // Nullable für automatische ID-Generierung

    #[ORM\Column(type: 'string', length: 25)]
    private string $organisationId;

    #[ORM\ManyToOne(targetEntity: Organisation::class, inversedBy: 'departments')]
    #[ORM\JoinColumn(name: 'organisation_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private Organisation $organisation;

    #[ORM\Column(type: 'string', length: 255)]
    private string $name;

    #[ORM\Column(name: 'parent_id', type: 'string', length: 25, nullable: true)]
    private ?string $parentId = null;

    #[ORM\ManyToOne(targetEntity: Department::class, inversedBy: 'children')]
    #[ORM\JoinColumn(name: 'parent_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?Department $parent = null;

    #[ORM\OneToMany(mappedBy: 'parent', targetEntity: Department::class)]
    private Collection $children;

    // Rechnungsadresse
    #[ORM\Column(name: 'billing_address_id', type: 'string', length: 25, nullable: true)]
    private ?string $billingAddressId = null;

    #[ORM\ManyToOne(targetEntity: Address::class)]
    #[ORM\JoinColumn(name: 'billing_address_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?Address $billingAddress = null;

    #[ORM\Column(name: 'created_at', type: 'datetime')]
    private \DateTime $createdAt;

    #[ORM\Column(name: 'updated_at', type: 'datetime')]
    private \DateTime $updatedAt;

    #[ORM\OneToMany(mappedBy: 'department', targetEntity: Membership::class, cascade: ['persist', 'remove'], orphanRemoval: true)]
    private Collection $memberships;

    #[ORM\Column(name: 'is_grossanlass', type: 'boolean', options: ['default' => false])]
    private bool $isGrossanlass = false;

    /** Abschluss und Archivierung eines Grossanlasses in einem Schritt (knowledge/04_grossanlass/13); danach nur noch lesbar. */
    #[ORM\Column(name: 'archived_at', type: 'datetime', nullable: true)]
    private ?\DateTime $archivedAt = null;

    #[ORM\Column(name: 'archived_by_user_id', type: 'string', length: 25, nullable: true)]
    private ?string $archivedByUserId = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'archived_by_user_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?User $archivedByUser = null;

    /** Begründung, wenn der Anlass mit offenen Punkten abgeschlossen wurde. */
    #[ORM\Column(name: 'archive_reason', type: 'text', nullable: true)]
    private ?string $archiveReason = null;

    /** Zusammengeführt in dieses Department (knowledge/03_department/10_Abschluss.md); die Quelle ist danach leer und archiviert. */
    #[ORM\Column(name: 'merged_into_id', type: 'string', length: 25, nullable: true)]
    private ?string $mergedIntoId = null;

    /** Demo-Department: eigene, verstellbare Fachzeit (siehe BusinessClock). */
    #[ORM\Column(name: 'demo_mode', type: 'boolean', options: ['default' => false])]
    private bool $demoMode = false;

    /**
     * Stabile Szenario-Identität eines Demo-Departments (materialverwaltung | grossanlass-event | grossanlass-camp).
     * Eindeutig; nur zusammen mit demo_mode (DB-CHECK). Nie aus dem Namen abgeleitet.
     */
    #[ORM\Column(name: 'demo_scenario_key', type: 'string', length: 40, nullable: true)]
    private ?string $demoScenarioKey = null;

    /** Sekunden, die die Fachzeit gegenüber der realen Zeit vor-/nachgeht. Null = reale Zeit. */
    #[ORM\Column(name: 'demo_clock_offset_seconds', type: 'integer', nullable: true)]
    private ?int $demoClockOffsetSeconds = null;

    #[ORM\OneToOne(mappedBy: 'department', targetEntity: DepartmentGrossanlassConfig::class)]
    private ?DepartmentGrossanlassConfig $grossanlassConfig = null;

    public function __construct()
    {
        $this->createdAt = new \DateTime();
        $this->updatedAt = new \DateTime();
        $this->memberships = new ArrayCollection();
        $this->children = new ArrayCollection();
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

    public function getOrganisationId(): string
    {
        return $this->organisationId;
    }

    public function setOrganisationId(string $organisationId): self
    {
        $this->organisationId = $organisationId;
        return $this;
    }

    public function getOrganisation(): Organisation
    {
        return $this->organisation;
    }

    public function setOrganisation(Organisation $organisation): self
    {
        $this->organisation = $organisation;
        $this->organisationId = $organisation->getId();
        return $this;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): self
    {
        $this->name = $name;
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

    public function updateTimestamps(): void
    {
        $this->updatedAt = new \DateTime();
    }

    /**
     * @return Collection<int, Membership>
     */
    public function getMemberships(): Collection
    {
        return $this->memberships;
    }

    public function addMembership(Membership $membership): self
    {
        if (!$this->memberships->contains($membership)) {
            $this->memberships->add($membership);
            $membership->setDepartment($this);
        }
        return $this;
    }

    public function removeMembership(Membership $membership): self
    {
        if ($this->memberships->removeElement($membership)) {
            if ($membership->getDepartment() === $this) {
                $membership->setDepartment(null);
            }
        }
        return $this;
    }

    public function getParentId(): ?string
    {
        return $this->parentId;
    }

    public function setParentId(?string $parentId): self
    {
        $this->parentId = $parentId;
        return $this;
    }

    public function getParent(): ?Department
    {
        return $this->parent;
    }

    public function setParent(?Department $parent): self
    {
        $this->parent = $parent;
        $this->parentId = $parent?->getId();
        return $this;
    }

    /**
     * @return Collection<int, Department>
     */
    public function getChildren(): Collection
    {
        return $this->children;
    }

    public function addChild(Department $child): self
    {
        if (!$this->children->contains($child)) {
            $this->children->add($child);
            $child->setParent($this);
        }
        return $this;
    }

    public function removeChild(Department $child): self
    {
        if ($this->children->removeElement($child)) {
            if ($child->getParent() === $this) {
                $child->setParent(null);
            }
        }
        return $this;
    }

    public function getBillingAddressId(): ?string
    {
        return $this->billingAddressId;
    }

    public function getBillingAddress(): ?Address
    {
        return $this->billingAddress;
    }

    public function setBillingAddress(?Address $address): self
    {
        $this->billingAddress = $address;
        $this->billingAddressId = $address?->getId();
        return $this;
    }

    public function getArchivedAt(): ?\DateTime
    {
        return $this->archivedAt;
    }

    public function getArchivedByUserId(): ?string
    {
        return $this->archivedByUserId;
    }

    public function getArchiveReason(): ?string
    {
        return $this->archiveReason;
    }

    public function isArchived(): bool
    {
        return $this->archivedAt !== null;
    }

    public function archive(\DateTime $at, ?User $by, ?string $reason): self
    {
        $this->archivedAt = $at;
        $this->archivedByUser = $by;
        $this->archivedByUserId = $by?->getId();
        $this->archiveReason = $reason;

        return $this;
    }

    public function unarchive(): self
    {
        $this->archivedAt = null;
        $this->archivedByUser = null;
        $this->archivedByUserId = null;
        $this->archiveReason = null;

        return $this;
    }

    public function getMergedIntoId(): ?string
    {
        return $this->mergedIntoId;
    }

    public function markMergedInto(Department $target, \DateTime $at, ?User $by, string $reason): self
    {
        $this->mergedIntoId = $target->getId();

        return $this->archive($at, $by, $reason);
    }

    public function isGrossanlass(): bool
    {
        return $this->isGrossanlass;
    }

    public function setIsGrossanlass(bool $isGrossanlass): self
    {
        $this->isGrossanlass = $isGrossanlass;

        return $this;
    }

    public function isDemoMode(): bool
    {
        return $this->demoMode;
    }

    public function setDemoMode(bool $demoMode): self
    {
        $this->demoMode = $demoMode;

        return $this;
    }

    public function getDemoScenarioKey(): ?string
    {
        return $this->demoScenarioKey;
    }

    public function setDemoScenarioKey(?string $demoScenarioKey): self
    {
        $this->demoScenarioKey = $demoScenarioKey;

        return $this;
    }

    public function getDemoClockOffsetSeconds(): ?int
    {
        return $this->demoClockOffsetSeconds;
    }

    public function setDemoClockOffsetSeconds(?int $seconds): self
    {
        $this->demoClockOffsetSeconds = $seconds;

        return $this;
    }

    public function getGrossanlassConfig(): ?DepartmentGrossanlassConfig
    {
        return $this->grossanlassConfig;
    }

    public function setGrossanlassConfig(?DepartmentGrossanlassConfig $grossanlassConfig): self
    {
        $this->grossanlassConfig = $grossanlassConfig;

        return $this;
    }
}

