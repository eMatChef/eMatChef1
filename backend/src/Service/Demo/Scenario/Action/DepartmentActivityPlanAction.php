<?php

declare(strict_types=1);

namespace App\Service\Demo\Scenario\Action;

use App\Entity\Activity;
use App\Entity\LogDepActivity;
use App\Entity\LogDepWorkshop;
use App\Entity\User;
use App\Service\Bootstrap\DemoDepartmentInventorySeedService;
use App\Service\Demo\DemoEnvironmentGuard;
use App\Service\Demo\Organisation\DemoOrganisationCatalog;
use App\Service\Demo\Organisation\SyncReport;
use App\Service\Demo\Scenario\DemoScenarioException;
use App\Service\Demo\Scenario\DemoTimelineAction;
use App\Service\Demo\Scenario\SeedContext;
use App\Service\Log\LogService;
use Doctrine\ORM\EntityManagerInterface;

/**
 * `dep.activity.plan`: Planung einer Seed-Aktivität des Demo-Departments. Params: `activity` (Schlüssel aus `jointActivities`),
 * `account` und `step` (`create` legt sie samt Material als Entwurf an, `submit` reicht sie ein, `approve` genehmigt sie).
 * Danach übernimmt {@see DepartmentActivityMaterialAction}.
 */
final class DepartmentActivityPlanAction implements DemoTimelineAction
{
    public const KEY = 'dep.activity.plan';

    public function __construct(
        private EntityManagerInterface $entityManager,
        private DemoDepartmentInventorySeedService $inventory,
        private DemoOrganisationCatalog $catalog,
        private DemoEnvironmentGuard $guard,
        private DemoActors $actors,
        private LogService $logService,
    ) {
    }

    public function key(): string
    {
        return self::KEY;
    }

    public function isIdempotent(): bool
    {
        return false;
    }

    public function apply(SeedContext $context, SyncReport $report, array $params, \DateTimeImmutable $at): void
    {
        $key = (string) ($params['activity'] ?? '');
        $user = $this->actors->user((string) ($params['account'] ?? 'matwart'));
        if (($params['step'] ?? null) === 'create') {
            // Auf Staging bleibt die Aktivität beim Zurückspulen stehen; dort nicht neu beginnen.
            if ($this->find($context, $key) !== null) {
                return;
            }
            $activity = $this->inventory->createJointActivity($context, $report, $key, $this->catalog->version());
            $activity->setStatus(Activity::STATUS_DRAFT)->setCreatedAt(\DateTime::createFromImmutable($at))->setUpdatedAt(\DateTime::createFromImmutable($at));
            $this->log($activity, 'created', [], $user, $at);
            $this->entityManager->flush();

            return;
        }
        [$expected, $next] = match ($params['step'] ?? null) {
            'submit' => [Activity::STATUS_DRAFT, Activity::STATUS_SUBMITTED],
            'approve' => [Activity::STATUS_SUBMITTED, Activity::STATUS_APPROVED],
            default => throw new DemoScenarioException('dep.activity.plan: step muss «create», «submit» oder «approve» sein.'),
        };
        $activity = $this->activityIn($context, $report, $key, [$expected]);
        if ($activity === null) {
            return;
        }
        if ($next === Activity::STATUS_SUBMITTED) {
            $activity->setSubmittedByUser($user);
        }
        $this->changeStatus($activity, $next, $user, $at);
        $this->entityManager->flush();
        ++$report->updated;
    }

    /**
     * Seed-Aktivität, wenn sie in einem der erwarteten Status steht; sonst null mit Hinweis (von Hand weitergeführt oder gelöscht).
     *
     * @param list<string> $statuses
     */
    public function activityIn(SeedContext $context, SyncReport $report, string $key, array $statuses): ?Activity
    {
        $activity = $this->find($context, $key);
        if ($activity === null) {
            $report->warnings[] = sprintf('Aktivität «%s» fehlt; Schritt übersprungen.', $key);

            return null;
        }
        if (!\in_array($activity->getStatus(), $statuses, true)) {
            $report->warnings[] = sprintf('«%s» steht auf «%s» statt «%s»; Schritt übersprungen.', $activity->getName(), $activity->getStatus(), implode('/', $statuses));

            return null;
        }

        return $activity;
    }

