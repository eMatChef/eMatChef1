<?php

declare(strict_types=1);

namespace App\Service\Demo\Scenario\Action;

use App\Controller\WorkshopController;
use App\Entity\Activity;
use App\Entity\ActivityHistory;
use App\Entity\ActivityIssueReport;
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
 * `dep.activity.material`: Material einer Seed-Aktivität des Demo-Departments bewegen. Params: `activity` (Schlüssel aus
 * `jointActivities`), `account` und `step`:
 *  - `pack`: Packliste anlegen, die erste Hälfte der Positionen ist gepackt («Packen»),
 *  - `issue`: alles gepackt und ausgegeben («am Anlass»),
 *  - `report`: Meldungen vom Lagerplatz (`reports`: Liste aus Material, Typ, Menge, Text); Schäden eröffnen ein Werkstatt-Ticket,
 *  - `return`: zurückgenommen («zurückgegeben»),
 *  - `store`: eingelagert und abgeschlossen; der Lagerbestand bleibt unverändert (der Seed bucht keine Bewegungen).
 *
 * Bewegt die Packliste wie «Alle verschieben» über die Pack-Pipeline und schreibt die Pack-Historie; der Status folgt dem Ablauf des
 * Typs (Transportstufen nur bei Lager und Anlass). Passt der Status nicht (von Hand weitergeführt), bleibt der Schritt ohne Wirkung.
 *
 * Nur lokal und auf Develop ({@see DemoEnvironmentGuard::timeTravelDenial()}); sonst bleibt der Schritt ohne Wirkung.
 */
final class DepartmentActivityMaterialAction implements DemoTimelineAction
{
    /** Status, in denen ein Schritt greift. */
    private const EXPECTED = [
        'pack' => [Activity::STATUS_APPROVED],
        'issue' => [Activity::STATUS_APPROVED, Activity::STATUS_PACKING],
        'report' => [Activity::STATUS_AT_EVENT],
        'return' => [Activity::STATUS_AT_EVENT],
        'store' => [Activity::STATUS_RETURNED],
    ];

    /** Durchlaufene Status und Pack-Stufen je Schritt (Transportstufen fallen ohne Logistik-Ablauf weg). */
    private const FLOW = [
        'pack' => [[Activity::STATUS_PACKING], []],
        'issue' => [
            [Activity::STATUS_PACKING, Activity::STATUS_PACKED, Activity::STATUS_TRANSPORT_OUT, Activity::STATUS_AT_EVENT],
            [PackPipelineService::STAGE_PACKED, PackPipelineService::STAGE_TRANSPORT_TO, PackPipelineService::STAGE_AT_EVENT],
        ],
        'report' => [[], []],
        'return' => [
            [Activity::STATUS_TRANSPORT_BACK, Activity::STATUS_RETURNED],
            [PackPipelineService::STAGE_TRANSPORT_BACK, PackPipelineService::STAGE_RETURNED],
        ],
        'store' => [[Activity::STATUS_STORING, Activity::STATUS_COMPLETED], [PackPipelineService::STAGE_STORED]],
    ];

    private const TRANSPORT = [Activity::STATUS_TRANSPORT_OUT, Activity::STATUS_TRANSPORT_BACK, PackPipelineService::STAGE_TRANSPORT_TO, PackPipelineService::STAGE_TRANSPORT_BACK];

    public function __construct(
        private EntityManagerInterface $entityManager,
        private PackPipelineService $pipeline,
        private ActivityPackEventHistoryService $packHistory,
        private ActivityItemPipelineStatusService $itemStatus,
        private DemoEnvironmentGuard $guard,
        private DemoActors $actors,
        private DepartmentActivityPlanAction $plan,
        private DemoDepartmentInventorySeedService $inventory,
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
        $step = (string) ($params['step'] ?? '');
        if (!isset(self::FLOW[$step])) {
            throw new DemoScenarioException(sprintf('dep.activity.material: step muss %s sein.', implode(', ', array_keys(self::FLOW))));
        }
        $activity = $this->plan->activityIn($context, $report, (string) ($params['activity'] ?? ''), self::EXPECTED[$step]);
        if ($activity === null) {
            return;
        }
        $user = $this->actors->user((string) ($params['account'] ?? 'matwart'));
        $packItems = array_values($this->entityManager->getRepository(ActivityPackItem::class)->findBy(['activityId' => $activity->getId()], ['id' => 'ASC']));
        if ($packItems === []) {
            $packItems = $this->createPackList($activity, $user);
        }
        $keep = static fn (string $stage): bool => Activity::usesLogisticsWorkflow($activity->getType()) || !\in_array($stage, self::TRANSPORT, true);
        [$statuses, $stages] = array_map(static fn (array $list): array => array_filter($list, $keep), self::FLOW[$step]);

        if ($step === 'pack') {
            $this->move($activity, \array_slice($packItems, 0, intdiv(\count($packItems) + 1, 2)), PackPipelineService::STAGE_PACKED, $user, $at);
        }
        foreach ($stages as $stage) {
            $this->move($activity, $packItems, $stage, $user, $at);
        }
        foreach ($params['reports'] ?? [] as [$materialKey, $type, $quantity, $text]) {
            $this->reportIssue($context, $activity, (string) $materialKey, (string) $type, (int) $quantity, $text, $user, $at);
        }
        foreach ($statuses as $status) {
            if ($status !== $activity->getStatus()) {
                $this->plan->changeStatus($activity, $status, $user, $at);
            }
        }
        $this->entityManager->flush();
        $this->itemStatus->syncForActivity($activity);
        $this->entityManager->flush();
        ++$report->updated;
    }

