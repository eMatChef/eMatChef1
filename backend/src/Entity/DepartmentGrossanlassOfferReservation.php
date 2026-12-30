<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Reservierung eines Angebots. Sie sperrt die Menge, bis der `ga-mw` bestätigt oder ablehnt; ohne Reaktion verfällt sie
 * nach 7 Tagen (Entscheid PO, 2026-10-27). Käuferdaten werden nicht gelöscht (Prüfung durch den PO, Frage 6).
 */
#[ORM\Entity]
#[ORM\Table(name: 'department_grossanlass_offer_reservation')]
#[ORM\Index(name: 'idx_ga_offer_res_offer', columns: ['offer_id', 'status'])]
#[ORM\UniqueConstraint(name: 'uq_ga_offer_reservation_checkout', columns: ['checkout_key', 'offer_id'])]
class DepartmentGrossanlassOfferReservation
{
    public const STATUS_RESERVED = 'reserved';
    public const STATUS_CONFIRMED = 'confirmed';
    public const STATUS_REJECTED = 'rejected';
    /** Übergeben: erst damit gilt die Menge als verkauft (Entscheid PO, 2026-10-27). */
    public const STATUS_HANDED_OVER = 'handed_over';
    public const VALID_DAYS = 7;

    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 25)]
    private string $id;

    #[ORM\Column(name: 'offer_id', type: 'string', length: 25)]
    private string $offerId;

    #[ORM\Column(name: 'department_id', type: 'string', length: 25)]
    private string $departmentId;

    #[ORM\Column(type: 'integer')]
    private int $quantity;

    #[ORM\Column(name: 'buyer_name', type: 'string', length: 255)]
    private string $buyerName;

    #[ORM\Column(name: 'buyer_email', type: 'string', length: 180)]
    private string $buyerEmail;

    #[ORM\Column(name: 'buyer_phone', type: 'string', length: 64, options: ['default' => ''])]
    private string $buyerPhone = '';

    #[ORM\Column(name: 'buyer_address', type: 'string', length: 500, options: ['default' => ''])]
    private string $buyerAddress = '';

    #[ORM\Column(type: 'string', length: 12, options: ['default' => self::STATUS_RESERVED])]
    private string $status = self::STATUS_RESERVED;

    #[ORM\Column(name: 'expires_at', type: 'datetime')]
    private \DateTime $expiresAt;

    #[ORM\Column(name: 'decided_by_user_id', type: 'string', length: 25, nullable: true)]
    private ?string $decidedByUserId = null;

    #[ORM\Column(name: 'created_at', type: 'datetime')]
    private \DateTime $createdAt;

    /** Vom Browser vergeben: Derselbe Checkout reserviert auch beim erneuten Senden nur einmal. */
    #[ORM\Column(name: 'checkout_key', type: 'string', length: 36, nullable: true)]
    private ?string $checkoutKey;

    public function __construct(string $offerId, string $departmentId, int $quantity, string $buyerName, string $buyerEmail, ?string $checkoutKey = null)
    {
        $this->checkoutKey = $checkoutKey;
        $this->offerId = $offerId;
        $this->departmentId = $departmentId;
        $this->quantity = $quantity;
        $this->buyerName = $buyerName;
        $this->buyerEmail = $buyerEmail;
        $this->createdAt = new \DateTime();
        $this->expiresAt = new \DateTime('+' . self::VALID_DAYS . ' days');
    }

    public function getId(): string { return $this->id; }
    public function setId(string $id): self { $this->id = $id; return $this; }
    public function getCheckoutKey(): ?string { return $this->checkoutKey; }
    public function getOfferId(): string { return $this->offerId; }
    public function getDepartmentId(): string { return $this->departmentId; }
    public function getQuantity(): int { return $this->quantity; }
    public function getBuyerName(): string { return $this->buyerName; }
    public function getBuyerEmail(): string { return $this->buyerEmail; }
    public function getBuyerPhone(): string { return $this->buyerPhone; }
    public function getBuyerAddress(): string { return $this->buyerAddress; }
    public function setContact(string $phone, string $address): self { $this->buyerPhone = $phone; $this->buyerAddress = $address; return $this; }
    public function getStatus(): string { return $this->status; }
    public function getExpiresAt(): \DateTime { return $this->expiresAt; }
    public function getCreatedAt(): \DateTime { return $this->createdAt; }
    public function getDecidedByUserId(): ?string { return $this->decidedByUserId; }

    public function decide(string $status, string $userId): void
    {
        $this->status = $status;
        $this->decidedByUserId = $userId;
    }

    /** Aktiv: sperrt die Menge (reserviert und nicht verfallen, oder bestätigt). */
    public function isActive(\DateTime $now): bool
    {
        return $this->status === self::STATUS_CONFIRMED || $this->status === self::STATUS_HANDED_OVER || ($this->status === self::STATUS_RESERVED && $this->expiresAt > $now);
    }
}
