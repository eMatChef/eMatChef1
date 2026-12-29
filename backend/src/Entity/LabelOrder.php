<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Bestellung von Etiketten durch ein Department (knowledge/02_core/02_Public-Codes-und-QR.md). Produkt, Preis und Lieferadresse
 * sind eine Kopie vom Zeitpunkt der Bestellung. Der Code-Block entsteht beim Annehmen.
 */
#[ORM\Entity]
#[ORM\Table(name: 'label_order')]
#[ORM\Index(name: 'idx_label_order_department', columns: ['department_id'])]
#[ORM\Index(name: 'idx_label_order_status', columns: ['status'])]
class LabelOrder
{
    public const STATUS_SUBMITTED = 'submitted';
    public const STATUS_ACCEPTED = 'accepted';
    public const STATUS_SHIPPED = 'shipped';
    public const STATUS_RECEIVED = 'received';
    public const STATUS_CANCELLED = 'cancelled';

    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 25)]
    private ?string $id = null;

    #[ORM\OneToOne(targetEntity: PublicCodeBlock::class)]
    #[ORM\JoinColumn(name: 'block_id', referencedColumnName: 'id', nullable: true)]
    private ?PublicCodeBlock $block = null;

    #[ORM\Column(name: 'product_name', type: 'string', length: 120)]
    private string $productName;

    #[ORM\Column(type: 'string', length: 10)]
    private string $size;

    #[ORM\Column(name: 'shipping_cents', type: 'integer')]
    private int $shippingCents;

    #[ORM\Column(type: 'string', length: 20)]
    private string $status = self::STATUS_SUBMITTED;

    #[ORM\Column(name: 'created_at', type: 'datetime')]
    private \DateTime $createdAt;

    #[ORM\Column(name: 'accepted_at', type: 'datetime', nullable: true)]
    private ?\DateTime $acceptedAt = null;

    #[ORM\Column(name: 'shipped_at', type: 'datetime', nullable: true)]
    private ?\DateTime $shippedAt = null;

    #[ORM\Column(name: 'received_at', type: 'datetime', nullable: true)]
    private ?\DateTime $receivedAt = null;

    #[ORM\Column(name: 'paid_at', type: 'datetime', nullable: true)]
    private ?\DateTime $paidAt = null;

    public function __construct(
        #[ORM\Column(name: 'department_id', type: 'string', length: 25)]
        private string $departmentId,
        LabelProduct $product,
        #[ORM\Column(type: 'integer')]
        private int $quantity,
        #[ORM\Column(name: 'price_cents', type: 'integer')]
        private int $priceCents,
        #[ORM\Column(type: 'text')]
        private string $address,
        #[ORM\Column(name: 'created_by_user_id', type: 'string', length: 25, nullable: true)]
        private ?string $createdByUserId,
    ) {
        $this->productName = $product->getName();
        $this->size = $product->getSize();
        $this->shippingCents = $product->getShippingCents();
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

    public function getCreatedByUserId(): ?string
    {
        return $this->createdByUserId;
    }

    public function getBlock(): ?PublicCodeBlock
    {
        return $this->block;
    }

    public function getSize(): string
    {
        return $this->size;
    }

    public function getQuantity(): int
    {
        return $this->quantity;
    }

    public function getAddress(): string
    {
        return $this->address;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function isPaid(): bool
    {
        return $this->paidAt !== null;
    }

    public function accept(PublicCodeBlock $block): void
    {
        $this->block = $block;
        $this->status = self::STATUS_ACCEPTED;
        $this->acceptedAt = new \DateTime();
    }

    public function ship(): void
    {
        $this->status = self::STATUS_SHIPPED;
        $this->shippedAt = new \DateTime();
    }

    public function receive(): void
    {
        $this->status = self::STATUS_RECEIVED;
        $this->receivedAt = new \DateTime();
    }

    public function cancel(): void
    {
        $this->status = self::STATUS_CANCELLED;
    }

    public function setPaid(bool $paid): void
    {
        $this->paidAt = $paid ? new \DateTime() : null;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        $date = static fn (?\DateTime $value): ?string => $value?->format(\DateTimeInterface::ATOM);

        return [
            'id' => $this->id,
            'product_name' => $this->productName,
            'size' => $this->size,
            'quantity' => $this->quantity,
            'price_cents' => $this->priceCents,
            'shipping_cents' => $this->shippingCents,
            'address' => $this->address,
            'status' => $this->status,
            'created_at' => $date($this->createdAt),
            'accepted_at' => $date($this->acceptedAt),
            'shipped_at' => $date($this->shippedAt),
            'received_at' => $date($this->receivedAt),
            'paid_at' => $date($this->paidAt),
        ];
    }
}
