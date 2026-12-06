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
    /** @var array<string, array{sql: string, columns: list<string>, staffing?: bool, contacts?: bool}> */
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
        'places' => [
            'sql' => "SELECT p.name, p.kind, g.name AS ressort, p.latitude, p.longitude, p.starred FROM department_grossanlass_place p LEFT JOIN \"group\" g ON g.id = p.group_id WHERE p.department_id = :d ORDER BY p.name",
            'columns' => ['Ort', 'Art', 'Ressort', 'Breite', 'Länge', 'Markiert'],
        ],
        'costs' => [
            'sql' => "SELECT c.label, c.cost_kind, c.status, c.soll_chf, c.cash_out_chf, c.deposit_chf, c.deposit_returned_chf, c.proceeds_expected_chf, c.proceeds_actual_chf FROM department_grossanlass_cost c WHERE c.department_id = :d ORDER BY c.label",
            'columns' => ['Position', 'Art', 'Status', 'Soll CHF', 'Ausgabe CHF', 'Depot CHF', 'Depot zurück CHF', 'Erlös erwartet CHF', 'Erlös CHF'],
        ],
        'tours' => [
            'sql' => "SELECT t.name, t.status, v.name AS fahrzeug, t.trailer, t.confirmed_at, t.closed_at, (SELECT COUNT(*) FROM department_grossanlass_tour_item i WHERE i.tour_id = t.id) AS positionen FROM department_grossanlass_tour t LEFT JOIN department_grossanlass_commitment v ON v.id = t.vehicle_id WHERE t.department_id = :d ORDER BY t.name",
            'columns' => ['Tour', 'Status', 'Fahrzeug', 'Anhänger', 'Bestätigt am', 'Abgeschlossen am', 'Positionen'],
        ],
        'movements' => [
            'sql' => "SELECT c.name, m.kind, m.quantity, m.occurred_at, p.name AS ort, m.note FROM department_grossanlass_charge_movement m JOIN department_grossanlass_commitment c ON c.id = m.commitment_id LEFT JOIN department_grossanlass_place p ON p.id = m.place_id WHERE m.department_id = :d ORDER BY m.occurred_at, c.name",
            'columns' => ['Charge', 'Bewegung', 'Menge', 'Zeitpunkt', 'Ort', 'Notiz'],
        ],
        'wishes' => [
            'sql' => "SELECT g.name AS ressort, w.label, w.quantity, w.quantity_unit, w.wish_kind, w.status, w.location, w.valid_from, w.valid_to, w.self_organized FROM activity_grossanlass_wish_line w JOIN activity_grossanlass_round r ON r.id = w.round_id JOIN activity a ON a.id = r.activity_id LEFT JOIN \"group\" g ON g.id = w.group_id WHERE a.department_id = :d ORDER BY g.name, w.label",
            'columns' => ['Ressort', 'Wunsch', 'Menge', 'Einheit', 'Art', 'Status', 'Ort', 'Von', 'Bis', 'Selbst organisiert'],
        ],
        'inquiries' => [
            'sql' => "SELECT i.name, i.place, i.website, i.status, i.asked_at, i.contact_name, i.email, i.phone FROM department_grossanlass_inquiry i WHERE i.department_id = :d ORDER BY i.name",
            'columns' => ['Firma', 'Ort', 'Website', 'Status', 'Angefragt am', 'Kontakt', 'E-Mail', 'Telefon'],
            'contacts' => true,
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
        $allowed = match (true) {
            $def['staffing'] ?? false => $this->access->canManageStaffing($user, $department),
            $def['contacts'] ?? false => $this->access->canSeeCompanyContacts($user, $department),
            default => $this->access->canSeeAnlassOverview($user, $department),
        };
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
