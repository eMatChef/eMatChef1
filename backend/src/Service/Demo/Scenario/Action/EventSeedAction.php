<?php

declare(strict_types=1);

namespace App\Service\Demo\Scenario\Action;

use App\Service\Bootstrap\DemoGrossanlassEventJobsSeedService;
use App\Service\Demo\Organisation\DemoOrganisationCatalog;
use App\Service\Demo\Organisation\SyncReport;
use App\Service\Demo\Scenario\DemoTimelineAction;
use App\Service\Demo\Scenario\SeedContext;

/**
 * `event.seed`: ein Teil des Event-Inhalts aus dem Seed (ledger-geführt, idempotent). Params: `part` = `jobs.<teil>` mit den
 * Teilen von {@see DemoGrossanlassEventJobsSeedService::PARTS}. Die Zeitpunkte stehen in der Zeitleiste des Katalogs.
 */
final class EventSeedAction implements DemoTimelineAction
{
    public function __construct(
        private DemoGrossanlassEventJobsSeedService $jobs,
        private DemoOrganisationCatalog $catalog,
    ) {
    }

    public function key(): string
    {
        return 'event.seed';
    }

    public function isIdempotent(): bool
    {
        return true;
    }

    public function apply(SeedContext $context, SyncReport $report, array $params, \DateTimeImmutable $at): void
    {
        $part = (string) ($params['part'] ?? '');
        if (!str_starts_with($part, 'jobs.')) {
            throw new \InvalidArgumentException(sprintf('Unbekannter Event-Teil «%s».', $part));
        }
        $this->jobs->syncPart(substr($part, 5), $context, $report, $this->catalog->version());
    }
}
