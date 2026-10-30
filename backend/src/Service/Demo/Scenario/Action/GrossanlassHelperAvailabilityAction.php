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

/** `ga.helper.availability`: Verfügbarkeit eintragen. Params: `account`, `email`, `from`, `to`. */
final class GrossanlassHelperAvailabilityAction extends AbstractHelperPoolAction
{
    public function key(): string
    {
        return 'ga.helper.availability';
    }

    public function apply(SeedContext $context, SyncReport $report, array $params, \DateTimeImmutable $at): void
    {
        $helper = $this->helperByEmail($context, (string) $params['email']);
        $key = $context->scenarioKey() . ':verfuegbarkeit:' . self::slug((string) $params['email']) . ':' . self::slug((string) $params['from']);
        if ($context->findRecord($key) !== null) {
            return;
        }
        $row = $this->helpers->addAvailability($context->requireDepartment(), $this->actors->user((string) $params['account']), (string) $helper->getId(), $params['from'], $params['to']);
        $entity = $this->entityManager->find(\App\Entity\DepartmentGrossanlassHelperAvailability::class, $row['id']) ?? throw new DemoScenarioException('Zeitleiste: Verfügbarkeit nicht gefunden.');
        $context->record($key, $entity, (string) $row['id']);
    }
}
