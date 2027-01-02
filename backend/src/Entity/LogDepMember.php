<?php

declare(strict_types=1);

namespace App\Entity;

use App\Entity\Log\AbstractLogEntry;
use Doctrine\ORM\Mapping as ORM;

/**
 * Verlauf Department: Mitglieder, Beitrittsanfragen, Gruppen, Lagerorte, Einstellungen, Kalender, Adressen.
 * Betrifft ein Eintrag eine Person, steht sie in `target_user_id` und als `member` in Hauptobjekt oder `related`.
 */
#[ORM\Entity]
#[ORM\Table(name: 'log_dep_member')]
#[ORM\Index(name: 'idx_log_dep_member_subject', columns: ['subject_type', 'subject_id', 'occurred_at'])]
#[ORM\Index(name: 'idx_log_dep_member_department', columns: ['department_id', 'occurred_at'])]
#[ORM\Index(name: 'idx_log_dep_member_actor', columns: ['actor_user_id', 'occurred_at'])]
#[ORM\Index(name: 'idx_log_dep_member_target', columns: ['target_user_id', 'occurred_at'])]
class LogDepMember extends AbstractLogEntry
{
}