    /** @param list<ActivityPackItem> $packItems */
    private function move(Activity $activity, array $packItems, string $stage, User $user, \DateTimeImmutable $at): void
    {
        $profile = $this->pipeline->profileForActivityType($activity->getType());
        $consumed = $stage === PackPipelineService::STAGE_STORED ? $this->consumedByMaterial($activity) : [];
        foreach ($packItems as $item) {
            $qty = $this->pipeline->maxForwardQty($item, $stage, $profile, $consumed[$item->getMaterialItemId()] ?? 0);
            $this->pipeline->applyForward($item, $stage, $qty, $profile);
            $this->packHistory->logPackMove($activity, $item, $stage, $qty, $user, 'bulk');
            if ($stage === PackPipelineService::STAGE_PACKED && $qty > 0) {
                $item->setPackedAt(\DateTime::createFromImmutable($at))->setPackedByUser($user);
            }
        }
        // Der Dienst stempelt mit der realen Zeit; der Verlauf der Demo soll die Zeit des Schritts zeigen.
        foreach ($this->entityManager->getUnitOfWork()->getScheduledEntityInsertions() as $entity) {
            if ($entity instanceof ActivityHistory && $entity->getAction() === 'pack_move') {
                $entity->setCreatedAt(\DateTime::createFromImmutable($at));
            }
        }
        $this->entityManager->flush();
    }

    /** Meldung wie über «Meldung erfassen»: Verbrauch senkt die erwartete Rückgabe, ein Schaden eröffnet ein Werkstatt-Ticket. */
    private function reportIssue(SeedContext $context, Activity $activity, string $materialKey, string $type, int $quantity, ?string $text, User $user, \DateTimeImmutable $at): void
    {
        $material = $this->inventory->jointMaterial($context, $materialKey);
        $packItem = $material !== null ? $this->entityManager->getRepository(ActivityPackItem::class)->findOneBy(['activityId' => $activity->getId(), 'materialItemId' => $material->getId()]) : null;
        if ($material === null || $packItem === null || $packItem->getQuantityIssued() < $quantity) {
            return;
        }
        $issue = (new ActivityIssueReport())->setActivity($activity)->setMaterialItem($material)->setType($type)->setQuantity($quantity)
            ->setDescription($text)->setReportedByUser($user)->setReportedAt(\DateTime::createFromImmutable($at))->setCreatedAt(\DateTime::createFromImmutable($at));
        $this->entityManager->persist($issue);
        if ($type === ActivityIssueReport::TYPE_CONSUMPTION) {
            $packItem->setQuantityIssued($packItem->getQuantityIssued() - $quantity);
        } else {
            WorkshopController::autoCreateFromIssueReport($this->entityManager, $issue, $activity, $user)?->setCreatedAt(\DateTime::createFromImmutable($at));
        }
        $this->plan->log($activity, 'issue_reported', ['type' => $type, 'material_item_id' => $material->getId(), 'quantity' => $quantity, 'description' => $text], $user, $at);
        $this->entityManager->flush();
    }

    /** @return array<string, int> */
    private function consumedByMaterial(Activity $activity): array
    {
        $out = [];
        foreach ($this->entityManager->getRepository(ActivityIssueReport::class)->findBy(['activityId' => $activity->getId(), 'type' => ActivityIssueReport::TYPE_CONSUMPTION]) as $issue) {
            $out[(string) $issue->getMaterialItemId()] = ($out[(string) $issue->getMaterialItemId()] ?? 0) + $issue->getQuantity();
        }

        return $out;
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
