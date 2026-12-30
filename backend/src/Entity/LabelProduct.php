<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Etikett, das eMatChef im Shop anbietet; je Menge ein Preis in Rappen. Bestellungen halten Name und Preis selbst fest ({@see LabelOrder}). */
#[ORM\Entity]
#[ORM\Table(name: 'label_product')]
class LabelProduct
{
    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 25)]
    private ?string $id = null;

    #[ORM\Column(type: 'string', length: 120)]
    private string $name = '';

    /** Schlüssel aus `BlankLabelPdfService::SIZES`. */
    #[ORM\Column(type: 'string', length: 10)]
    private string $size = '';

    /** @var list<array{quantity: int, price_cents: int}> aufsteigend nach Menge */
    #[ORM\Column(type: 'json')]
    private array $prices = [];

    #[ORM\Column(name: 'shipping_cents', type: 'integer')]
    private int $shippingCents = 0;

    #[ORM\Column(type: 'boolean')]
    private bool $active = false;

    /** @param list<array{quantity: int, price_cents: int}> $prices */
    public function update(string $name, string $size, array $prices, int $shippingCents, bool $active): void
    {
        $this->name = $name;
        $this->size = $size;
        $this->prices = $prices;
        $this->shippingCents = $shippingCents;
        $this->active = $active;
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

    public function getName(): string
    {
        return $this->name;
    }

    public function getSize(): string
    {
        return $this->size;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function getShippingCents(): int
    {
        return $this->shippingCents;
    }

    public function priceFor(int $quantity): ?int
    {
        foreach ($this->prices as $price) {
            if ($price['quantity'] === $quantity) {
                return $price['price_cents'];
            }
        }

        return null;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return ['id' => $this->id, 'name' => $this->name, 'size' => $this->size, 'prices' => $this->prices, 'shipping_cents' => $this->shippingCents, 'active' => $this->active];
    }
}
