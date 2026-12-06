<?php

declare(strict_types=1);

namespace App\Util\Id;

use App\Util\IdGenerator;

/**
 * Erzeugt die ID einer Entity nach dem Präfix-Register, inklusive Jahr aus der Jahresregel.
 * Der Doctrine-Subscriber nutzt sie beim Speichern; Code, der die ID vor dem Speichern braucht
 * (Roh-SQL, Verweise vor dem Persistieren), ruft {@see self::create()} auf.
 */
final class EntityIdFactory
{
    public function __construct(private IdYearResolver $years)
    {
    }

    public function create(object $entity): string
    {
        $year = IdRegistry::yearRuleFor($entity::class) === IdRegistry::NONE ? null : $this->years->yearFor($entity);

        return IdGenerator::forEntity($entity, $year);
    }
}
