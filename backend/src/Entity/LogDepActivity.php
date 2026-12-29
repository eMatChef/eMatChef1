<?php

declare(strict_types=1);

namespace App\Entity;

use App\Entity\Log\AbstractLogEntry;
use Doctrine\ORM\Mapping as ORM;

/**
 * Verlauf Aktivität (ersetzt `activity_history`): Aktivität, Status, Positionen, Packen/Ausgabe/Rücknahme, Meldungen, Fahrzeuge.
 * Hauptobjekt ist die Aktivität; betroffene Materialien und Chargen stehen in `related`.
 */
#[ORM\Entity]
#[ORM\Table(name: 'log_dep_activity')]
#[ORM\Index(name: 'idx_log_dep_activity_subject', columns: ['subject_type', 'subject_id', 'occurred_at'])]
#[ORM\Index(name: 'idx_log_dep_activity_department', columns: ['department_id', 'occurred_at'])]
#[ORM\Index(name: 'idx_log_dep_activity_actor', columns: ['actor_user_id', 'occurred_at'])]
class LogDepActivity extends AbstractLogEntry
{
}
