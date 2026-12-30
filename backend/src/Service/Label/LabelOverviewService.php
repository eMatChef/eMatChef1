<?php

declare(strict_types=1);

namespace App\Service\Label;

use App\Entity\LabelOrder;
use App\Entity\PublicCode;
use App\Service\Public\PublicCodeFormat;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Lesende Sichten auf Etiketten: Codes einer Bestellung und welches Etikett auf einem Material klebt.
 * Rechte prüft der Aufrufer.
 */
final class LabelOverviewService
{
    private const PAGE = 50;

    /**
     * Bestellungen je Code (Alias `i`): letzte Lieferung, offene Bestellung und das Etikett vor der ältesten offenen.
     * Bis zur Lieferung klebt noch dieses.
     */
    private const ORDERS = "LEFT JOIN (
        SELECT i.public_code, MAX(o.received_at) AS received_at,
            (ARRAY_AGG(i.previous_origin ORDER BY o.created_at, o.id) FILTER (WHERE o.status IN ('submitted', 'accepted', 'shipped')))[1] AS previous_origin,
            (ARRAY_AGG(o.id ORDER BY o.created_at DESC, o.id DESC) FILTER (WHERE o.status IN ('submitted', 'accepted', 'shipped')))[1] AS order_id
        FROM label_item i JOIN label_order o ON o.id = i.order_id WHERE o.department_id = :department GROUP BY i.public_code
    ) i ON i.public_code = c.public_code";
    private const STUCK = "CASE WHEN c.label_origin = 'ordered' THEN i.previous_origin ELSE c.label_origin END";

    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    /**
     * Codes einer Bestellung mit Stand; bei zugeordneten Material, heutige Menge und Lagerplatz. Menge nur bei Material in
     * Chargen, nicht bei Einzelstücken und Kisten. Ohne Department (Etikettenservice) nichts zum Material; bei
     * vorgedruckten Etiketten dann auch kein Name.
     *
     * @return array{codes: list<array{code: string, status: string, replaced_by: string|null, copies: int, title: string|null, detail: string|null, material_id: string|null, qty: int|null, pack_unit: string|null, place: string|null}>, total: int, counts: array{free: int, assigned: int, blocked: int}, assignable: bool}
     */
    public function orderCodes(string $orderId, ?string $departmentId, string $search = '', int $offset = 0): array
    {
        $order = $this->entityManager->find(LabelOrder::class, $orderId);
        if ($order === null || ($departmentId !== null && $order->getDepartmentId() !== $departmentId)) {
            throw new NotFoundHttpException('Bestellung nicht gefunden');
        }
        if ($order->isNamed()) {
            $params = ['id' => $orderId];
            $source = "SELECT DISTINCT ON (i.public_code) i.public_code AS code, c.status, c.redirect_to_code AS replaced_by, i.snapshot->>'title' AS title, i.snapshot->>'detail' AS detail, CASE WHEN i.entity_type = 'batch' AND c.status = 'active' THEN i.entity_id END AS batch_id, SUM(i.copies) OVER (PARTITION BY i.public_code) AS copies
                FROM label_item i LEFT JOIN public_code c ON c.public_code = i.public_code
                WHERE i.order_id = :id ORDER BY i.public_code, i.id";
        } else {
            $params = ['id' => $order->getBlock()?->getId(), 'copies' => $order->getCopies()];
            $source = "SELECT c.public_code AS code, c.status, COALESCE(l.changes->'public_code'->>'new', c.redirect_to_code) AS replaced_by, m.name AS title, COALESCE(NULLIF(TRIM(b.serial_number), ''), b.label) AS detail, b.id AS batch_id, CAST(:copies AS INTEGER) AS copies
                FROM public_code c
                LEFT JOIN log_dep_material l ON l.action = 'code_block.misprint' AND l.subject_type = 'public_code_block' AND l.subject_id = c.block_id AND l.changes->'public_code'->>'old' = c.public_code
                LEFT JOIN material_batch b ON c.entity_type = 'batch' AND c.status = 'active' AND b.id = c.entity_id LEFT JOIN material_item m ON m.id = b.material_item_id
                WHERE c.block_id = :id";
        }
        $connection = $this->entityManager->getConnection();
        $counts = ['free' => 0, 'assigned' => 0, 'blocked' => 0];
        foreach ($connection->fetchAllKeyValue("SELECT s.status, COUNT(*) FROM ($source) s GROUP BY s.status", $params) as $status => $count) {
            $counts[self::codeStatus((string) $status)] += (int) $count;
        }
        $names = $departmentId !== null || $order->isNamed();
        $like = static fn (string $text): string => '%' . addcslashes($text, '%_\\') . '%';
        $search = trim($search);
        $where = 'true';
        if ($search !== '') {
            $where = 's.code LIKE :code' . ($names ? " OR CONCAT_WS(' ', s.title, s.detail) ILIKE :text" : '');
            $params += ['code' => $like(strtoupper((string) preg_replace('/[\s-]+/', '', $search)))] + ($names ? ['text' => $like($search)] : []);
        }
        $rows = $connection->fetchAllAssociative(
            "SELECT s.*, m.id AS material_id, m.pack_unit, CONCAT_WS(' · ', COALESCE(ad.name, ad.street), r.name, sl.name) AS place,
                CASE WHEN NOT b.is_container AND NOT m.is_container AND m.material_type <> 'physical_combo' AND TRIM(COALESCE(b.serial_number, '')) = '' THEN b.qty END AS qty
             FROM (SELECT s.*, COUNT(*) OVER () AS total FROM ($source) s WHERE $where ORDER BY s.code LIMIT " . self::PAGE . " OFFSET :offset) s
             LEFT JOIN material_batch b ON b.id = s.batch_id
             LEFT JOIN material_item m ON m.id = b.material_item_id
             LEFT JOIN LATERAL (SELECT a.rack_id, a.slot_id FROM batch_storage_allocation a WHERE a.batch_id = b.id AND a.rack_id IS NOT NULL ORDER BY a.qty DESC, a.id LIMIT 1) a ON true
             LEFT JOIN storage_rack r ON r.id = COALESCE(a.rack_id, b.rack_id)
             LEFT JOIN storage_slot sl ON sl.id = COALESCE(a.slot_id, b.slot_id)
             LEFT JOIN address ad ON ad.id = COALESCE(r.storage_address_id, b.storage_address_id, m.storage_address_id)
             ORDER BY s.code",
            $params + ['offset' => max(0, $offset)],
        );

        return [
            'codes' => array_map(static fn (array $row): array => [
                'code' => PublicCodeFormat::formatForPrint((string) $row['code']),
                'status' => self::codeStatus((string) $row['status']),
                'replaced_by' => $row['replaced_by'] === null ? null : PublicCodeFormat::formatForPrint((string) $row['replaced_by']),
                'copies' => (int) $row['copies'],
                'title' => $names ? $row['title'] : null,
                'detail' => $names ? $row['detail'] : null,
            ] + ($departmentId === null ? ['material_id' => null, 'qty' => null, 'pack_unit' => null, 'place' => null] : [
                'material_id' => $row['material_id'],
                'qty' => $row['qty'] === null ? null : (int) $row['qty'],
                'pack_unit' => $row['pack_unit'],
                'place' => $row['place'] ?: null,
            ]), $rows),
            'total' => (int) ($rows[0]['total'] ?? 0),
            'counts' => $counts,
            // Vorgedruckte Codes lassen sich ab dem Versand zuordnen.
            'assignable' => $order->getBlock()?->getReleasedAt() !== null,
        ];
    }

    private static function codeStatus(string $status): string
    {
        return match ($status) {
            PublicCode::STATUS_RESERVED => 'free',
            PublicCode::STATUS_ACTIVE => 'assigned',
            default => 'blocked',
        };
    }

    /**
     * Anzahl Chargen und Einzelstücke je Material nach dem Etikett, das heute klebt. Die Kiste einer Kombo zählt auch bei der Kombo.
     *
     * @return array<string, array{self: int, delivered: int, other: int}> nur Material mit mindestens einem bekannten Etikett
     */
    public function materialLabels(string $departmentId): array
    {
        [$stuck, $orders] = [self::STUCK, self::ORDERS];
        $labels = [];
        foreach ($this->entityManager->getConnection()->iterateAssociative(
            "SELECT s.material_id, COUNT(*) FILTER (WHERE s.origin = 'self') AS self, COUNT(*) FILTER (WHERE s.origin = 'delivered') AS delivered, COUNT(*) AS total
             FROM (
                SELECT t.material_id, $stuck AS origin FROM (
                    SELECT m.id AS material_id, b.id AS batch_id FROM material_item m JOIN material_batch b ON b.material_item_id = m.id AND b.status = 'active' WHERE m.department_id = :department AND m.deleted_at IS NULL
                    UNION
                    SELECT m.id, m.linked_container_batch_id FROM material_item m WHERE m.department_id = :department AND m.deleted_at IS NULL AND m.linked_container_batch_id IS NOT NULL
                ) t LEFT JOIN public_code c ON c.entity_type = 'batch' AND c.entity_id = t.batch_id AND c.department_id = :department AND c.status = 'active' $orders
             ) s GROUP BY s.material_id HAVING COUNT(*) FILTER (WHERE s.origin IN ('self', 'delivered')) > 0",
            ['department' => $departmentId],
        ) as $row) {
            $labels[(string) $row['material_id']] = ['self' => (int) $row['self'], 'delivered' => (int) $row['delivered'], 'other' => $row['total'] - $row['self'] - $row['delivered']];
        }

        return $labels;
    }

    /**
     * Etikett je Charge: `origin` wie im Register, `stuck` was heute klebt, `since` soweit bekannt, `order` die offene Bestellung,
     * `latest` die neueste nicht stornierte mit den Etiketten dieser Charge und `orders` ihre Anzahl.
     *
     * @param list<string> $batchIds
     * @return array<string, array{origin: string, stuck: string|null, since: string|null, order: array{number: string, status: string, created_at: string}|null, latest: array{id: string, number: string, status: string, created_at: string, labels: int}|null, orders: int}>
     */
    public function batchLabels(string $departmentId, array $batchIds): array
    {
        if ($batchIds === []) {
            return [];
        }
        [$stuck, $orders] = [self::STUCK, self::ORDERS];
        $rows = $this->entityManager->getConnection()->fetchAllAssociative(
            "SELECT s.*, CASE s.stuck WHEN 'delivered' THEN s.delivered_at
                WHEN 'self' THEN (SELECT MAX(p.printed_at) FROM print_task_item p WHERE p.department_id = :department AND p.status = 'printed' AND p.entity_type = 'batch' AND p.entity_id = s.entity_id) END AS since
             FROM (SELECT c.entity_id, COALESCE(c.label_origin, 'unknown') AS origin, $stuck AS stuck, COALESCE(i.received_at, c.assigned_at) AS delivered_at, i.order_id
                FROM public_code c $orders WHERE c.department_id = :department AND c.entity_type = 'batch' AND c.status = 'active' AND c.entity_id IN (:batches)) s",
            ['department' => $departmentId, 'batches' => $batchIds],
            ['batches' => ArrayParameterType::STRING],
        );
        $latest = $this->entityManager->getConnection()->fetchAllAssociativeIndexed(
            "SELECT DISTINCT ON (s.entity_id) s.entity_id, s.id, s.labels, COUNT(*) OVER (PARTITION BY s.entity_id) AS orders
             FROM (SELECT i.entity_id, o.id, o.created_at, SUM(i.copies) AS labels FROM label_item i JOIN label_order o ON o.id = i.order_id
                WHERE o.department_id = :department AND o.status <> 'cancelled' AND i.entity_type = 'batch' AND i.entity_id IN (:batches) GROUP BY i.entity_id, o.id) s
             ORDER BY s.entity_id, s.created_at DESC, s.id DESC",
            ['department' => $departmentId, 'batches' => $batchIds],
            ['batches' => ArrayParameterType::STRING],
        );
        $orders = [];
        foreach ($this->entityManager->getRepository(LabelOrder::class)->findBy(['id' => array_values(array_unique(array_filter([...array_column($rows, 'order_id'), ...array_column($latest, 'id')])))]) as $order) {
            $orders[(string) $order->getId()] = array_intersect_key($order->toArray(), ['number' => true, 'status' => true, 'created_at' => true]);
        }
        $labels = [];
        foreach ($rows as $row) {
            $last = $latest[$row['entity_id']] ?? null;
            $labels[(string) $row['entity_id']] = [
                'origin' => (string) $row['origin'],
                'stuck' => \in_array($row['stuck'], [PublicCode::LABEL_SELF, PublicCode::LABEL_DELIVERED], true) ? $row['stuck'] : null,
                'since' => $row['since'] === null ? null : substr((string) $row['since'], 0, 10),
                'order' => $orders[$row['order_id'] ?? ''] ?? null,
                'latest' => $last === null ? null : ['id' => (string) $last['id'], 'labels' => (int) $last['labels']] + $orders[$last['id']],
                'orders' => (int) ($last['orders'] ?? 0),
            ];
        }

        return $labels;
    }
}