    /** Statuswechsel mit Zeitstempel und Verlaufseintrag zur Zeit des Schritts. */
    public function changeStatus(Activity $activity, string $status, User $user, \DateTimeImmutable $at): void
    {
        $this->log($activity, 'status_changed', ['status' => ['old' => $activity->getStatus(), 'new' => $status]], $user, $at);
        $time = \DateTime::createFromImmutable($at);
        match ($status) {
            Activity::STATUS_SUBMITTED => $activity->setSubmittedAt($time),
            Activity::STATUS_APPROVED => $activity->setApprovedAt($time),
            Activity::STATUS_AT_EVENT => $activity->setIssuedAt($time),
            Activity::STATUS_RETURNED => $activity->setReturnedAt($time),
            Activity::STATUS_COMPLETED => $activity->setCompletedAt($time),
            default => null,
        };
        $activity->setStatus($status)->setUpdatedAt($time);
    }

    /** @param array<string, mixed> $changes */
    public function log(Activity $activity, string $action, array $changes, User $user, \DateTimeImmutable $at): void
    {
        $this->logService->activity($activity, 'activity.' . $action, $changes, null, $user);
        $this->stampLog($at);
    }

    /** Noch nicht gespeicherte Protokolleinträge (Aktivität, Werkstatt) auf die Zeit des Schritts setzen. */
    public function stampLog(\DateTimeImmutable $at): void
    {
        foreach ($this->entityManager->getUnitOfWork()->getScheduledEntityInsertions() as $entity) {
            if ($entity instanceof LogDepActivity || $entity instanceof LogDepWorkshop) {
                $entity->setOccurredAt($at);
            }
        }
    }

    /**
     * Zurückspulen: die Aktivität samt Material, Packliste, Meldungen und Verlauf entfernen (abhängige Zeilen löscht die Datenbank),
     * dazu ihre Werkstatt-Tickets, Nachrichten und Ledger-Einträge. Die Zeitleiste legt sie beim Neuabspielen wieder an.
     */
    public function undo(SeedContext $context, string $key): void
    {
        if ($this->guard->timeTravelDenial() !== null) {
            return;
        }
        $seedKey = $this->seedKey($context, $key);
        $activity = $this->find($context, $key);
        foreach ($context->records() as $record) {
            if ($record->getSeedKey() === $seedKey || str_starts_with($record->getSeedKey(), $seedKey . ':')) {
                $this->entityManager->remove($record);
            }
        }
        $this->entityManager->flush();
        if ($activity === null) {
            return;
        }
        $id = (string) $activity->getId();
        $connection = $this->entityManager->getConnection();
        // Das Protokoll hat keine Fremdschlüssel: Einträge der Aktivität und ihrer Tickets vor den Tickets löschen.
        $connection->executeStatement("DELETE FROM log_dep_workshop WHERE subject_type = 'workshop_ticket' AND subject_id IN (SELECT id FROM workshop_ticket WHERE activity_id = ?)", [$id]);
        $connection->executeStatement("DELETE FROM log_dep_activity WHERE subject_type = 'activity' AND subject_id = ?", [$id]);
        foreach (['workshop_ticket', 'inbox_message'] as $table) {
            $connection->executeStatement(sprintf('DELETE FROM %s WHERE activity_id = ?', $table), [$id]);
        }
        $connection->executeStatement("DELETE FROM public_code WHERE entity_type = 'activity' AND entity_id = ?", [$id]);
        $this->entityManager->remove($activity);
        $this->entityManager->flush();
    }

    private function find(SeedContext $context, string $key): ?Activity
    {
        $record = $context->findRecord($this->seedKey($context, $key));

        return $record !== null ? $this->entityManager->find(Activity::class, $record->getEntityId()) : null;
    }

    private function seedKey(SeedContext $context, string $key): string
    {
        return $context->scenarioKey() . ':inventar:' . DemoDepartmentInventorySeedService::jointActivityKey($key);
    }
}
