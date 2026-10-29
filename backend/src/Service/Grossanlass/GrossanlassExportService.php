<?php

declare(strict_types=1);

namespace App\Service\Grossanlass;

use App\Entity\Department;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Export des aktuellen Stands je Modul als CSV (UTF-8 mit BOM, Semikolon). Zellen, die mit einer Formel beginnen könnten,
 * erhalten ein Hochkomma. Der PDF-Abschlussbericht ist davon getrennt und wartet auf die Festlegung des Umfangs.
 */
final class GrossanlassExportService
{
    /** @var array<string, array{sql: string, columns: list<string>, staffing?: bool}> */
    private const MODULES = [
        'material' => [
            'sql' => "SELECT c.name, c.family, c.origin, c.owner_kind, c.quantity, c.plate, c.barcode, c.present_from, c.present_to FROM department_grossanlass_commitment c WHERE c.department_id = :d ORDER BY c.name",
            'columns' => ['Name', 'Art', 'Herkunft', 'Eigentum', 'Menge', 'Kennzeichen', 'Barcode', 'Da von', 'Da bis'],
        ],
        'tasks' => [
            'sql' => 'SELECT g.name AS ressort, t.title, t.description, t.status, t.starts_at, t.duration_minutes FROM department_grossanlass_task t LEFT JOIN "group" g ON g.id = t.group_id WHERE t.department_id = :d ORDER BY g.name, t.sort_order',
            'columns' => ['Ressort', 'Aufgabe', 'Beschreibung', 'Status', 'Beginn', 'Dauer (Min.)'],
        ],
        'procurement' => [
            'sql' => "SELECT g.name AS ressort, l.label, l.quantity, l.quantity_unit, l.status, l.wish_kind, o.cost_chf, o.approval_status, o.ordered_at FROM activity_grossanlass_procurement_line l LEFT JOIN \"group\" g ON g.id = l.group_id LEFT JOIN activity_grossanlass_procurement_order o ON o.procurement_line_id = l.id AND o.status = 'confirmed' WHERE l.department_id = :d ORDER BY g.name, l.label",
            'columns' => ['Ressort', 'Position', 'Menge', 'Einheit', 'Status', 'Art', 'Kosten CHF', 'Freigabe', 'Bestellt am'],
        ],
        'helpers' => [
            'sql' => "SELECT h.first_name, h.last_name, h.email, h.phone, h.status, h.source FROM department_grossanlass_helper h WHERE h.department_id = :d ORDER BY h.last_name, h.first_name",
            'columns' => ['Vorname', 'Nachname', 'E-Mail', 'Telefon', 'Status', 'Quelle'],
            'staffing' => true,
        ],
    ];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly GrossanlassAccessService $access,
    ) {
    }

    /** @return list<string> */
    public static function modules(): array
    {
        return array_keys(self::MODULES);
    }

    /** @return array{filename: string, content: string} */
    public function csv(Department $department, User $user, string $module): array
    {
        $this->access->assertGrossanlassDepartment($department);
        $def = self::MODULES[$module] ?? null;
        if ($def === null) {
            throw new \InvalidArgumentException('Unbekanntes Modul');
        }
        $allowed = ($def['staffing'] ?? false)
            ? $this->access->canManageStaffing($user, $department)
            : $this->access->canSeeAnlassOverview($user, $department);
        if (!$allowed) {
            throw new \RuntimeException('Keine Berechtigung für diesen Export');
        }

        $rows = $this->entityManager->getConnection()->fetchAllAssociative($def['sql'], ['d' => $department->getId()]);
        $out = [self::line($def['columns'])];
        foreach ($rows as $row) {
            $out[] = self::line(array_values($row));
        }

        return [
            'filename' => sprintf('%s-%s.csv', $module, (new \DateTime())->format('Y-m-d')),
            'content' => "\xEF\xBB\xBF" . implode("\r\n", $out) . "\r\n",
        ];
    }

    /** @param list<mixed> $cells */
    private static function line(array $cells): string
    {
        return implode(';', array_map(static function (mixed $cell): string {
            $text = $cell === null ? '' : (is_bool($cell) ? ($cell ? '1' : '0') : (string) $cell);
            if ($text !== '' && str_contains('=+-@', $text[0])) {
                $text = "'" . $text;
            }

            return '"' . str_replace('"', '""', $text) . '"';
        }, $cells));
    }
}
