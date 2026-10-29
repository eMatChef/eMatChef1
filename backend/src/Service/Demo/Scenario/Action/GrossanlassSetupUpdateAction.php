<?php

declare(strict_types=1);

namespace App\Service\Demo\Scenario\Action;

use App\Entity\Department;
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

    public function apply(Department $department, array $params, \DateTimeImmutable $at): void
    {
        $this->planung->update($department, $this->actors->user((string) $params['account']), (array) $params['data']);
    }
}
