<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Position im Shop-Warenkorb eines Departments (knowledge/02_core/02_Public-Codes-und-QR.md): vorgedruckte Etiketten, ein
 * Weiterverkaufs-Angebot oder ein Artikel einer Lieferantenfirma. Beschriftete Etiketten liegen als {@see LabelItem} ohne Bestellung im selben Warenkorb.
 */
#[ORM\Entity]
#[ORM\Table(name: 'shop_cart_item')]
#[ORM\UniqueConstraint(name: 'uq_shop_cart_item', columns: ['department_id', 'kind', 'ref_id', 'copies'])]
class ShopCartItem
{
    public const KIND_LABEL = 'label';
    public const KIND_OFFER = 'offer';
    public const KIND_ARTICLE = 'article';

    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 25)]
    private ?string $id = null;

    #[ORM\Column(name: 'created_at', type: 'datetime')]
    private \DateTime $createdAt;

    public function __construct(
        #[ORM\Column(name: 'department_id', type: 'string', length: 25)]
        private string $departmentId,
        #[ORM\Column(type: 'string', length: 10)]
        private string $kind,
        /** {@see LabelProduct}, {@see DepartmentGrossanlassOffer} oder {@see SupplierCatalogItem} */
        #[ORM\Column(name: 'ref_id', type: 'string', length: 25)]
        private string $refId,
        #[ORM\Column(type: 'integer')]
        private int $quantity,
        /** Etiketten mit demselben Code; sonst immer 1 */
        #[ORM\Column(type: 'integer', options: ['default' => 1])]
        private int $copies = 1,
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

    public function getKind(): string
    {
        return $this->kind;
    }

    public function getRefId(): string
    {
        return $this->refId;
    }

    public function getQuantity(): int
    {
        return $this->quantity;
    }

    public function setQuantity(int $quantity): void
    {
        $this->quantity = $quantity;
    }

    public function getCopies(): int
    {
        return $this->copies;
    }

    public function getCreatedAt(): \DateTime
    {
        return $this->createdAt;
    }
}
