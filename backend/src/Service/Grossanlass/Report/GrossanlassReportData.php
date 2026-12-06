<?php

declare(strict_types=1);

namespace App\Service\Grossanlass\Report;

use App\Entity\Department;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Daten der PDF-Berichte eines Grossanlasses (Abschlussbericht, Zwischenstand): nur lesen, alles auf das Department begrenzt.
 * «Aufträge» sind die Bauprojekte und Aufträge im Ressortbaum (`teilbereich`, `auftrag`) mit ihrem Baustatus.
 */
final class GrossanlassReportData
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    /** @return array<string, mixed> */
    public function summary(Department $department): array
    {
        $conn = $this->entityManager->getConnection();
        $d = [$department->getId()];

        return [
            'orders_by_status' => $conn->fetchAllKeyValue(
                "SELECT COALESCE(NULLIF(build_status, ''), 'open') AS status, COUNT(*) FROM \"group\" WHERE department_id = ? AND grossanlass_kind IN ('teilbereich', 'auftrag') AND archived_at IS NULL GROUP BY 1 ORDER BY 1",
                $d,
            ),
            'tasks_by_status' => $conn->fetchAllKeyValue(
                'SELECT status, COUNT(*) FROM department_grossanlass_task WHERE department_id = ? AND is_default = FALSE GROUP BY status ORDER BY status',
                $d,
            ),
            'material_by_category' => $conn->fetchAllAssociative(
                "SELECT COALESCE(c.name, 'ohne Kategorie') AS category, COUNT(*) AS lots, COALESCE(SUM(m.quantity), 0) AS units
                 FROM department_grossanlass_commitment m LEFT JOIN activity_grossanlass_procurement_category c ON c.id = m.category_id
                 WHERE m.department_id = ? GROUP BY 1 ORDER BY 1",
                $d,
            ),
            'costs_by_group' => $conn->fetchAllAssociative(
                "SELECT COALESCE(g.name, 'Anlass-Topf') AS payer, COALESCE(SUM(k.soll_chf), 0) AS soll, COALESCE(SUM(k.cash_out_chf), 0) AS ist, COALESCE(SUM(k.proceeds_actual_chf), 0) AS proceeds
                 FROM department_grossanlass_cost k LEFT JOIN \"group\" g ON g.id = k.payer_group_id
                 WHERE k.department_id = ? GROUP BY 1 ORDER BY 1",
                $d,
            ),
            'counts' => [
                'orders' => (int) $conn->fetchOne("SELECT COUNT(*) FROM \"group\" WHERE department_id = ? AND grossanlass_kind IN ('teilbereich', 'auftrag')", $d),
                'lots' => (int) $conn->fetchOne('SELECT COUNT(*) FROM department_grossanlass_commitment WHERE department_id = ?', $d),
                'helpers' => (int) $conn->fetchOne("SELECT COUNT(*) FROM department_grossanlass_helper WHERE department_id = ? AND status = 'active'", $d),
            ],
        ];
    }

    /** @return array{orders: list<array<string, mixed>>, material: list<array<string, mixed>>, costs: list<array<string, mixed>>} */
    public function details(Department $department): array
    {
        $conn = $this->entityManager->getConnection();
        $d = [$department->getId()];

        return [
            'orders' => $conn->fetchAllAssociative(
                "SELECT g.name, p.name AS parent, COALESCE(NULLIF(g.build_status, ''), 'open') AS status, g.window_start, g.window_end,
                        (SELECT COUNT(*) FROM department_grossanlass_task t WHERE t.group_id = g.id AND t.is_default = FALSE) AS tasks,
                        (SELECT COUNT(*) FROM department_grossanlass_task t WHERE t.group_id = g.id AND t.is_default = FALSE AND t.status = 'done') AS tasks_done
                 FROM \"group\" g LEFT JOIN \"group\" p ON p.id = g.parent_id
                 WHERE g.department_id = ? AND g.grossanlass_kind IN ('teilbereich', 'auftrag') AND g.archived_at IS NULL ORDER BY p.name, g.name",
                $d,
            ),
            'material' => $conn->fetchAllAssociative(
                "SELECT m.name, m.family, m.origin, m.owner_kind, m.quantity, COALESCE(c.name, '') AS category
                 FROM department_grossanlass_commitment m LEFT JOIN activity_grossanlass_procurement_category c ON c.id = m.category_id
                 WHERE m.department_id = ? ORDER BY c.name, m.name",
                $d,
            ),
            'costs' => $conn->fetchAllAssociative(
                "SELECT k.label, COALESCE(g.name, 'Anlass-Topf') AS payer, k.status, k.soll_chf, k.cash_out_chf, k.proceeds_actual_chf
                 FROM department_grossanlass_cost k LEFT JOIN \"group\" g ON g.id = k.payer_group_id WHERE k.department_id = ? ORDER BY payer, k.label",
                $d,
            ),
        ];
    }
}
