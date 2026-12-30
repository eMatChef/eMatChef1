<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Bestellanfrage eines Departments an eine Lieferantenfirma (knowledge/02_core/02_Public-Codes-und-QR.md). Artikel und Preise sind
 * eine Kopie vom Zeitpunkt der Anfrage. Nach der Bestätigung läuft die Lieferung über {@see SupplierDelivery}.
 *
 * @phpstan-type Line array{catalog_item_id: string, name: string, sku: string|null, quantity: int, asked_cents: int|null, price_cents: int|null}
 */
#[ORM\Entity]
#[ORM\Table(name: 'supplier_order')]
#[ORM\Index(name: 'idx_supplier_order_department', columns: ['department_id'])]
#[ORM\Index(name: 'idx_supplier_order_company', columns: ['supplier_company_id'])]
#[ORM\UniqueConstraint(name: 'uq_supplier_order_checkout', columns: ['checkout_key', 'supplier_company_id'])]
class SupplierOrder
{
    public const STATUS_REQUESTED = 'requested';
    /** Die Firma hat Preis oder Lieferkosten geändert, das Department muss annehmen. */
    public const STATUS_OFFERED = 'offered';
    public const STATUS_CONFIRMED = 'confirmed';
    public const STATUS_DECLINED = 'declined';
    public const STATUS_CANCELLED = 'cancelled';
    public const OPEN = [self::STATUS_REQUESTED, self::STATUS_OFFERED];

    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 25)]
    private ?string $id = null;

    #[ORM\Column(type: 'string', length: 20)]
    private string $status = self::STATUS_REQUESTED;

    /** Von der Firma genannt */
    #[ORM\Column(name: 'shipping_cents', type: 'integer', options: ['default' => 0])]
    private int $shippingCents = 0;

    /** Bemerkung der Firma, z. B. Lieferfrist oder Grund der Absage */
    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $reply = null;

    #[ORM\Column(name: 'delivery_id', type: 'string', length: 25, nullable: true)]
    private ?string $deliveryId = null;

    #[ORM\Column(name: 'created_at', type: 'datetime')]
    private \DateTime $createdAt;

    #[ORM\Column(name: 'updated_at', type: 'datetime')]
    private \DateTime $updatedAt;

    /**
     * @param list<Line> $lines asked_cents = Preis im Katalog bei der Anfrage, price_cents = Preis der Firma; null = Preis auf Anfrage
     * @param array{name: string, email: string, phone: string, address: string} $contact
     */
    public function __construct(
        #[ORM\Column(name: 'department_id', type: 'string', length: 25)]
        private string $departmentId,
        #[ORM\Column(name: 'supplier_company_id', type: 'string', length: 25)]
        private string $supplierCompanyId,
        #[ORM\Column(type: 'json')]
        private array $lines,
        #[ORM\Column(type: 'json')]
        private array $contact,
        #[ORM\Column(type: 'text', nullable: true)]
        private ?string $note,
        #[ORM\Column(name: 'checkout_key', type: 'string', length: 36)]
        private string $checkoutKey,
        #[ORM\Column(name: 'created_by_user_id', type: 'string', length: 25)]
        private string $createdByUserId,
    ) {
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

    /** Nummer für Menschen aus der ID (Präfix, Jahr, Zufall), wie {@see LabelOrder::getNumber()}: `BA-2026-3YECH032`. */
    public function getNumber(): string
    {
        return sprintf('BA-%s-%s', substr((string) $this->id, 3, 4), strtoupper(substr((string) $this->id, -8)));
    }

    public function getDepartmentId(): string
    {
        return $this->departmentId;
    }

    public function getSupplierCompanyId(): string
    {
        return $this->supplierCompanyId;
    }

    public function getCreatedByUserId(): string
    {
        return $this->createdByUserId;
    }

    public function getCheckoutKey(): string
    {
        return $this->checkoutKey;
    }

    public function getCreatedAt(): \DateTime
    {
        return $this->createdAt;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function setStatus(string $status): void
    {
        $this->status = $status;
        $this->updatedAt = new \DateTime();
    }

    /** @return list<Line> */
    public function getLines(): array
    {
        return $this->lines;
    }

    /** @return array{name: string, email: string, phone: string, address: string} */
    public function getContact(): array
    {
        return $this->contact;
    }

    public function getNote(): ?string
    {
        return $this->note;
    }

    public function getReply(): ?string
    {
        return $this->reply;
    }

    public function setReply(?string $reply): void
    {
        $this->reply = $reply;
    }

    public function getShippingCents(): int
    {
        return $this->shippingCents;
    }

    public function getDeliveryId(): ?string
    {
        return $this->deliveryId;
    }

    public function setDeliveryId(?string $deliveryId): void
    {
        $this->deliveryId = $deliveryId;
    }

    /**
     * Antwort der Firma: Stückpreis je Position und Lieferkosten.
     *
     * @param list<int> $prices
     */
    public function price(array $prices, int $shippingCents): void
    {
        foreach ($this->lines as $i => $line) {
            $this->lines[$i] = ['price_cents' => $prices[$i]] + $line;
        }
        $this->shippingCents = $shippingCents;
    }

    /** Weicht die Antwort der Firma von der Anfrage ab? */
    public function isRepriced(): bool
    {
        foreach ($this->lines as $line) {
            if ($line['price_cents'] !== $line['asked_cents']) {
                return true;
            }
        }

        return $this->shippingCents > 0;
    }

    /** Positionen ohne Preis zählen nicht. */
    public function getTotalCents(): int
    {
        return $this->shippingCents + array_sum(array_map(static fn (array $line): int => ($line['price_cents'] ?? 0) * $line['quantity'], $this->lines));
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'number' => $this->getNumber(),
            'status' => $this->status,
            'lines' => $this->lines,
            'shipping_cents' => $this->shippingCents,
            'total_cents' => $this->getTotalCents(),
            'contact' => $this->contact,
            'note' => $this->note,
            'reply' => $this->reply,
            'delivery_id' => $this->deliveryId,
            'created_at' => $this->createdAt->format(\DateTimeInterface::ATOM),
            'updated_at' => $this->updatedAt->format(\DateTimeInterface::ATOM),
        ];
    }
}
