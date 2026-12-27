<?php

declare(strict_types=1);

namespace App\Service\Workshop;

use App\Entity\MaterialComboComponent;
use App\Entity\WorkshopTicket;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Kombo-Tickets, bei denen nur einzelne Unterartikel in die Reparatur gehen. Solange das Ticket offen ist, fehlt der
 * Kombo dieser Teil. Nach einer Abschreibung bleibt eine physische Kombo unvollständig, bis der Teil als ersetzt gilt.
 */
final class WorkshopComboPartsService
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    /**
     * @param mixed $raw Liste aus {component_id, qty}; leer = ganze Kombo
     *
     * @return array{old: ?string, new: ?string} Text für den Verlauf
     *
     * @throws \InvalidArgumentException
     */
    public function select(WorkshopTicket $ticket, mixed $raw): array
    {
        $sent = \in_array($ticket->getStrategy(), [WorkshopTicket::STRATEGY_EXTERNAL_REPAIR, WorkshopTicket::STRATEGY_EXTERNAL_CLEANING], true)
            && !\in_array($ticket->getPhase(), [null, WorkshopTicket::PHASE_PLANNING, WorkshopTicket::PHASE_READY], true);
        if ($sent || \in_array($ticket->getStatus(), [WorkshopTicket::STATUS_COMPLETED, WorkshopTicket::STATUS_CANCELLED], true)) {
            throw new \InvalidArgumentException('Die Teile können nach dem Senden oder Abschliessen nicht mehr geändert werden');
        }

        $parts = [];
        foreach (\is_array($raw) ? $raw : [] as $row) {
            $id = \is_array($row) ? (string) ($row['component_id'] ?? '') : '';
            $component = $id === '' ? null : $this->entityManager->find(MaterialComboComponent::class, $id);
            if (!$component instanceof MaterialComboComponent || $component->getParentMaterialId() !== $ticket->getMaterialItemId()) {
                throw new \InvalidArgumentException('Unterartikel gehört nicht zu dieser Kombo');
            }
            $qty = (int) ($row['qty'] ?? 1);
            $max = $component->getQty() * max(1, $ticket->getAffectedQuantity() ?? 1);
            if ($qty < 1 || $qty > $max) {
                throw new \InvalidArgumentException(sprintf('Menge für «%s» muss zwischen 1 und %d liegen', $component->getComponentMaterial()->getName(), $max));
            }
            $parts[$id] = [
                'component_id' => $id,
                'material_item_id' => $component->getComponentMaterialId(),
                'component_batch_id' => $component->getComponentBatch()?->getId(),
                'name' => $component->getComponentMaterial()->getName(),
                'serial_number' => $component->getComponentBatch()?->getSerialNumber(),
                'qty' => $qty,
            ];
        }

        $old = $this->label($ticket);
        $ticket->setComboParts($parts === [] ? null : array_values($parts));

        return ['old' => $old, 'new' => $this->label($ticket)];
    }

    /**
     * @return array{
     *   missing: array<string, list<array{ticket_id: string, component_id: string, name: string, serial_number: ?string, qty: int, written_off: bool}>>,
     *   pool: array<string, int>
     * } missing = fehlende Teile je Kombo; pool = Menge je Einzelartikel, die über virtuelle Kombos in der Werkstatt ist
     *   (Teile physischer Kombos sind schon fest in der Kombo gebunden und zählen dort nicht zum freien Bestand)
     */
    public function forDepartment(string $departmentId): array
    {
        /** @var list<WorkshopTicket> $tickets */
        $tickets = $this->entityManager->createQueryBuilder()
            ->select('t', 'm')
            ->from(WorkshopTicket::class, 't')
            ->innerJoin('t.materialItem', 'm')
            ->where('t.departmentId = :department')
            ->andWhere('t.comboParts IS NOT NULL')
            ->andWhere('t.status NOT IN (:closed) OR (t.status = :completed AND t.resolutionAction = :writeoff AND t.comboPartsReplacedAt IS NULL AND m.materialType = :physical)')
            ->setParameter('department', $departmentId)
            ->setParameter('closed', [WorkshopTicket::STATUS_COMPLETED, WorkshopTicket::STATUS_CANCELLED])
            ->setParameter('completed', WorkshopTicket::STATUS_COMPLETED)
            ->setParameter('writeoff', 'writeoff')
            ->setParameter('physical', 'physical_combo')
            ->getQuery()
            ->getResult();

        $missing = [];
        $pool = [];
        foreach ($tickets as $ticket) {
            foreach ($ticket->getComboParts() ?? [] as $part) {
                $missing[$ticket->getMaterialItemId()][] = [
                    'ticket_id' => (string) $ticket->getId(),
                    'component_id' => $part['component_id'],
                    'name' => $part['name'],
                    'serial_number' => $part['serial_number'],
                    'qty' => $part['qty'],
                    'written_off' => $ticket->isCompleted(),
                ];
                if ($ticket->getMaterialItem()->getMaterialType() === 'virtual_combo') {
                    $pool[$part['material_item_id']] = ($pool[$part['material_item_id']] ?? 0) + $part['qty'];
                }
            }
        }

        return ['missing' => $missing, 'pool' => $pool];
    }

    private function label(WorkshopTicket $ticket): ?string
    {
        $parts = array_map(
            static fn (array $p): string => $p['qty'] . '× ' . $p['name'] . ($p['serial_number'] ? ' (' . $p['serial_number'] . ')' : ''),
            $ticket->getComboPartsSummary(),
        );

        return $parts === [] ? null : implode(', ', $parts);
    }
}
