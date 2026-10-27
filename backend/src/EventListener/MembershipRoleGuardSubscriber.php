<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Entity\Membership;
use App\Service\MembershipRoleCatalog;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\PrePersistEventArgs;
use Doctrine\ORM\Event\PreUpdateEventArgs;
use Doctrine\ORM\Events;

/**
 * Jede Mitgliedschaft trägt eine Rolle des Department-Typs (`dep-*` bzw. `ga-*`), egal welcher Schreibweg
 * (Controller, Beitritt, MiData, Seed, Befehl) sie anlegt oder ändert.
 */
#[AsDoctrineListener(event: Events::prePersist)]
#[AsDoctrineListener(event: Events::preUpdate)]
final class MembershipRoleGuardSubscriber
{
    public function prePersist(PrePersistEventArgs $args): void
    {
        $this->check($args->getObject());
    }

    public function preUpdate(PreUpdateEventArgs $args): void
    {
        $this->check($args->getObject());
    }

    private function check(object $entity): void
    {
        if ($entity instanceof Membership) {
            MembershipRoleCatalog::assertAllowed($entity->getDepartment(), $entity->getRole());
        }
    }
}
