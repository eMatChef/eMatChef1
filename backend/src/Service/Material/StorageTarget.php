<?php

declare(strict_types=1);

namespace App\Service\Material;

use App\Entity\MaterialBatch;
use App\Entity\StorageRack;
use App\Entity\StorageSlot;

/** Lagerplatz einer Menge: Kiste, sonst Gestell mit oder ohne Fach. */
final class StorageTarget
{
    public function __construct(
        public readonly ?StorageRack $rack,
        public readonly ?StorageSlot $slot = null,
        public readonly ?MaterialBatch $container = null,
    ) {
    }

    public function equals(self $other): bool
    {
        if ($this->container !== null || $other->container !== null) {
            return $this->container?->getId() === $other->container?->getId();
        }

        return $this->rack?->getId() === $other->rack?->getId() && $this->slot?->getId() === $other->slot?->getId();
    }
}
