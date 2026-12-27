<?php

declare(strict_types=1);

namespace App\Service\Inventory;

use App\Entity\InventoryTask;
use App\Entity\MaterialItem;
use App\Entity\MaterialMovement;
use App\Entity\WorkshopTicket;
use App\Service\Log\LogService;
use App\Service\Material\InsufficientStockException;
use App\Service\Material\MaterialStockService;
use Doctrine\ORM\EntityManagerInterface;

final class InventoryTaskLinkService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private LogService $logService,
        private MaterialStockService $stock,
    ) {
    }

    /**
     * Verknüpft eine Inventur-Aufgabe mit einem abgeschlossenen Inspektions-Ticket.
     *
     * @return array<string, mixed> history changes
     */
    public function linkOnInspectionComplete(WorkshopTicket $ticket, string $inventoryTaskId): array
    {
        if ($ticket->getStrategy() !== WorkshopTicket::STRATEGY_INSPECTION) {
            throw new \InvalidArgumentException('inventory_task_id ist nur für Inspektions-Tickets erlaubt');
        }

        $task = $this->entityManager->getRepository(InventoryTask::class)->find($inventoryTaskId);
        if (!$task instanceof InventoryTask) {
            throw new \InvalidArgumentException('Inventur-Aufgabe nicht gefunden');
        }

        if ($task->getDepartmentId() !== $ticket->getDepartmentId()) {
            throw new \InvalidArgumentException('Inventur-Aufgabe gehört zu einem anderen Department');
        }

        $existingTicketId = $task->getWorkshopTicketId();
        if ($existingTicketId !== null && $existingTicketId !== $ticket->getId()) {
            throw new \InvalidArgumentException('Inventur-Aufgabe ist bereits mit einem anderen Ticket verknüpft');
        }

        $oldStatus = $task->getStatus();
        $task->setWorkshopTicket($ticket);
        $task->setStatus(InventoryTask::STATUS_COMPLETED);
        $task->updateTimestamps();
        if ($oldStatus !== InventoryTask::STATUS_COMPLETED) {
            $this->applyCounts($task);
        }

        return [
            'inventory_task_id' => $task->getId(),
            'inventory_task_status' => ['old' => $oldStatus, 'new' => InventoryTask::STATUS_COMPLETED],
            'workshop_ticket_id' => $ticket->getId(),
        ];
    }

    /**
     * Schreibt für jede gezählte Zeile einer abgeschlossenen Inventur einen Eintrag (Soll → Gezählt) in den Materialverlauf
     * und bucht die Differenz auf den Bestand. Artikel mit Seriennummern und Artikel ohne aktive Charge werden nur
     * protokolliert: welches Stück fehlt, sagt die Zählung nicht.
     *
     * @param list<array<string, mixed>> $alreadyLogged Zeilen, die schon protokolliert sind (Korrektur nach dem Abschluss)
     *
     * @throws InsufficientStockException wenn mehr fehlt, als an Bestand da ist
     */
    public function applyCounts(InventoryTask $task, array $alreadyLogged = []): void
    {
        $changed = [];
        foreach ($task->getLinesJson()['lines'] ?? [] as $line) {
            if (!isset($line['material_item_id'], $line['counted_qty']) || \in_array($line, $alreadyLogged, false)) {
                continue;
            }
            $material = $this->entityManager->find(MaterialItem::class, $line['material_item_id']);
            if ($material === null || $material->getDepartmentId() !== $task->getDepartmentId()) {
                continue;
            }
            $this->logService->material(
                $material,
                'material.inventory',
                ['qty' => ['old' => $line['expected_qty'] ?? null, 'new' => $line['counted_qty']]],
                [['type' => 'inventory_task', 'id' => $task->getId()]],
                $task->getTitle() . (isset($line['notes']) ? ': ' . $line['notes'] : ''),
            );
            $changed[$line['material_item_id']] = $material;
        }

        foreach ($changed as $id => $material) {
            if ($material->getTrackingType() === 'serialized') {
                continue;
            }
            $diff = 0.0;
            foreach ($task->getLinesJson()['lines'] ?? [] as $line) {
                if (($line['material_item_id'] ?? null) === $id && isset($line['counted_qty'], $line['expected_qty'])) {
                    $diff += $line['counted_qty'] - $line['expected_qty'];
                }
            }
            // Schon Gebuchtes abziehen: Korrektur oder erneuter Abschluss derselben Aufgabe
            $booked = (int) $this->entityManager->createQuery(
                'SELECT COALESCE(SUM(m.qty), 0) FROM ' . MaterialMovement::class . " m WHERE m.materialItem = :item AND m.refType = 'inventory_task' AND m.refId = :task",
            )->setParameters(['item' => $material, 'task' => $task->getId()])->getSingleScalarResult();
            $this->stock->adjust($material, (int) round($diff) - $booked, 'Inventur «' . $task->getTitle() . '»', 'inventory_task', $task->getId());
        }
    }
}
