<?php

declare(strict_types=1);

namespace App\Service\Workshop;

use App\Entity\MaterialBatch;
use App\Entity\MaterialItem;
use App\Service\Log\LogService;
use App\Entity\User;
use App\Entity\WorkshopTicket;
use App\Service\Material\MaterialStockService;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Bucht Reste eines abgeschriebenen Hauptmaterials als Ersatzteil/Übungsmaterial ins Lager.
 */
final class WorkshopWriteoffRepurposeService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private LogService $logService,
        private WorkshopSparePartsCategoryBootstrapService $sparePartsCategoryBootstrap,
        private MaterialStockService $stock,
    ) {
    }

    /**
     * @param array<string, mixed> $raw
     *
     * @return array<string, mixed> History-Änderungen
     */
    public function apply(WorkshopTicket $ticket, array $raw, \DateTime $now, ?User $actor): array
    {
        if ($raw === []) {
            return [];
        }

        $targetMaterialId = trim((string) ($raw['material_item_id'] ?? ''));
        if ($targetMaterialId === '') {
            throw new WorkshopTicketCompletionException(
                'writeoff_repurpose.material_item_id ist erforderlich',
                'repurpose_material_required',
            );
        }

        $stockAlreadyBooked = (bool) ($raw['stock_already_booked'] ?? false);
        $quantity = (float) ($raw['quantity'] ?? 0);
        if (!$stockAlreadyBooked && $quantity <= 0) {
            throw new WorkshopTicketCompletionException(
                'writeoff_repurpose.quantity muss grösser als 0 sein',
                'invalid_repurpose_qty',
            );
        }

        $quantityUnit = trim((string) ($raw['quantity_unit'] ?? 'Stk'));
        if ($quantityUnit === '') {
            $quantityUnit = 'Stk';
        }

        $departmentId = $ticket->getDepartmentId();
        $spareCategoryId = $this->sparePartsCategoryBootstrap->ensure($departmentId);
        $sourceMaterial = $ticket->getMaterialItem();

        $targetMaterial = $this->entityManager->getRepository(MaterialItem::class)->find($targetMaterialId);
        if (!$targetMaterial instanceof MaterialItem || $targetMaterial->getDepartmentId() !== $departmentId) {
            throw new WorkshopTicketCompletionException('Ziel-Material nicht gefunden', 'repurpose_material_not_found');
        }
        if ($targetMaterial->getCategoryId() !== $spareCategoryId) {
            throw new WorkshopTicketCompletionException(
                'Ziel-Material muss in der Ersatzteile-Kategorie liegen',
                'repurpose_category_mismatch',
            );
        }

        $repurposeBatchId = null;
        if (!$stockAlreadyBooked) {
            $repurposeBatch = new MaterialBatch();
            $repurposeBatch->setMaterialItem($targetMaterial);
            $repurposeBatch->setBatchType('purchase');
            $repurposeBatch->setStatus('active');
            $repurposeBatch->setLabel('Werkstatt-Umlagerung');
            $repurposeBatch->setNotes(sprintf(
                'Umlagerung aus Workshop-Ticket #%s (%s)',
                $ticket->getId(),
                $sourceMaterial->getName(),
            ));
            $repurposeBatch->setAcquiredOn($now);

            $unitCost = $raw['unit_cost'] ?? $sourceMaterial->getReferencePurchaseUnitChf();
            if ($unitCost !== null && $unitCost !== '' && is_numeric($unitCost)) {
                $repurposeBatch->setUnitValue(number_format((float) $unitCost, 2, '.', ''));
            }

            $this->stock->receive($repurposeBatch, (int) round($quantity), 'Umlagerung aus Workshop-Ticket #' . $ticket->getId(), 'workshop_ticket', $ticket->getId(), $actor);
            $repurposeBatchId = $repurposeBatch->getId();

            $this->createMaterialHistoryEntry($targetMaterial, 'stock_adjustment', [
                'batch_id' => $repurposeBatchId,
                'qty_added' => (int) round($quantity),
                'quantity_unit' => $quantityUnit,
                'source_material_id' => $sourceMaterial->getId(),
                'source_ticket_id' => $ticket->getId(),
            ], $actor, $ticket);
        } else {
            $this->createMaterialHistoryEntry($targetMaterial, 'stock_adjustment', [
                'source_material_id' => $sourceMaterial->getId(),
                'source_ticket_id' => $ticket->getId(),
                'stock_already_booked' => true,
            ], $actor, $ticket);
        }

        $ticketBatch = $ticket->getMaterialBatch();
        if ($ticketBatch instanceof MaterialBatch) {
            $ticketBatch->setStatus('disposed');
            $ticketBatch->setNotes(trim(($ticketBatch->getNotes() ?? '') . ' Abgeschrieben via Ticket #' . $ticket->getId()));
        }

        return [
            'writeoff_repurpose' => [
                'quantity' => $stockAlreadyBooked ? null : $quantity,
                'quantity_unit' => $quantityUnit,
                'target_material_id' => $targetMaterial->getId(),
                'target_material_name' => $targetMaterial->getName(),
                'batch_id' => $repurposeBatchId,
                'stock_already_booked' => $stockAlreadyBooked,
            ],
        ];
    }

    /** Verlaufseintrag am Material; `reason` wird zur Notiz, Charge und Ticket erscheinen in `related`. */
    private function createMaterialHistoryEntry(
        MaterialItem $material,
        string $action,
        array $changes,
        ?User $actor,
        WorkshopTicket $ticket,
    ): void {
        $related = [['type' => 'workshop_ticket', 'id' => (string) $ticket->getId()]];
        if (is_string($changes['batch_id'] ?? null)) {
            $related[] = ['type' => 'batch', 'id' => $changes['batch_id']];
        }
        $note = is_string($changes['reason'] ?? null) ? $changes['reason'] : null;
        unset($changes['reason']);
        $this->logService->material($material, 'material.' . $action, $changes, $related, $note, $actor);
    }
}
