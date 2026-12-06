<?php

declare(strict_types=1);

namespace App\Service\Demo\Scenario\Action;

use App\Service\Demo\Organisation\SyncReport;
use App\Entity\Group;
use App\Service\Demo\Scenario\DemoScenarioException;
use App\Service\Demo\Scenario\SeedContext;
use App\Service\Demo\Scenario\DemoTimelineAction;
use App\Service\Grossanlass\GrossanlassGroupService;
use Doctrine\ORM\EntityManagerInterface;

/**
 * `ga.group.create`: Ressort oder Gruppe anlegen und die Leitung eintragen.
 * Params: `account` (handelt), `name`, optional `parent` (Name einer bestehenden Gruppe), `kind`, `leader` (Konto).
 */
final class GrossanlassGroupCreateAction implements DemoTimelineAction
{
    public function __construct(private GrossanlassGroupService $groups, private DemoActors $actors, private EntityManagerInterface $entityManager)
    {
    }

    public function key(): string
    {
        return 'ga.group.create';
    }

    public function isIdempotent(): bool
    {
        return false;
    }

    public function apply(SeedContext $context, SyncReport $report, array $params, \DateTimeImmutable $at): void
    {
        $department = $context->requireDepartment();
        $actor = $this->actors->user((string) $params['account']);
        $data = ['name' => (string) $params['name']];
        if (isset($params['kind'])) {
            $data['kind'] = (string) $params['kind'];
        }
        if (isset($params['parent'])) {
            $parent = $this->entityManager->getRepository(Group::class)->findOneBy(['departmentId' => $department->getId(), 'name' => (string) $params['parent']]);
            if (!$parent instanceof Group) {
                throw new DemoScenarioException(sprintf('Zeitleiste: Elterngruppe «%s» fehlt.', $params['parent']));
            }
            $data['parent_id'] = $parent->getId();
        }
        $created = $this->groups->createGroup($department, $actor, $data);
        if (isset($params['leader'])) {
            $group = $this->entityManager->find(Group::class, $created['id']);
            if (!$group instanceof Group) {
                throw new DemoScenarioException('Zeitleiste: angelegte Gruppe nicht gefunden.');
            }
            $this->groups->addMember($department, $actor, $group, ['user_id' => $this->actors->user((string) $params['leader'])->getId(), 'role' => 'leader']);
        }
    }
}
