<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Zeltblatt-Struktur (ohne Preise). Ohne Besitzer eine Plattform-Vorlage, sonst die eigene Vorlage einer Firma.
 */
#[ORM\Entity(repositoryClass: \App\Repository\RepairTemplateRepository::class)]
#[ORM\Table(name: 'repair_template')]
#[ORM\UniqueConstraint(name: 'uniq_repair_template_key', columns: ['template_key'])]
#[ORM\Index(name: 'idx_repair_template_active', columns: ['is_active'])]
#[ORM\Index(name: 'idx_repair_template_owner_supplier', columns: ['owner_supplier_company_id'])]
class RepairTemplate
{
    public const MATERIAL_CLASS_TENT = 'tent';

    public const ALL_MATERIAL_CLASSES = [
        self::MATERIAL_CLASS_TENT,
    ];

    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 25)]
    #[ORM\GeneratedValue(strategy: 'NONE')]
    private ?string $id = null;

    #[ORM\Column(name: 'template_key', type: 'string', length: 50)]
    private string $templateKey;

    #[ORM\Column(type: 'string', length: 160)]
    private string $name;

    /** Hersteller des Modells (frei, z. B. für Fremdmarken). */
    #[ORM\Column(type: 'string', length: 120, nullable: true)]
    private ?string $manufacturer = null;

    /** Besitzer-Firma; NULL = Plattform-Vorlage. */
    #[ORM\ManyToOne(targetEntity: SupplierCompany::class)]
    #[ORM\JoinColumn(name: 'owner_supplier_company_id', referencedColumnName: 'id', nullable: true, onDelete: 'CASCADE')]
    private ?SupplierCompany $ownerSupplierCompany = null;

    #[ORM\Column(name: 'material_class', type: 'string', length: 30, options: ['default' => 'tent'])]
    private string $materialClass = self::MATERIAL_CLASS_TENT;

    #[ORM\Column(name: 'structure_json', type: 'json')]
    private array $structureJson = [];

    #[ORM\Column(name: 'diagram_json', type: 'json', nullable: true)]
    private ?array $diagramJson = null;

    #[ORM\Column(name: 'is_active', type: 'boolean', options: ['default' => true])]
    private bool $isActive = true;

    #[ORM\Column(name: 'created_at', type: 'datetime')]
    private \DateTime $createdAt;

    #[ORM\Column(name: 'updated_at', type: 'datetime')]
    private \DateTime $updatedAt;

    public function __construct()
    {
        $this->createdAt = new \DateTime();
        $this->updatedAt = new \DateTime();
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

    public function getTemplateKey(): string
    {
        return $this->templateKey;
    }

    public function setTemplateKey(string $templateKey): self
    {
        $this->templateKey = $templateKey;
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

    public function getManufacturer(): ?string
    {
        return $this->manufacturer;
    }

    public function setManufacturer(?string $manufacturer): self
    {
        $manufacturer = $manufacturer !== null ? trim($manufacturer) : null;
        $this->manufacturer = $manufacturer !== '' ? $manufacturer : null;

        return $this;
    }

    public function getOwnerSupplierCompany(): ?SupplierCompany
    {
        return $this->ownerSupplierCompany;
    }

    public function getOwnerSupplierCompanyId(): ?string
    {
        return $this->ownerSupplierCompany?->getId();
    }

    public function setOwnerSupplierCompany(?SupplierCompany $ownerSupplierCompany): self
    {
        $this->ownerSupplierCompany = $ownerSupplierCompany;

        return $this;
    }

    public function isPlatformTemplate(): bool
    {
        return $this->ownerSupplierCompany === null;
    }

    public function isOwnedBy(string $supplierCompanyId): bool
    {
        return $this->ownerSupplierCompany !== null && $this->ownerSupplierCompany->getId() === $supplierCompanyId;
    }

    public function getMaterialClass(): string
    {
        return $this->materialClass;
    }

    public function setMaterialClass(string $materialClass): self
    {
        $this->materialClass = $materialClass;
        return $this;
    }

    public function getStructureJson(): array
    {
        return $this->structureJson;
    }

    public function setStructureJson(array $structureJson): self
    {
        $this->structureJson = $structureJson;
        return $this;
    }

    public function getDiagramJson(): ?array
    {
        return $this->diagramJson;
    }

    public function setDiagramJson(?array $diagramJson): self
    {
        $this->diagramJson = $diagramJson;
        return $this;
    }

    public function isActive(): bool
    {
        return $this->isActive;
    }

    public function setIsActive(bool $isActive): self
    {
        $this->isActive = $isActive;
        return $this;
    }

    public function getCreatedAt(): \DateTime
    {
        return $this->createdAt;
    }

    public function setCreatedAt(\DateTime $createdAt): self
    {
        $this->createdAt = $createdAt;
        return $this;
    }

    public function getUpdatedAt(): \DateTime
    {
        return $this->updatedAt;
    }

    public function setUpdatedAt(\DateTime $updatedAt): self
    {
        $this->updatedAt = $updatedAt;
        return $this;
    }

    public function updateTimestamps(): void
    {
        $this->updatedAt = new \DateTime();
    }
}
