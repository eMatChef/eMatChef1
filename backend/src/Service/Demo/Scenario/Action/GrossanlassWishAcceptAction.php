<?php

declare(strict_types=1);

namespace App\Service\Demo\Scenario\Action;

use App\Entity\ActivityGrossanlassWishLine;
use App\Service\Demo\Organisation\SyncReport;
use App\Service\Demo\Scenario\DemoTimelineAction;
use App\Service\Demo\Scenario\SeedContext;
use App\Service\Grossanlass\GrossanlassWishService;
use Doctrine\ORM\EntityManagerInterface;

/**
 * `ga.wish.accept`: der Materialwart nimmt die noch offenen Wünsche der genannten Bauaufträge an ({@see GrossanlassWishService::acceptWish},
 * Rechteprüfung greift). Legt keine Zeilen an, ändert nur den Status; bereits bearbeitete Wünsche werden übersprungen.
 * Params: `account` (Materialwart), `groups` (Namen der Bauaufträge).
 */
final class GrossanlassWishAcceptAction implements DemoTimelineAction
{
    public function __construct(
        private GrossanlassWishService $wishes,
        private DemoActors $actors,
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function key(): string
    {
        return 'ga.wish.accept';
    }

    public function isIdempotent(): bool
    {
        return true;
    }

    public function apply(SeedContext $context, SyncReport $report, array $params, \DateTimeImmutable $at): void
    {
        $department = $context->requireDepartment();
        $user = $this->actors->user((string) $params['account']);
        $lines = $this->entityManager->createQuery(
            'SELECT w FROM ' . ActivityGrossanlassWishLine::class . ' w JOIN w.group g WHERE g.departmentId = :d AND g.name IN (:names) AND w.status = :s ORDER BY w.createdAt, w.id',
        )->setParameters(['d' => $department->getId(), 'names' => array_map('strval', (array) $params['groups']), 's' => ActivityGrossanlassWishLine::STATUS_REQUESTED])->getResult();
        foreach ($lines as $line) {
            $this->wishes->acceptWish($department, $user, $line->getRoundId(), $line->getId());
        }
    }
}
