<?php

declare(strict_types=1);

namespace App\Service\Demo\Scenario\Action;

use App\Entity\Activity;
use App\Entity\ActivityHistory;
use App\Entity\ActivityItem;
use App\Entity\ActivityPackItem;
use App\Entity\User;
use App\Service\ActivityItemPipelineStatusService;
use App\Service\ActivityPackEventHistoryService;
use App\Service\Bootstrap\DemoDepartmentInventorySeedService;
use App\Service\Demo\DemoEnvironmentGuard;
use App\Service\Demo\Organisation\SyncReport;
use App\Service\Demo\Scenario\DemoScenarioException;
use App\Service\Demo\Scenario\DemoTimelineAction;
use App\Service\Demo\Scenario\SeedContext;
use App\Service\PackPipelineService;
use Doctrine\ORM\EntityManagerInterface;

/**
 * `dep.activity.material`: Material einer Seed-Aktivität des Demo-Departments ausgeben (`step: issue`, bis «am Anlass») oder
 * zurücknehmen (`step: return`, bis «zurückgegeben»). Params: `activity` (Schlüssel aus `jointActivities`), `step`, `account`.
 * Bewegt die Packliste wie «Alle verschieben» über die Pack-Pipeline und schreibt die Pack-Historie; der Status folgt dem
 * Ablauf des Typs (Transportstufen nur bei Lager und Anlass).
 *
 * Nur lokal und auf Develop ({@see DemoEnvironmentGuard::timeTravelDenial()}); sonst bleibt der Schritt ohne Wirkung.
 */
