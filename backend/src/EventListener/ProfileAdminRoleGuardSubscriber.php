<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Entity\Profile;
use App\Exception\InvalidProfileRolesException;
use App\Service\Admin\AdminCapabilityRegistry;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\PrePersistEventArgs;
use Doctrine\ORM\Event\PreUpdateEventArgs;
use Doctrine\ORM\Events;

/**
 * Ein Profil hat höchstens eine Adminrolle (`ROLE_SUPERADMIN`, `ROLE_ORGANISATIONSCHEF`, `ROLE_SUBORGCHEF`);
 * `ROLE_WEBADMIN` ist ein Zusatzrecht und frei kombinierbar (knowledge/02_core/01).
 */
#[AsDoctrineListener(event: Events::prePersist)]
#[AsDoctrineListener(event: Events::preUpdate)]
final class ProfileAdminRoleGuardSubscriber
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
        if (!$entity instanceof Profile) {
            return;
        }
        $admin = array_intersect($entity->getRoles(), AdminCapabilityRegistry::ADMIN_PROFILE_ROLES);
        if (\count($admin) > 1) {
            throw new InvalidProfileRolesException('Ein Profil darf höchstens eine Adminrolle haben: ' . implode(', ', $admin));
        }
    }
}
