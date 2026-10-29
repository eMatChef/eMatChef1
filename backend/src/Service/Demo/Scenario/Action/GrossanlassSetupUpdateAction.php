<?php

declare(strict_types=1);

namespace App\Service\Demo\Scenario\Action;

use App\Service\Demo\Organisation\SyncReport;
use App\Service\Demo\Scenario\SeedContext;
use App\Service\Demo\Scenario\DemoTimelineAction;
use App\Service\Grossanlass\GrossanlassPlanungService;

/** `ga.update`: Stammdaten des Grossanlasses ändern (zum Beispiel Ort). Params: `account`, `data` (wie PUT der Planung). */
final class GrossanlassSetupUpdateAction implements DemoTimelineAction
{
    public function __construct(private GrossanlassPlanungService $planung, private DemoActors $actors)
    {
    }

    public function key(): string
    {
        return 'ga.update';
    }

    public function isIdempotent(): bool
    {
        return false;
    }

    public function apply(SeedContext $context, SyncReport $report, array $params, \DateTimeImmutable $at): void
    {
        $department = $context->requireDepartment();
        $this->planung->update($department, $this->actors->user((string) $params['account']), (array) $params['data']);
    }
}
