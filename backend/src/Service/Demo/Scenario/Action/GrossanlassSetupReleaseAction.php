<?php

declare(strict_types=1);

namespace App\Service\Demo\Scenario\Action;

use App\Entity\Department;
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

    public function apply(Department $department, array $params, \DateTimeImmutable $at): void
    {
        $this->setup->release($department, $this->actors->user((string) $params['account']));
    }
}
