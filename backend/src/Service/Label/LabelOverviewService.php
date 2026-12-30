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
     * Codes einer Bestellung mit Stand. Ohne Department (Etikettenservice) ohne Verweise ins Material; bei vorgedruckten
     * Etiketten dann auch ohne Namen.
     *
     * @return array{codes: list<array{code: string, status: string, replaced_by: string|null, title: string|null, detail: string|null, material_id: string|null}>, total: int}
     */
    public function orderCodes(string $orderId, ?string $departmentId, string $search = '', int $offset = 0): array
    {
        $order = $this->entityManager->find(LabelOrder::class, $orderId);
        if ($order === null || ($departmentId !== null && $order->getDepartmentId() !== $departmentId)) {
            throw new NotFoundHttpException('Bestellung nicht gefunden');
        }
        if ($order->isNamed()) {
            $id = $orderId;
            $source = "SELECT DISTINCT ON (i.public_code) i.public_code AS code, c.status, NULL AS replaced_by, i.snapshot->>'title' AS title, i.snapshot->>'detail' AS detail, b.material_item_id AS material_id
                FROM label_item i LEFT JOIN public_code c ON c.public_code = i.public_code LEFT JOIN material_batch b ON i.entity_type = 'batch' AND b.id = i.entity_id
                WHERE i.order_id = :id ORDER BY i.public_code, i.id";
        } else {
            $id = $order->getBlock()?->getId();
            $source = "SELECT c.public_code AS code, c.status, l.changes->'public_code'->>'new' AS replaced_by, m.name AS title, COALESCE(NULLIF(TRIM(b.serial_number), ''), b.label) AS detail, m.id AS material_id
                FROM public_code c
                LEFT JOIN log_dep_material l ON l.action = 'code_block.misprint' AND l.subject_type = 'public_code_block' AND l.subject_id = c.block_id AND l.changes->'public_code'->>'old' = c.public_code
                LEFT JOIN material_batch b ON c.entity_type = 'batch' AND b.id = c.entity_id LEFT JOIN material_item m ON m.id = b.material_item_id
                WHERE c.block_id = :id";
        }
        $names = $departmentId !== null || $order->isNamed();
        $like = static fn (string $text): string => '%' . addcslashes($text, '%_\\') . '%';
        $search = trim($search);
        $code = strtoupper((string) preg_replace('/[\s-]+/', '', $search));
        $where = $search === '' ? 'true' : 's.code LIKE :code' . ($names ? " OR CONCAT_WS(' ', s.title, s.detail) ILIKE :text" : '');
        $rows = $this->entityManager->getConnection()->fetchAllAssociative(
            "SELECT s.*, COUNT(*) OVER () AS total FROM ($source) s WHERE $where ORDER BY s.code LIMIT " . self::PAGE . ' OFFSET :offset',
            ['id' => $id, 'offset' => max(0, $offset)] + ($search === '' ? [] : ['code' => $like($code)] + ($names ? ['text' => $like($search)] : [])),
        );

        return [
            'codes' => array_map(static fn (array $row): array => [
                'code' => PublicCodeFormat::formatForPrint((string) $row['code']),
                'status' => match ($row['status']) {
                    PublicCode::STATUS_RESERVED => 'free',
                    PublicCode::STATUS_ACTIVE => 'assigned',
                    default => 'blocked',
                },
                'replaced_by' => $row['replaced_by'] === null ? null : PublicCodeFormat::formatForPrint((string) $row['replaced_by']),
                'title' => $names ? $row['title'] : null,
                'detail' => $names ? $row['detail'] : null,
                'material_id' => $departmentId !== null ? $row['material_id'] : null,
            ], $rows),
            'total' => (int) ($rows[0]['total'] ?? 0),
        ];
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
     * Etikett je Charge: `origin` wie im Register, `stuck` was heute klebt, `since` soweit bekannt, `order` die offene Bestellung.
     *
     * @param list<string> $batchIds
     * @return array<string, array{origin: string, stuck: string|null, since: string|null, order: array{number: string, status: string, created_at: string}|null}>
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
        $orders = [];
        foreach ($this->entityManager->getRepository(LabelOrder::class)->findBy(['id' => array_values(array_unique(array_filter(array_column($rows, 'order_id'))))]) as $order) {
            $orders[(string) $order->getId()] = array_intersect_key($order->toArray(), ['number' => true, 'status' => true, 'created_at' => true]);
        }
        $labels = [];
        foreach ($rows as $row) {
            $labels[(string) $row['entity_id']] = [
                'origin' => (string) $row['origin'],
                'stuck' => \in_array($row['stuck'], [PublicCode::LABEL_SELF, PublicCode::LABEL_DELIVERED], true) ? $row['stuck'] : null,
                'since' => $row['since'] === null ? null : substr((string) $row['since'], 0, 10),
                'order' => $orders[$row['order_id'] ?? ''] ?? null,
            ];
        }

        return $labels;
    }
}
