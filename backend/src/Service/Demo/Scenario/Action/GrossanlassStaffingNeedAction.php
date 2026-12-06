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

/** `ga.staffing.need`: Personalbedarf an einer Aufgabe. Params: `task` (Titel), `label`, `required_count`, `starts_at`, `ends_at`. */
final class GrossanlassStaffingNeedAction extends AbstractHelperPoolAction
{
    public function key(): string
    {
        return 'ga.staffing.need';
    }

    public function apply(SeedContext $context, SyncReport $report, array $params, \DateTimeImmutable $at): void
    {
        $department = $context->requireDepartment();
        $seedKey = $context->scenarioKey() . ':bedarf:' . self::slug((string) $params['label']);
        if ($context->findRecord($seedKey) !== null) {
            return;
        }
        $task = $this->entityManager->getRepository(DepartmentGrossanlassTask::class)->findOneBy(['departmentId' => $department->getId(), 'title' => (string) $params['task']]);
        $group = $task instanceof DepartmentGrossanlassTask ? $this->entityManager->find(Group::class, $task->getGroupId()) : null;
        if (!$task instanceof DepartmentGrossanlassTask || !$group instanceof Group) {
            throw new DemoScenarioException(sprintf('Zeitleiste: Aufgabe «%s» fehlt.', $params['task']));
        }
        $need = $this->needs->create($department, $task, $group, array_intersect_key($params, array_flip(['label', 'required_count', 'starts_at', 'ends_at'])));
        $context->record($seedKey, $need, (string) $need->getId());
    }
}
