<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Beschriftetes Etikett für ein bestehendes Objekt (knowledge/02_core/02_Public-Codes-und-QR.md): ohne Bestellung im Warenkorb
 * des Departments, danach Position der Bestellung. `snapshot` hält fest, was gedruckt wird; spätere Namen ändern nichts.
 */
#[ORM\Entity]
#[ORM\Table(name: 'label_item')]
#[ORM\Index(name: 'idx_label_item_order', columns: ['order_id'])]
#[ORM\Index(name: 'idx_label_item_product', columns: ['product_id'])]
#[ORM\UniqueConstraint(name: 'uq_label_item_cart', columns: ['department_id', 'entity_type', 'entity_id', 'product_id'], options: ['where' => '(order_id IS NULL)'])]
class LabelItem
{
    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 25)]
    private ?string $id = null;

    #[ORM\ManyToOne(targetEntity: LabelOrder::class)]
    #[ORM\JoinColumn(name: 'order_id', referencedColumnName: 'id', nullable: true)]
    private ?LabelOrder $order = null;

    /** @var array{template: string, version: int, size: string, title: string, detail: string, contents: list<string>}|null */
    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $snapshot = null;

    #[ORM\Column(name: 'public_code', type: 'string', length: 18, nullable: true)]
    private ?string $publicCode = null;

    /** Herkunft des Etiketts vor der Bestellung, für die Stornierung */
    #[ORM\Column(name: 'previous_origin', type: 'string', length: 16, nullable: true)]
    private ?string $previousOrigin = null;

    #[ORM\Column(name: 'created_at', type: 'datetime')]
    private \DateTime $createdAt;

    public function __construct(
        #[ORM\Column(name: 'department_id', type: 'string', length: 25)]
        private string $departmentId,
        #[ORM\ManyToOne(targetEntity: LabelProduct::class)]
        #[ORM\JoinColumn(name: 'product_id', referencedColumnName: 'id', nullable: false)]
        private LabelProduct $product,
        #[ORM\Column(name: 'entity_type', type: 'string', length: 32)]
        private string $entityType,
        #[ORM\Column(name: 'entity_id', type: 'string', length: 25)]
        private string $entityId,
        #[ORM\Column(type: 'integer')]
        private int $copies,
    ) {
        $this->createdAt = new \DateTime();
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

    public function getDepartmentId(): string
    {
        return $this->departmentId;
    }

    public function getProduct(): LabelProduct
    {
        return $this->product;
    }

    public function getEntityType(): string
    {
        return $this->entityType;
    }

    public function getEntityId(): string
    {
        return $this->entityId;
    }

    public function getCopies(): int
    {
        return $this->copies;
    }

    public function setCopies(int $copies): void
    {
        $this->copies = $copies;
    }

    public function getOrder(): ?LabelOrder
    {
        return $this->order;
    }

    public function getPublicCode(): ?string
    {
        return $this->publicCode;
    }

    public function getPreviousOrigin(): ?string
    {
        return $this->previousOrigin;
    }

    /** @return array{template: string, version: int, size: string, title: string, detail: string, contents: list<string>}|null */
    public function getSnapshot(): ?array
    {
        return $this->snapshot;
    }

    /** @param array{template: string, version: int, size: string, title: string, detail: string, contents: list<string>} $snapshot */
    public function putInOrder(LabelOrder $order, array $snapshot, PublicCode $code): void
    {
        $this->order = $order;
        $this->snapshot = $snapshot;
        $this->publicCode = $code->getPublicCode();
        $this->previousOrigin = $code->getLabelOrigin();
    }
}
