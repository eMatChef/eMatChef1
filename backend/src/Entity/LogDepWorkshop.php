<?php

declare(strict_types=1);

namespace App\Entity;

use App\Entity\Log\AbstractLogEntry;
use Doctrine\ORM\Mapping as ORM;

/**
 * Verlauf Werkstatt-Ticket (ersetzt `workshop_ticket_history`): Erstellung, Triage, Phasen, Kosten, Abschluss.
 * Hauptobjekt ist das Ticket; Material, Charge, Aktivität und verbrauchte Ersatzteile stehen in `related`.
 */
#[ORM\Entity]
#[ORM\Table(name: 'log_dep_workshop')]
#[ORM\Index(name: 'idx_log_dep_workshop_subject', columns: ['subject_type', 'subject_id', 'occurred_at'])]
#[ORM\Index(name: 'idx_log_dep_workshop_department', columns: ['department_id', 'occurred_at'])]
#[ORM\Index(name: 'idx_log_dep_workshop_actor', columns: ['actor_user_id', 'occurred_at'])]
class LogDepWorkshop extends AbstractLogEntry
{
}
