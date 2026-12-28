<?php

declare(strict_types=1);

namespace App\Service\Inventory;

use App\Entity\InventoryTask;
use App\Entity\InventoryTaskLine;
use App\Entity\MaterialMovement;
use App\Entity\User;
use App\Entity\WorkshopTicket;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\EntityManagerInterface;

/** Antworten der Inventur-API: Liste mit Fortschritt, Zählliste je Lagerort und Auswertung. */
class InventoryTaskView
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private WarehouseStockReader $reader,
    ) {
    }

    /**
     * @param list<InventoryTask> $tasks
     * @return list<array<string, mixed>>
     */
    public function list(array $tasks): array
    {
        $counts = $this->entityManager->getConnection()->fetchAllAssociativeIndexed(
            'SELECT inventory_task_id, COUNT(*) AS total, COUNT(counted_qty) AS counted, COUNT(*) FILTER (WHERE counted_qty <> expected_qty) AS differences FROM inventory_task_line WHERE inventory_task_id IN (?) GROUP BY inventory_task_id',
            [array_map(static fn (InventoryTask $t): string => $t->getId(), $tasks)],
            [ArrayParameterType::STRING],
        );

        return array_map(fn (InventoryTask $t): array => [...$this->head($t), 'counts' => $counts[$t->getId()] ?? ['total' => 0, 'counted' => 0, 'differences' => 0]], $tasks);
    }

    /** @return array<string, mixed> */
    public function detail(InventoryTask $task): array
    {
        /** @var list<InventoryTaskLine> $lines */
        $lines = $this->entityManager->createQuery(
            'SELECT l, m, b, u, p FROM ' . InventoryTaskLine::class . ' l LEFT JOIN l.materialItem m LEFT JOIN l.batch b LEFT JOIN l.countedBy u LEFT JOIN u.profile p WHERE l.task = :task ORDER BY l.materialName, l.id',
        )->setParameter('task', $task)->getResult();
        $stock = $this->reader->read($task->getDepartmentId());
        $positions = $stock->positions();
        $tickets = $this->openTickets($task);

        $places = [];
        $rows = [];
        foreach ($lines as $line) {
            $key = $line->getPlaceKey();
            $places[$key] ??= $stock->places[$key] ?? ['key' => $key, 'kind' => 'none', 'name' => $line->getPlaceLabel(), 'label' => $line->getPlaceLabel(), 'parents' => []];
            $materialId = $line->getMaterialItem()?->getId();
            $now = $positions[WarehouseStock::positionKey((string) $materialId, $line->getBatch()?->getId(), $key)] ?? null;
            // Noch nicht Gezähltes zeigt das Soll von jetzt; mit der Zählung oder dem Abschluss wird es festgehalten
            $live = $task->isEditable() && $line->getCountedQty() === null && $key !== InventoryTaskLine::PLACE_ALL;
            $rows[] = [
                'id' => $line->getId(),
                'material_item_id' => $materialId,
                'material_name' => $line->getMaterialItem()?->getName() ?? $line->getMaterialName(),
                'serialized' => $line->getBatch() !== null,
                'batch_id' => $line->getBatch()?->getId(),
                'serial' => $line->getBatch()?->getSerialNumber() ?? $line->getBatch()?->getLabel(),
                'place_key' => $key,
                'expected_qty' => $live ? ($now['qty'] ?? 0) - ($now['away'] ?? 0) : $line->getExpectedQty(),
                'away_qty' => $live ? $now['away'] ?? 0 : $line->getAwayQty(),
                'activities' => $task->isEditable() ? $now['activities'] ?? [] : [],
                'owners' => $now['owners'] ?? [],
                'counted_qty' => $line->getCountedQty(),
                'put_back_qty' => $line->getPutBackQty(),
                'counted_by' => self::name($line->getCountedBy()),
                'counted_at' => $line->getCountedAt()?->format('c'),
                'reason' => $line->getReason(),
                'reason_note' => $line->getReasonNote(),
                'tickets' => array_values(array_map(
                    static fn (WorkshopTicket $t): array => ['id' => (string) $t->getId(), 'title' => $t->getTitle()],
                    // Betrifft das Ticket ein bestimmtes Stück, steht es nur dort
                    array_filter($tickets[$materialId] ?? [], static fn (WorkshopTicket $t): bool => $line->getBatch() === null || $t->getMaterialBatch() === null || $t->getMaterialBatch() === $line->getBatch()),
                )),
            ];
        }
        // Gestell, Fach, Kiste in der Reihenfolge ihres Wegs; ohne Lagerort zuletzt
        uasort($places, static fn (array $a, array $b): int => ($a['kind'] === 'none') <=> ($b['kind'] === 'none') ?: strnatcasecmp($a['label'], $b['label']));

        return [
            ...$this->head($task),
            'created_by' => self::name($task->getCreatedByUserId() !== null ? $this->entityManager->find(User::class, $task->getCreatedByUserId()) : null),
            'scope' => $task->getScope(),
            'places' => array_values($places),
            'lines' => $rows,
            'bookings' => $this->bookings($task),
        ];
    }

    /**
     * Wo ist ein Artikel eingetragen? Für gescanntes Material, das nicht an diesem Ort auf der Liste steht.
     *
     * @return list<array<string, mixed>>
     */
    public function locate(InventoryTask $task, string $materialId): array
    {
        $stock = $this->reader->read($task->getDepartmentId());

        return array_values(array_map(
            static fn (array $p): array => [...$p, 'place_label' => $stock->label($p['place'])],
            $stock->positions(static fn (array $row): bool => $row['material_id'] === $materialId),
        ));
    }

    /** @return list<array<string, mixed>> Alle Lagerorte des Departments, für die Auswahl */
    public function places(string $departmentId): array
    {
        $places = array_values($this->reader->read($departmentId)->places);
        usort($places, static fn (array $a, array $b): int => ($a['kind'] === 'none') <=> ($b['kind'] === 'none') ?: strnatcasecmp($a['label'], $b['label']));

        return $places;
    }

    /** @return array<string, mixed> */
    private function head(InventoryTask $task): array
    {
        return [
            'id' => $task->getId(),
            'department_id' => $task->getDepartmentId(),
            'title' => $task->getTitle(),
            'status' => $task->getStatus(),
            'status_label' => $task->getStatusLabel(),
            'workshop_ticket_id' => $task->getWorkshopTicketId(),
            'completed_at' => $task->getCompletedAt()?->format('c'),
            'created_at' => $task->getCreatedAt()->format('c'),
            'updated_at' => $task->getUpdatedAt()->format('c'),
        ];
    }

    /** @return array<string, list<WorkshopTicket>> offene Werkstatt-Tickets je Artikel */
    private function openTickets(InventoryTask $task): array
    {
        $tickets = [];
        if ($task->isEditable()) {
            foreach ($this->entityManager->getRepository(WorkshopTicket::class)->findBy([
                'departmentId' => $task->getDepartmentId(),
                'status' => [WorkshopTicket::STATUS_OPEN, WorkshopTicket::STATUS_IN_PROGRESS, WorkshopTicket::STATUS_WAITING_PARTS],
            ]) as $ticket) {
                $tickets[$ticket->getMaterialItemId()][] = $ticket;
            }
        }

        return $tickets;
    }

    /** @return list<array<string, mixed>> */
    private function bookings(InventoryTask $task): array
    {
        return array_map(static fn (MaterialMovement $m): array => [
            'id' => $m->getId(),
            'material_name' => $m->getBatch()->getMaterialItem()->getName(),
            'serial' => $m->getBatch()->getSerialNumber(),
            'kind' => $m->getKind(),
            'qty' => $m->getQty(),
            'reason' => $m->getReason(),
        ], $this->entityManager->getRepository(MaterialMovement::class)->findBy(['refType' => 'inventory_task', 'refId' => $task->getId()], ['id' => 'ASC']));
    }

    private static function name(?User $user): ?string
    {
        return $user?->getProfile()?->getDisplayName();
    }
}