final class DepartmentActivityMaterialAction implements DemoTimelineAction
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private PackPipelineService $pipeline,
        private ActivityPackEventHistoryService $packHistory,
        private ActivityItemPipelineStatusService $itemStatus,
        private DemoEnvironmentGuard $guard,
        private DemoActors $actors,
    ) {
    }

    public function key(): string
    {
        return 'dep.activity.material';
    }

    public function isIdempotent(): bool
    {
        return false;
    }

    public function apply(SeedContext $context, SyncReport $report, array $params, \DateTimeImmutable $at): void
    {
        $denial = $this->guard->timeTravelDenial();
        if ($denial !== null) {
            $report->warnings[] = $denial;

            return;
        }
        $activity = $this->activity($context, (string) ($params['activity'] ?? ''));
        $user = $this->actors->user((string) ($params['account'] ?? 'matwart'));
        $logistics = Activity::usesLogisticsWorkflow($activity->getType());
        [$statuses, $stages] = match ($params['step'] ?? null) {
            'issue' => [
                $logistics ? [Activity::STATUS_PACKING, Activity::STATUS_PACKED, Activity::STATUS_TRANSPORT_OUT, Activity::STATUS_AT_EVENT] : [Activity::STATUS_PACKING, Activity::STATUS_PACKED, Activity::STATUS_AT_EVENT],
                $logistics ? [PackPipelineService::STAGE_PACKED, PackPipelineService::STAGE_TRANSPORT_TO, PackPipelineService::STAGE_AT_EVENT] : [PackPipelineService::STAGE_PACKED, PackPipelineService::STAGE_AT_EVENT],
            ],
            'return' => [
                $logistics ? [Activity::STATUS_TRANSPORT_BACK, Activity::STATUS_RETURNED] : [Activity::STATUS_RETURNED],
                $logistics ? [PackPipelineService::STAGE_TRANSPORT_BACK, PackPipelineService::STAGE_RETURNED] : [PackPipelineService::STAGE_RETURNED],
            ],
            default => throw new DemoScenarioException('dep.activity.material: step muss «issue» oder «return» sein.'),
        };
        $expected = $params['step'] === 'issue' ? Activity::STATUS_APPROVED : Activity::STATUS_AT_EVENT;
        if ($activity->getStatus() !== $expected) {
            $report->warnings[] = sprintf('«%s» steht auf «%s» statt «%s»; Schritt übersprungen.', $activity->getName(), $activity->getStatus(), $expected);

            return;
        }

        $packItems = $params['step'] === 'issue' ? $this->createPackList($activity, $user) : $this->entityManager->getRepository(ActivityPackItem::class)->findBy(['activityId' => $activity->getId()]);
        $profile = $this->pipeline->profileForActivityType($activity->getType());
        foreach ($stages as $stage) {
            foreach ($packItems as $item) {
                $qty = $this->pipeline->maxForwardQty($item, $stage, $profile);
                $this->pipeline->applyForward($item, $stage, $qty, $profile);
                $this->packHistory->logPackMove($activity, $item, $stage, $qty, $user, 'bulk');
                if ($stage === PackPipelineService::STAGE_PACKED) {
                    $item->setPackedAt(\DateTime::createFromImmutable($at))->setPackedByUser($user);
                }
            }
        }
        foreach ($statuses as $status) {
            $history = (new ActivityHistory())->setActivity($activity)->setAction('status_changed')->setSnapshot([])
                ->setChanges(['status' => ['old' => $activity->getStatus(), 'new' => $status]])->setUser($user)->setCreatedAt(\DateTime::createFromImmutable($at));
            $this->entityManager->persist($history);
            $activity->setStatus($status);
        }
        $params['step'] === 'issue' ? $activity->setIssuedAt(\DateTime::createFromImmutable($at)) : $activity->setReturnedAt(\DateTime::createFromImmutable($at));
        $activity->setUpdatedAt(\DateTime::createFromImmutable($at));
        $this->entityManager->flush();
        $this->itemStatus->syncForActivity($activity);
        $this->entityManager->flush();
        ++$report->updated;
    }

    /** Zurückspulen: Packliste und Pack-Historie der Aktivität entfernen, Status und Zeilen auf «genehmigt». */
    public function undo(SeedContext $context, string $activityKey): void
    {
        if ($this->guard->timeTravelDenial() !== null) {
            return;
        }
        $activity = $this->activity($context, $activityKey);
        $id = $activity->getId();
        $this->entityManager->createQuery('DELETE FROM ' . ActivityPackItem::class . ' p WHERE p.activityId = :id')->setParameter('id', $id)->execute();
        $this->entityManager->createQuery('DELETE FROM ' . ActivityHistory::class . " h WHERE h.activityId = :id AND (h.action = 'status_changed' OR h.action LIKE 'pack_%')")->setParameter('id', $id)->execute();
        $activity->setStatus(Activity::STATUS_APPROVED)->setIssuedAt(null)->setReturnedAt(null);
        foreach ($this->entityManager->getRepository(ActivityItem::class)->findBy(['activityId' => $id]) as $item) {
            $item->setStatus('confirmed');
        }
        $this->entityManager->flush();
    }

    private function activity(SeedContext $context, string $key): Activity
    {
        $record = $context->findRecord($context->scenarioKey() . ':inventar:' . DemoDepartmentInventorySeedService::jointActivityKey($key));
        $activity = $record !== null ? $this->entityManager->find(Activity::class, $record->getEntityId()) : null;

        return $activity instanceof Activity ? $activity : throw new DemoScenarioException(sprintf('Zeitleiste: Aktivität «%s» fehlt (Szenario zuerst synchronisieren).', $key));
    }

    /** @return list<ActivityPackItem> eine Pack-Position je Material (Menge = Summe der Zeilen), wie beim Start des Packens */
    private function createPackList(Activity $activity, User $user): array
    {
        $qty = [];
        $materials = [];
        foreach ($this->entityManager->getRepository(ActivityItem::class)->findBy(['activityId' => $activity->getId()]) as $line) {
            $material = $line->getMaterialItem();
            if ($material->isVirtualCombo()) {
                continue;
            }
            $qty[$material->getId()] = ($qty[$material->getId()] ?? 0) + $line->getQuantity();
            $materials[$material->getId()] = $material;
        }
        $items = [];
        foreach ($qty as $mid => $q) {
            $item = (new ActivityPackItem())->setActivity($activity)->setMaterialItem($materials[$mid])->setQuantityOrdered($q)->setQuantityPacked(0)->setConditionOut('ok')->setPackedByUser($user);
            $this->entityManager->persist($item);
            $items[] = $item;
        }
        $this->entityManager->flush();

        return $items;
    }
}
