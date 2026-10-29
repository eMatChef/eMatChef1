<?php

declare(strict_types=1);

namespace App\Service\Demo\Scenario\Action;

use App\Service\Demo\Organisation\SyncReport;
use App\Service\Demo\Scenario\SeedContext;
use App\Service\Demo\Scenario\DemoTimelineAction;
use App\Service\Grossanlass\GrossanlassSetupService;

/** `ga.setup.release`: Einrichtung freigeben. Params: `account`. */
final class GrossanlassSetupReleaseAction implements DemoTimelineAction
{
    public function __construct(private GrossanlassSetupService $setup, private DemoActors $actors)
    {
    }

    public function key(): string
    {
        return 'ga.setup.release';
    }

    public function isIdempotent(): bool
    {
        return false;
    }

    public function apply(SeedContext $context, SyncReport $report, array $params, \DateTimeImmutable $at): void
    {
        $department = $context->requireDepartment();
        $this->setup->release($department, $this->actors->user((string) $params['account']));
    }
}
