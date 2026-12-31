<?php

declare(strict_types=1);

namespace App\Service\Activity;

use App\Entity\Activity;
use App\Entity\ActivityIssueReport;
use App\Entity\MaterialMovement;
use App\Entity\User;
use App\Entity\WorkshopTicket;
use App\Service\Material\InsufficientStockException;
use App\Service\Material\MaterialStockService;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Verbrauch und Verlust einer Aktivität werden abgezogen, wenn der Materialwart die Rücknahme abschliesst
 * (Entscheid PO, 2026-12-26; knowledge/02_core/07_Material-Bestand-und-Chargen.md). Zu jedem Verlust gibt es auch ein
 * Werkstatt-Ticket: wer zuerst abschliesst, bucht; der andere bucht nicht nochmals.
 */
class ActivityReturnStockService
{
    public const REF_TYPE = 'activity';

    private const KINDS = [
        ActivityIssueReport::TYPE_CONSUMPTION => MaterialMovement::CONSUMED,
        ActivityIssueReport::TYPE_LOSS => MaterialMovement::LOST,
    ];

    public function __construct(
        private EntityManagerInterface $entityManager,
        private MaterialStockService $stock,
    ) {
    }

    /**
     * Fehlt Bestand, wird gebucht, was da ist: die Aktivität muss sich trotzdem abschliessen lassen.
     *
     * @return list<array{material_item_id: string, material_name: string, kind: string, reported: int, booked: int}>
     */
    public function bookCompletion(Activity $activity, ?User $actor): array
    {
        /** @var list<ActivityIssueReport> $reports */
        $reports = $this->entityManager->getRepository(ActivityIssueReport::class)
            ->findBy(['activityId' => $activity->getId(), 'type' => array_keys(self::KINDS)], ['reportedAt' => 'ASC']);
        $this->stock->lockItems(array_values(array_map(static fn (ActivityIssueReport $r): ?string => $r->getMaterialItem()?->getId(), $reports)));
        $result = [];
        foreach ($reports as $report) {
            $material = $report->getMaterialItem();
            if ($material === null || ($report->getType() === ActivityIssueReport::TYPE_LOSS && $this->settledByTicket($report))) {
                continue;
            }
            $kind = self::KINDS[$report->getType()];
            $booked = $report->getQuantity();
            $take = fn (int $qty): array => $this->stock->take($material, $qty, $kind, sprintf('Aktivität «%s»', $activity->getName()), self::REF_TYPE, $activity->getId(), $actor);
            try {
                $take($booked);
            } catch (InsufficientStockException $e) {
                $booked = $e->available;
                if ($booked > 0) {
                    $take($booked);
                }
            }
            $result[] = [
                'material_item_id' => (string) $material->getId(),
                'material_name' => $material->getName(),
                'kind' => $kind,
                'reported' => $report->getQuantity(),
                'booked' => $booked,
            ];
        }

        return $result;
    }

    /** Hat der Abschluss der Aktivität den Verlust dieses Tickets schon abgezogen? */
    public function lossIsBooked(WorkshopTicket $ticket): bool
    {
        return $this->bookedLosses($ticket) !== [];
    }

    /** Verlorenes ist wieder da: die abgezogene Menge zurück auf dieselben Chargen buchen. */
    public function bookFound(WorkshopTicket $ticket, ?User $actor): int
    {
        $open = $ticket->getIssueReport()?->getQuantity() ?? 0;
        $found = 0;
        foreach ($this->bookedLosses($ticket) as $movement) {
            $qty = min($open - $found, -$movement->getQty());
            if ($qty > 0) {
                $this->stock->book($movement->getBatch(), $qty, MaterialMovement::FOUND, 'Wieder da, Workshop-Ticket #' . $ticket->getId(), 'workshop_ticket', $ticket->getId(), $actor);
                $found += $qty;
            }
        }

        return $found;
    }

    /** @return list<MaterialMovement> */
    private function bookedLosses(WorkshopTicket $ticket): array
    {
        $report = $ticket->getIssueReport();
        if ($report === null || $report->getType() !== ActivityIssueReport::TYPE_LOSS) {
            return [];
        }

        return $this->entityManager->createQuery(
            'SELECT m FROM ' . MaterialMovement::class . ' m WHERE m.refType = :type AND m.refId = :activity AND m.kind = :kind AND m.materialItem = :item'
            . ' AND NOT EXISTS (SELECT r.id FROM ' . MaterialMovement::class . ' r WHERE r.reverses = m) ORDER BY m.createdAt, m.id',
        )->setParameters([
            'type' => self::REF_TYPE,
            'activity' => $report->getActivityId(),
            'kind' => MaterialMovement::LOST,
            'item' => $report->getMaterialItem(),
        ])->getResult();
    }

    /** Ticket erledigt (abgeschrieben oder gefunden), oder es schreibt einzelne Unterartikel ab. */
    private function settledByTicket(ActivityIssueReport $report): bool
    {
        $ticket = $this->entityManager->getRepository(WorkshopTicket::class)->findOneBy(['issueReportId' => $report->getId()]);

        return $ticket instanceof WorkshopTicket
            && ($ticket->isCompleted() || (!$ticket->isCancelled() && $ticket->getComboParts() !== null));
    }
}
