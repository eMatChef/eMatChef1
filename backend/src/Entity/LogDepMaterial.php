<?php

declare(strict_types=1);

namespace App\Entity;

use App\Entity\Log\AbstractLogEntry;
use Doctrine\ORM\Mapping as ORM;

/**
 * Verlauf Material und Charge (ersetzt `material_history`): Artikel, Charge, Lagerort, Bestand, Aufteilen.
 * Hauptobjekt ist das Material; Chargen stehen in `related`.
 */
#[ORM\Entity]
#[ORM\Table(name: 'log_dep_material')]
#[ORM\Index(name: 'idx_log_dep_material_subject', columns: ['subject_type', 'subject_id', 'occurred_at'])]
#[ORM\Index(name: 'idx_log_dep_material_department', columns: ['department_id', 'occurred_at'])]
#[ORM\Index(name: 'idx_log_dep_material_actor', columns: ['actor_user_id', 'occurred_at'])]
class LogDepMaterial extends AbstractLogEntry
{
}
