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
#[ORM\Index(name: 'idx_label_order_checkout', columns: ['checkout_key'])]
#[ORM\Index(name: 'idx_label_order_assigned', columns: ['assigned_user_id'])]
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

    /** Beschriftete Etiketten ({@see LabelItem}): Anzahl verschiedener Codes. null = Etiketten auf Vorrat mit Code-Block. */
    #[ORM\Column(name: 'named_codes', type: 'integer', nullable: true)]
    private ?int $namedCodes = null;

    /** Bestellungen desselben Checkouts: Der Versand steht nur bei einer davon. */
    #[ORM\Column(name: 'checkout_key', type: 'string', length: 36, nullable: true)]
    private ?string $checkoutKey = null;

    #[ORM\Column(name: 'created_at', type: 'datetime')]
    private \DateTime $createdAt;

    #[ORM\Column(name: 'accepted_at', type: 'datetime', nullable: true)]
    private ?\DateTime $acceptedAt = null;

    /** Vom Etikettenservice bestätigt: Alle Etiketten sind brauchbar gedruckt. */
    #[ORM\Column(name: 'printed_at', type: 'datetime', nullable: true)]
    private ?\DateTime $printedAt = null;

    /** Wer druckt und versendet; das Department sieht nur «In Druck gegeben». */
    #[ORM\Column(name: 'assigned_user_id', type: 'string', length: 25, nullable: true)]
    private ?string $assignedUserId = null;

    #[ORM\Column(name: 'assigned_at', type: 'datetime', nullable: true)]
    private ?\DateTime $assignedAt = null;

    #[ORM\Column(name: 'shipped_at', type: 'datetime', nullable: true)]
    private ?\DateTime $shippedAt = null;

    #[ORM\Column(name: 'received_at', type: 'datetime', nullable: true)]
    private ?\DateTime $receivedAt = null;

    #[ORM\Column(name: 'paid_at', type: 'datetime', nullable: true)]
    private ?\DateTime $paidAt = null;

    #[ORM\Column(name: 'cancelled_at', type: 'datetime', nullable: true)]
    private ?\DateTime $cancelledAt = null;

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
        /** Etiketten mit demselben Code; `quantity` zählt alle Etiketten */
        #[ORM\Column(type: 'integer', options: ['default' => 1])]
        private int $copies = 1,
    ) {
        $this->productName = $product->getName();
        $this->size = $product->getSize();
        $this->shippingCents = $product->getShippingCents();
        $this->createdAt = new \DateTime();
    }

    /**
     * Beschriftete Etiketten aus dem Warenkorb. Bei mehreren Grössen bleibt `size` leer; jede Position nennt ihre eigene.
     *
     * @param non-empty-list<LabelProduct> $products
     */
    public static function named(string $departmentId, array $products, int $quantity, int $codes, int $priceCents, int $shippingCents, string $address, ?string $userId): self
    {
        $order = new self($departmentId, $products[0], $quantity, $priceCents, $address, $userId);
        $order->productName = mb_strimwidth(implode(', ', array_map(static fn (LabelProduct $product): string => $product->getName(), $products)), 0, 120, '…');
        $order->size = \count(array_unique(array_map(static fn (LabelProduct $product): string => $product->getSize(), $products))) === 1 ? $products[0]->getSize() : '';
        $order->shippingCents = $shippingCents;
        $order->namedCodes = $codes;

        return $order;
    }

    public function inCheckout(string $key, int $shippingCents): self
    {
        $this->checkoutKey = $key;
        $this->shippingCents = $shippingCents;

        return $this;
    }

    public function getCheckoutKey(): ?string
    {
        return $this->checkoutKey;
    }

    public function getShippingCents(): int
    {
        return $this->shippingCents;
    }

    /** Eine stornierte Bestellung gibt den Versand an eine andere desselben Checkouts weiter. */
    public function moveShippingTo(self $other): void
    {
        $other->shippingCents += $this->shippingCents;
        $this->shippingCents = 0;
    }

    public function isNamed(): bool
    {
        return $this->namedCodes !== null;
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

    /** Bestellnummer für Menschen aus der ID (Präfix, Jahr, Zufall): `ET-2026-3YECH032`. */
    public function getNumber(): string
    {
        return sprintf('ET-%s-%s', substr((string) $this->id, 3, 4), strtoupper(substr((string) $this->id, -8)));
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

    public function getProductName(): string
    {
        return $this->productName;
    }

    public function getTotalCents(): int
    {
        return $this->priceCents + $this->shippingCents;
    }

    public function getSize(): string
    {
        return $this->size;
    }

    public function getQuantity(): int
    {
        return $this->quantity;
    }

    /** Verschiedene Codes; `getQuantity()` zählt die Etiketten. */
    public function getCodes(): int
    {
        return $this->namedCodes ?? intdiv($this->quantity, $this->copies);
    }

    public function getCopies(): int
    {
        return $this->copies;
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

    public function accept(?PublicCodeBlock $block): void
    {
        $this->block = $block;
        $this->status = self::STATUS_ACCEPTED;
        $this->acceptedAt = new \DateTime();
    }

    public function isPrinted(): bool
    {
        return $this->printedAt !== null;
    }

    public function setPrinted(bool $printed): void
    {
        $this->printedAt = $printed ? new \DateTime() : null;
    }

    public function getAssignedUserId(): ?string
    {
        return $this->assignedUserId;
    }

    public function assignTo(?string $userId): void
    {
        $this->assignedUserId = $userId;
        $this->assignedAt = $userId === null ? null : new \DateTime();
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
        $this->cancelledAt = new \DateTime();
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
            'number' => $this->getNumber(),
            'product_name' => $this->productName,
            'size' => $this->size,
            'quantity' => $this->quantity,
            'copies' => $this->copies,
            'codes' => $this->getCodes(),
            'named' => $this->isNamed(),
            'price_cents' => $this->priceCents,
            'shipping_cents' => $this->shippingCents,
            'address' => $this->address,
            'status' => $this->status,
            'created_at' => $date($this->createdAt),
            'accepted_at' => $date($this->acceptedAt),
            'assigned_at' => $date($this->assignedAt),
            'printed_at' => $date($this->printedAt),
            'shipped_at' => $date($this->shippedAt),
            'received_at' => $date($this->receivedAt),
            'paid_at' => $date($this->paidAt),
            'cancelled_at' => $date($this->cancelledAt),
        ];
    }
}
