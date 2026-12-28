<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * MaterialBatch - Einkäufe/Bewegungen
 * 
 * Jedes Material hat mindestens 1 Batch (initial)
 */
#[ORM\Entity]
#[ORM\HasLifecycleCallbacks]
#[ORM\Table(name: 'material_batch')]
#[ORM\Index(name: 'idx_material_batch_acquired', columns: ['acquired_on'])]
#[ORM\Index(name: 'idx_material_batch_conversion_group', columns: ['conversion_group_id'])]
#[ORM\Index(name: 'idx_material_batch_status', columns: ['status'])]
class MaterialBatch
{
    public const OWNER_SELF = 'self';
    public const OWNER_DEPARTMENT = 'department';
    public const OWNER_EXTERNAL = 'external';
    public const OWNER_KINDS = [self::OWNER_SELF, self::OWNER_DEPARTMENT, self::OWNER_EXTERNAL];

    public const ORIGIN_PURCHASE = 'purchase';
    public const ORIGIN_LOAN = 'loan';
    public const ORIGIN_DONATION = 'donation';
    public const ORIGIN_OWN = 'own';
    public const ORIGINS = [self::ORIGIN_PURCHASE, self::ORIGIN_LOAN, self::ORIGIN_DONATION, self::ORIGIN_OWN];

    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 25)]
    #[ORM\GeneratedValue(strategy: 'NONE')]
    private ?string $id = null;

    #[ORM\Column(name: 'material_item_id', type: 'string', length: 25)]
    private string $materialItemId;

    #[ORM\ManyToOne(targetEntity: MaterialItem::class, inversedBy: 'batches')]
    #[ORM\JoinColumn(name: 'material_item_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private MaterialItem $materialItem;

    #[ORM\Column(name: 'supplier_id', type: 'string', length: 25, nullable: true)]
    private ?string $supplierId = null;

    #[ORM\ManyToOne(targetEntity: Address::class)]
    #[ORM\JoinColumn(name: 'supplier_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?Address $supplier = null;

    #[ORM\Column(name: 'acquired_on', type: 'date')]
    private \DateTime $acquiredOn;

    #[ORM\Column(type: 'string', length: 80, nullable: true)]
    private ?string $label = null;

    /** Zwischenspeicher der Summe aller Buchungen; schreibt nur {@see \App\Service\Material\MaterialStockService}. */
    #[ORM\Column(type: 'integer')]
    private int $qty = 0;

    /** Tatsächlicher Wert je Stück: Einkaufs-, Leih- oder Geschenkwert (siehe valueKind). In API und Verlauf heisst er `unit_price`. */
    #[ORM\Column(name: 'unit_value', type: 'decimal', precision: 12, scale: 2, nullable: true)]
    private ?string $unitValue = null;

    #[ORM\Column(type: 'string', length: 3, options: ['default' => 'CHF'])]
    private string $currency = 'CHF';

    /** Art des Werts, folgt aus der Herkunft: purchase, loan, gift. */
    #[ORM\Column(name: 'value_kind', type: 'string', length: 20, options: ['default' => 'purchase'])]
    private string $valueKind = 'purchase';

    /** Geplanter Verkaufspreis je Stück; leer = nicht zum Verkauf. */
    #[ORM\Column(name: 'resale_price', type: 'decimal', precision: 12, scale: 2, nullable: true)]
    private ?string $resalePrice = null;

    /** Wem gehört die Charge? Rückgabepflicht = Eigentümer ist nicht dieses Department (kein eigenes Feld). */
    #[ORM\Column(name: 'owner_kind', type: 'string', length: 20, options: ['default' => self::OWNER_SELF])]
    private string $ownerKind = self::OWNER_SELF;

    #[ORM\ManyToOne(targetEntity: Department::class)]
    #[ORM\JoinColumn(name: 'owner_department_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?Department $ownerDepartment = null;

    #[ORM\ManyToOne(targetEntity: Address::class)]
    #[ORM\JoinColumn(name: 'owner_address_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?Address $ownerAddress = null;

    /** Wie kam die Charge zu uns? Ohne Angabe setzt {@see self::fillOrigin()} sie beim Anlegen. */
    #[ORM\Column(type: 'string', length: 20, options: ['default' => self::ORIGIN_OWN])]
    private ?string $origin = null;

    #[ORM\Column(name: 'external_ref', type: 'string', length: 120, nullable: true)]
    private ?string $externalRef = null;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $notes = null;

    #[ORM\Column(name: 'is_initial', type: 'boolean', options: ['default' => false])]
    private bool $isInitial = false;

    #[ORM\Column(name: 'batch_type', type: 'string', length: 20, options: ['default' => 'purchase'])]
    private string $batchType = 'purchase'; // initial, purchase, writeoff, correction, return, adjustment, donation, found, loan

    #[ORM\Column(type: 'string', length: 20, options: ['default' => 'active'])]
    private string $status = 'active'; // active, inactive, defect, lost

    /** Beleg- bzw. Rechnungsnummer */
    #[ORM\Column(name: 'receipt_ref', type: 'string', length: 100, nullable: true)]
    private ?string $receiptRef = null;

    #[ORM\Column(name: 'serial_number', type: 'string', length: 100, nullable: true)]
    private ?string $serialNumber = null;

    /** Hersteller-/Verpackungs-EAN dieser Charge (kann über Jahre wechseln). */
    #[ORM\Column(type: 'string', length: 13, nullable: true)]
    private ?string $ean = null;

    /** Freier Scan-Code / Fremdbarcode dieser Charge. */
    #[ORM\Column(name: 'barcode_tag', type: 'string', length: 50, nullable: true)]
    private ?string $barcodeTag = null;

    /**
     * Standardlänge / Inhalt dieser Charge in cm (Meterware).
     * Kann vom Material-Stamm abweichen (Lieferant wechselt z. B. 10 m → 12 m Rollen).
     */
    #[ORM\Column(name: 'size_length', type: 'string', length: 120, nullable: true)]
    private ?string $sizeLength = null;

    /**
     * Verpackungseinheit dieser Charge:
     * - bei Stückware: Stück pro VE
     * - bei Meterware (Material pack_unit=m): Meter pro VE
     */
    #[ORM\Column(name: 'pack_size', type: 'integer', nullable: true)]
    private ?int $packSize = null;

    /** Bezeichnung der VE dieser Charge (z. B. Rolle, Karton) — unabhängig von Material.pack_unit=m. */
    #[ORM\Column(name: 'pack_unit', type: 'string', length: 40, nullable: true)]
    private ?string $packUnit = null;

    #[ORM\Column(name: 'expiry_date', type: 'date', nullable: true)]
    private ?\DateTime $expiryDate = null;

    #[ORM\Column(name: 'storage_address_id', type: 'string', length: 25, nullable: true)]
    private ?string $storageAddressId = null;

    #[ORM\ManyToOne(targetEntity: Address::class)]
    #[ORM\JoinColumn(name: 'storage_address_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?Address $storageAddress = null;

    #[ORM\Column(name: 'rack_id', type: 'string', length: 25, nullable: true)]
    private ?string $rackId = null;

    #[ORM\ManyToOne(targetEntity: StorageRack::class)]
    #[ORM\JoinColumn(name: 'rack_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?StorageRack $rack = null;

    #[ORM\Column(name: 'slot_id', type: 'string', length: 25, nullable: true)]
    private ?string $slotId = null;

    #[ORM\ManyToOne(targetEntity: StorageSlot::class)]
    #[ORM\JoinColumn(name: 'slot_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?StorageSlot $slot = null;

    /** Pro Instanz (serialisiert): Behälter, der anderen Inhalt aufnehmen kann; ergänzt material_item.is_container. */
    #[ORM\Column(name: 'is_container', type: 'boolean', options: ['default' => false])]
    private bool $isContainer = false;

    #[ORM\Column(name: 'source_batch_id', type: 'string', length: 25, nullable: true)]
    private ?string $sourceBatchId = null;

    #[ORM\ManyToOne(targetEntity: MaterialBatch::class)]
    #[ORM\JoinColumn(name: 'source_batch_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?MaterialBatch $sourceBatch = null;

    #[ORM\Column(name: 'conversion_group_id', type: 'string', length: 40, nullable: true)]
    private ?string $conversionGroupId = null;

    /** @var \Doctrine\Common\Collections\Collection<int, BatchStorageAllocation> */
    #[ORM\OneToMany(targetEntity: BatchStorageAllocation::class, mappedBy: 'batch', cascade: ['persist', 'remove'], orphanRemoval: true)]
    private \Doctrine\Common\Collections\Collection $allocations;

    #[ORM\Column(name: 'created_at', type: 'datetime')]
    private \DateTime $createdAt;

    public function __construct()
    {
        $this->createdAt = new \DateTime();
        $this->acquiredOn = new \DateTime();
        $this->allocations = new \Doctrine\Common\Collections\ArrayCollection();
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

    public function getMaterialItemId(): string
    {
        return $this->materialItemId;
    }

    public function setMaterialItemId(string $materialItemId): self
    {
        $this->materialItemId = $materialItemId;
        return $this;
    }

    public function getMaterialItem(): MaterialItem
    {
        return $this->materialItem;
    }

    public function setMaterialItem(MaterialItem $materialItem): self
    {
        $this->materialItem = $materialItem;
        $this->materialItemId = $materialItem->getId();
        return $this;
    }

    public function getSupplierId(): ?string
    {
        return $this->supplierId;
    }

    public function setSupplierId(?string $supplierId): self
    {
        $this->supplierId = $supplierId;
        return $this;
    }

    public function getSupplier(): ?Address
    {
        return $this->supplier;
    }

    public function setSupplier(?Address $supplier): self
    {
        $this->supplier = $supplier;
        $this->supplierId = $supplier?->getId();
        return $this;
    }

    public function getAcquiredOn(): \DateTime
    {
        return $this->acquiredOn;
    }

    public function setAcquiredOn(\DateTime $acquiredOn): self
    {
        $this->acquiredOn = $acquiredOn;
        return $this;
    }

    public function getLabel(): ?string
    {
        return $this->label;
    }

    public function setLabel(?string $label): self
    {
        $this->label = $label;
        return $this;
    }

    public function getQty(): int
    {
        return $this->qty;
    }

    /** @internal nur für MaterialStockService: jede Mengenänderung braucht eine Buchung */
    public function applyMovement(int $delta): void
    {
        $this->qty += $delta;
    }

    public function getUnitValue(): ?string
    {
        return $this->unitValue;
    }

    public function setUnitValue(?string $unitValue): self
    {
        $this->unitValue = $unitValue;
        return $this;
    }

    public function getCurrency(): string
    {
        return $this->currency;
    }

    public function getValueKind(): string
    {
        return $this->valueKind;
    }

    public function getResalePrice(): ?string
    {
        return $this->resalePrice;
    }

    public function setResalePrice(?string $resalePrice): self
    {
        $this->resalePrice = $resalePrice;
        return $this;
    }

    public function getOwnerKind(): string
    {
        return $this->ownerKind;
    }

    public function getOwnerDepartment(): ?Department
    {
        return $this->ownerDepartment;
    }

    public function getOwnerAddress(): ?Address
    {
        return $this->ownerAddress;
    }

    /** Ohne Angabe gehört die Charge dem eigenen Department. */
    public function setOwner(Department|Address|null $owner): self
    {
        $this->ownerDepartment = $owner instanceof Department ? $owner : null;
        $this->ownerAddress = $owner instanceof Address ? $owner : null;
        $this->ownerKind = match (true) {
            $owner instanceof Department => self::OWNER_DEPARTMENT,
            $owner instanceof Address => self::OWNER_EXTERNAL,
            default => self::OWNER_SELF,
        };
        return $this;
    }

    /** Gehört die Charge jemand anderem, muss sie zurück. */
    public function isReturnRequired(): bool
    {
        return $this->ownerKind !== self::OWNER_SELF;
    }

    public function getOrigin(): string
    {
        return $this->origin ?? ($this->batchType === 'purchase' || (float) $this->unitValue > 0 || $this->supplier !== null
            ? self::ORIGIN_PURCHASE
            : self::ORIGIN_OWN);
    }

    public function setOrigin(string $origin): self
    {
        $this->origin = $origin;
        $this->valueKind = match ($origin) {
            self::ORIGIN_LOAN => 'loan',
            self::ORIGIN_DONATION => 'gift',
            default => 'purchase',
        };
        return $this;
    }

    #[ORM\PrePersist]
    public function fillOrigin(): void
    {
        $this->setOrigin($this->getOrigin());
    }

    public function getExternalRef(): ?string
    {
        return $this->externalRef;
    }

    public function setExternalRef(?string $externalRef): self
    {
        $this->externalRef = $externalRef;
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

    public function getIsInitial(): bool
    {
        return $this->isInitial;
    }

    public function setIsInitial(bool $isInitial): self
    {
        $this->isInitial = $isInitial;
        return $this;
    }

    public function getBatchType(): string
    {
        return $this->batchType;
    }

    public function setBatchType(string $batchType): self
    {
        $this->batchType = $batchType;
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

    public function getReceiptRef(): ?string
    {
        return $this->receiptRef;
    }

    public function setReceiptRef(?string $receiptRef): self
    {
        $this->receiptRef = $receiptRef;
        return $this;
    }

    public function getExpiryDate(): ?\DateTime
    {
        return $this->expiryDate;
    }

    public function setExpiryDate(?\DateTime $expiryDate): self
    {
        $this->expiryDate = $expiryDate;
        return $this;
    }

    public function getSerialNumber(): ?string
    {
        return $this->serialNumber;
    }

    public function setSerialNumber(?string $serialNumber): self
    {
        $this->serialNumber = $serialNumber;
        return $this;
    }

    public function getEan(): ?string
    {
        return $this->ean;
    }

    public function setEan(?string $ean): self
    {
        $this->ean = $ean;
        return $this;
    }

    public function getBarcodeTag(): ?string
    {
        return $this->barcodeTag;
    }

    public function setBarcodeTag(?string $barcodeTag): self
    {
        $this->barcodeTag = $barcodeTag;
        return $this;
    }

    public function getSizeLength(): ?string
    {
        return $this->sizeLength;
    }

    public function setSizeLength(?string $sizeLength): self
    {
        $this->sizeLength = $sizeLength;
        return $this;
    }

    public function getPackSize(): ?int
    {
        return $this->packSize;
    }

    public function setPackSize(?int $packSize): self
    {
        $this->packSize = $packSize;
        return $this;
    }

    public function getPackUnit(): ?string
    {
        return $this->packUnit;
    }

    public function setPackUnit(?string $packUnit): self
    {
        $this->packUnit = $packUnit;
        return $this;
    }

    public function getStorageAddressId(): ?string
    {
        return $this->storageAddressId;
    }

    public function setStorageAddressId(?string $storageAddressId): self
    {
        $this->storageAddressId = $storageAddressId;
        return $this;
    }

    public function getStorageAddress(): ?Address
    {
        return $this->storageAddress;
    }

    public function setStorageAddress(?Address $storageAddress): self
    {
        $this->storageAddress = $storageAddress;
        $this->storageAddressId = $storageAddress?->getId();
        return $this;
    }

    public function getRackId(): ?string
    {
        return $this->rackId;
    }

    public function setRackId(?string $rackId): self
    {
        $this->rackId = $rackId;
        return $this;
    }

    public function getRack(): ?StorageRack
    {
        return $this->rack;
    }

    public function setRack(?StorageRack $rack): self
    {
        $this->rack = $rack;
        $this->rackId = $rack?->getId();
        return $this;
    }

    public function getSlotId(): ?string
    {
        return $this->slotId;
    }

    public function setSlotId(?string $slotId): self
    {
        $this->slotId = $slotId;
        return $this;
    }

    public function getSlot(): ?StorageSlot
    {
        return $this->slot;
    }

    public function setSlot(?StorageSlot $slot): self
    {
        $this->slot = $slot;
        $this->slotId = $slot?->getId();
        return $this;
    }

    /**
     * Effektiver Gestell-Standort: direktes rack_id oder erster freistehender Allokationsplatz.
     */
    public function getEffectiveRackId(): ?string
    {
        if ($this->rackId !== null && $this->rackId !== '') {
            return $this->rackId;
        }
        foreach ($this->allocations as $allocation) {
            if ($allocation->getContainerBatchId() !== null) {
                continue;
            }
            $rackId = $allocation->getRackId();
            if ($rackId !== null && $rackId !== '') {
                return $rackId;
            }
        }

        return null;
    }

    /**
     * Effektiver Platz-Standort: direktes slot_id oder erster freistehender Allokationsplatz.
     */
    public function getEffectiveSlotId(): ?string
    {
        if ($this->slotId !== null && $this->slotId !== '') {
            return $this->slotId;
        }
        foreach ($this->allocations as $allocation) {
            if ($allocation->getContainerBatchId() !== null) {
                continue;
            }
            $slotId = $allocation->getSlotId();
            if ($slotId !== null && $slotId !== '') {
                return $slotId;
            }
        }

        return null;
    }

    public function getIsContainer(): bool
    {
        return $this->isContainer;
    }

    public function setIsContainer(bool $isContainer): self
    {
        $this->isContainer = $isContainer;
        return $this;
    }

    public function getSourceBatchId(): ?string
    {
        return $this->sourceBatchId;
    }

    public function setSourceBatchId(?string $sourceBatchId): self
    {
        $this->sourceBatchId = $sourceBatchId;
        return $this;
    }

    public function getSourceBatch(): ?MaterialBatch
    {
        return $this->sourceBatch;
    }

    public function setSourceBatch(?MaterialBatch $sourceBatch): self
    {
        $this->sourceBatch = $sourceBatch;
        $this->sourceBatchId = $sourceBatch?->getId();
        return $this;
    }

    public function getConversionGroupId(): ?string
    {
        return $this->conversionGroupId;
    }

    public function setConversionGroupId(?string $conversionGroupId): self
    {
        $this->conversionGroupId = $conversionGroupId;
        return $this;
    }

    /**
     * @return \Doctrine\Common\Collections\Collection<int, BatchStorageAllocation>
     */
    public function getAllocations(): \Doctrine\Common\Collections\Collection
    {
        return $this->allocations;
    }

    public function addAllocation(BatchStorageAllocation $allocation): self
    {
        if (!$this->allocations->contains($allocation)) {
            $this->allocations->add($allocation);
            $allocation->setBatch($this);
        }
        return $this;
    }

    public function removeAllocation(BatchStorageAllocation $allocation): self
    {
        $this->allocations->removeElement($allocation);
        return $this;
    }

    public function getCreatedAt(): \DateTime
    {
        return $this->createdAt;
    }

    /**
     * Berechnet den Gesamtpreis (qty * unitValue)
     */
    public function getTotalPrice(): ?float
    {
        if ($this->unitValue === null) {
            return null;
        }
        return $this->qty * (float) $this->unitValue;
    }
}
