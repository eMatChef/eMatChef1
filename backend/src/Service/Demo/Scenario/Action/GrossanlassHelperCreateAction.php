<?php

declare(strict_types=1);

namespace App\Service\Demo\Scenario\Action;

use App\Entity\DepartmentGrossanlassHelper;
use App\Entity\DepartmentGrossanlassStaffingAssignment;
use App\Entity\DepartmentGrossanlassStaffingNeed;
use App\Entity\DepartmentGrossanlassTask;
use App\Entity\Group;
use App\Service\Demo\Organisation\SyncReport;
use App\Service\Demo\Scenario\DemoScenarioException;
use App\Service\Demo\Scenario\DemoTimelineAction;
use App\Service\Demo\Scenario\SeedContext;
use App\Service\Grossanlass\GrossanlassHelperPoolService;
use App\Service\Grossanlass\GrossanlassStaffingAssignmentService;
use App\Service\Grossanlass\GrossanlassStaffingNeedService;
use Doctrine\ORM\EntityManagerInterface;

/** `ga.helper.create`: Helfer in den Pool aufnehmen. Params: `account`, `first_name`, `last_name`, `email` (+ `phone`, `note`). */
final class GrossanlassHelperCreateAction extends AbstractHelperPoolAction
{
    public function key(): string
    {
        return 'ga.helper.create';
    }

    public function apply(SeedContext $context, SyncReport $report, array $params, \DateTimeImmutable $at): void
    {
        $seedKey = $context->scenarioKey() . ':helfer:' . self::slug((string) $params['email']);
        if ($context->findRecord($seedKey) !== null) {
            return;
        }
        $data = array_intersect_key($params, array_flip(['first_name', 'last_name', 'email', 'phone', 'note']));
        $created = $this->helpers->create($context->requireDepartment(), $this->actors->user((string) $params['account']), $data);
        $context->record($seedKey, $this->entityManager->find(DepartmentGrossanlassHelper::class, $created['id']) ?? throw new DemoScenarioException('Zeitleiste: Helfer nicht gefunden.'), (string) $created['id']);
    }
}
