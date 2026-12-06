<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Freigabe des Abschlusses durch eine der drei Stellen `mw`, `dc` und Rollenchef `lw`. Alle drei müssen freigeben,
 * bevor der Anlass archiviert werden kann (Entscheid PO, 2026-10-27).
 */
#[ORM\Entity]
#[ORM\Table(name: 'department_grossanlass_closure_approval')]
#[ORM\UniqueConstraint(name: 'uniq_ga_closure_approval_role', columns: ['department_id', 'role'])]
class DepartmentGrossanlassClosureApproval
{
    public const ROLES = ['mw', 'dc', 'lw'];

    #[ORM\Id]
    #[ORM\Column(type: 'string', length: 25)]
    private string $id;

    #[ORM\Column(name: 'department_id', type: 'string', length: 25)]
    private string $departmentId;

    #[ORM\Column(type: 'string', length: 8)]
    private string $role;

    #[ORM\Column(name: 'user_id', type: 'string', length: 25)]
    private string $userId;

    #[ORM\Column(name: 'approved_at', type: 'datetime')]
    private \DateTime $approvedAt;

    public function __construct(string $departmentId, string $role, string $userId)
    {
        $this->departmentId = $departmentId;
        $this->role = $role;
        $this->userId = $userId;
        $this->approvedAt = new \DateTime();
    }

    public function getId(): string { return $this->id; }
    public function setId(string $id): self { $this->id = $id; return $this; }
    public function getDepartmentId(): string { return $this->departmentId; }
    public function getRole(): string { return $this->role; }
    public function getUserId(): string { return $this->userId; }
    public function getApprovedAt(): \DateTime { return $this->approvedAt; }
}
