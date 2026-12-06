<?php

declare(strict_types=1);

namespace App\Service\Demo\Scenario\Action;

use App\Service\Bootstrap\DemoGrossanlassEventJobsSeedService;
use App\Service\Bootstrap\DemoGrossanlassEventLogisticsSeedService;
use App\Service\Bootstrap\DemoGrossanlassEventProcessSeedService;
use App\Service\Demo\Organisation\DemoOrganisationCatalog;
use App\Service\Demo\Organisation\SyncReport;
use App\Service\Demo\Scenario\DemoTimelineAction;
use App\Service\Demo\Scenario\SeedContext;

/**
 * `event.seed`: ein Teil des Event-Inhalts aus dem Seed (ledger-geführt, idempotent). Params: `part` = `jobs.<teil>` (Teile von
 * {@see DemoGrossanlassEventJobsSeedService::PARTS}), `logistics` oder `process.<teil>` ({@see DemoGrossanlassEventProcessSeedService::syncPart}). Die Zeitpunkte stehen in der Zeitleiste des Katalogs.
 */
final class EventSeedAction implements DemoTimelineAction
{
    public function __construct(
        private DemoGrossanlassEventJobsSeedService $jobs,
        private DemoGrossanlassEventLogisticsSeedService $logistics,
        private DemoGrossanlassEventProcessSeedService $process,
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
        $ga = $this->catalog->scenario($context->scenarioKey())['grossanlass'] ?? [];
        $version = $this->catalog->version();
        if (str_starts_with($part, 'jobs.')) {
            $this->jobs->syncPart(substr($part, 5), $context, $report, $version);
        } elseif ($part === 'logistics') {
            $this->logistics->syncScenario($context, $report, \is_array($ga['logistics'] ?? null) ? $ga['logistics'] : [], $version);
        } elseif (str_starts_with($part, 'process.')) {
            $this->process->syncPart(substr($part, 8), $context, $report, \is_array($ga['map'] ?? null) ? $ga['map'] : [], $version);
        } else {
            throw new \InvalidArgumentException(sprintf('Unbekannter Event-Teil «%s».', $part));
        }
    }
}
