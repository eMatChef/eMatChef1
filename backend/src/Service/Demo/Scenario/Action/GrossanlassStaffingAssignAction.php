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

/** `ga.staffing.assign`: Helfer einem Bedarf zuteilen. Params: `account`, `need` (Label), `email`. */
final class GrossanlassStaffingAssignAction extends AbstractHelperPoolAction
{
    public function key(): string
    {
        return 'ga.staffing.assign';
    }

    public function apply(SeedContext $context, SyncReport $report, array $params, \DateTimeImmutable $at): void
    {
        $seedKey = $context->scenarioKey() . ':zuteilung:' . self::slug((string) $params['need']) . ':' . self::slug((string) $params['email']);
        if ($context->findRecord($seedKey) !== null) {
            return;
        }
        $need = $this->needByLabel($context, (string) $params['need']);
        $helper = $this->helperByEmail($context, (string) $params['email']);
        $result = $this->assignments->assign($context->requireDepartment(), $this->actors->user((string) $params['account']), ['need_id' => $need->getId(), 'helper_id' => $helper->getId()]);
        $entity = $this->entityManager->find(DepartmentGrossanlassStaffingAssignment::class, $result['assignment']['id']) ?? throw new DemoScenarioException('Zeitleiste: Zuteilung nicht gefunden.');
        $context->record($seedKey, $entity, (string) $result['assignment']['id']);
    }
}
