<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Entity\Membership;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Events;

/**
 * Rollenchef im Grossanlass (Entscheid PO, 2026-10-27, A3): Die erste Person in `ga-mw`, `ga-dc` und `ga-lw` wird
 * automatisch Rollenchef ihrer Rolle, egal welcher Schreibweg (Anlegen des GA, Mitgliederverwaltung, Beitritt, Seed,
 * Befehl) die Mitgliedschaft anlegt oder die Rolle ändert. Hat die Rolle im GA schon einen Rollenchef, bleibt die neue
 * Mitgliedschaft ohne Funktion. Wechselt ein Rollenchef die Rolle, verliert er die Funktion (sie gilt je Rolle).
 */
#[AsDoctrineListener(event: Events::onFlush)]
final class MembershipRoleChiefSubscriber
{
    /** Rollen, deren erster Inhaber automatisch Rollenchef wird. */
    public const AUTO_CHIEF_ROLES = ['ga-mw', 'ga-dc', 'ga-lw'];

    public function onFlush(OnFlushEventArgs $args): void
    {
        $em = $args->getObjectManager();
        $uow = $em->getUnitOfWork();
        $meta = $em->getClassMetadata(Membership::class);

        /** @var list<Membership> $candidates */
        $candidates = [];
        foreach ($uow->getScheduledEntityInsertions() as $entity) {
            if ($entity instanceof Membership) {
                $candidates[] = $entity;
            }
        }
        foreach ($uow->getScheduledEntityUpdates() as $entity) {
            if (!$entity instanceof Membership || !\array_key_exists('role', $uow->getEntityChangeSet($entity))) {
                continue;
            }
            if ($entity->isRoleChief() && !\array_key_exists('isRoleChief', $uow->getEntityChangeSet($entity))) {
                $entity->setIsRoleChief(false);
                $uow->recomputeSingleEntityChangeSet($meta, $entity);
            }
            $candidates[] = $entity;
        }

        /** @var array<string, true> $chiefInFlush Abteilung|Rolle, die in diesem Flush schon einen Rollenchef bekommt */
        $chiefInFlush = [];
        foreach ($candidates as $membership) {
            if ($membership->isRoleChief()) {
                $chiefInFlush[$membership->getDepartmentId() . '|' . $membership->getRole()] = true;
            }
        }

        $conn = $em->getConnection();
        foreach ($candidates as $membership) {
            $role = $membership->getRole();
            $key = $membership->getDepartmentId() . '|' . $role;
            if ($membership->isRoleChief() || !\in_array($role, self::AUTO_CHIEF_ROLES, true) || isset($chiefInFlush[$key])) {
                continue;
            }
            $hasChief = (bool) $conn->fetchOne(
                'SELECT 1 FROM membership WHERE department_id = ? AND role = ? AND is_role_chief = true AND user_id <> ?',
                [$membership->getDepartmentId(), $role, $membership->getUserId()],
            );
            if ($hasChief) {
                continue;
            }
            $membership->setIsRoleChief(true);
            $uow->recomputeSingleEntityChangeSet($meta, $membership);
            $chiefInFlush[$key] = true;
        }
    }
}
