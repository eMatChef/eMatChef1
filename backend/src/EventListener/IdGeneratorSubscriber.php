<?php

namespace App\EventListener;

use App\Util\Id\EntityIdFactory;
use App\Util\Id\IdRegistry;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\PrePersistEventArgs;
use Doctrine\ORM\Events;

/**
 * Vergibt die ID neuer Entities nach dem Präfix-Register (knowledge/02_core/03_ID-Generator.md).
 * Entities ausserhalb des Registers (Schlüssel = Fremdschlüssel u. a.) behalten ihren Schlüssel.
 */
#[AsDoctrineListener(event: Events::prePersist)]
class IdGeneratorSubscriber
{
    public function __construct(private EntityIdFactory $ids)
    {
    }

    public function prePersist(PrePersistEventArgs $args): void
    {
        $entity = $args->getObject();
        $class = $entity::class;
        if (!IdRegistry::has($class) || !method_exists($entity, 'getId') || !method_exists($entity, 'setId')) {
            return;
        }

        // typed properties: eine nicht initialisierte ID wirft einen Error
        try {
            $currentId = $entity->getId();
            if ($currentId !== null && $currentId !== '') {
                return;
            }
        } catch (\Error) {
        }

        $entity->setId($this->ids->create($entity));
    }
}
