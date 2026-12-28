<?php

declare(strict_types=1);

namespace App\Service\Material;

use App\Entity\MaterialItem;

final class InsufficientStockException extends \DomainException
{
    public function __construct(MaterialItem $material, int $needed, public readonly int $available)
    {
        parent::__construct(sprintf('Nicht genügend Bestand für «%s» (benötigt: %d, verfügbar: %d)', $material->getName(), $needed, $available));
    }
}
