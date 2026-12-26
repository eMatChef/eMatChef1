<?php

namespace App\Service;

use App\Entity\Activity;
use App\Entity\ActivityPackContainer;
use App\Entity\ActivityPackContainerItem;
use App\Entity\ActivityPackItem;
use App\Entity\User;
use App\Service\Log\LogService;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Pack-Pipeline-Buchungen im Verlauf der Aktivität, log_dep_activity (Phase 8 — §20.2). Der Aufrufer flusht.
 */
class ActivityPackEventHistoryService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private PackPipelineService $packPipeline,
        private LogService $logService,
    ) {}

    public function logPackMove(
        Activity $activity,
        ActivityPackItem $packItem,
        string $stage,
        int $quantity,
        ?User $user = null,
        ?string $source = null,
    ): void {
        if ($quantity <= 0) {
            return;
        }

        $profile = $this->packPipeline->profileForActivityType($activity->getType());
        $material = $packItem->getMaterialItem();

        $this->logService->activity($activity, 'activity.pack_move', [
            'pack_item_id' => $packItem->getId(),
            'material_item_id' => $packItem->getMaterialItemId(),
            'material_name' => $material?->getName(),
            'stage_to' => $stage,
            'journey_step' => $this->journeyStepForStage($stage, $profile),
            'quantity' => $quantity,
            'source' => $this->normalizeSource($source),
        ], null, $user);
    }

    public function logPackMoveBack(
        Activity $activity,
        ActivityPackItem $packItem,
        string $stage,
        int $quantity,
        ?User $user = null,
        ?string $source = null,
    ): void {
        if ($quantity <= 0) {
            return;
        }

        $profile = $this->packPipeline->profileForActivityType($activity->getType());
        $material = $packItem->getMaterialItem();

        $this->logService->activity($activity, 'activity.pack_moveback', [
            'pack_item_id' => $packItem->getId(),
            'material_item_id' => $packItem->getMaterialItemId(),
            'material_name' => $material?->getName(),
            'stage_from' => $stage,
            'journey_step' => $this->journeyStepForStage($stage, $profile),
            'quantity' => $quantity,
            'source' => $this->normalizeSource($source),
        ], null, $user);
    }

    public function logContainerBulk(
        Activity $activity,
        ActivityPackContainer $container,
        string $mode,
        string $stage,
        int $appliedUnits,
        int $updatedLines,
        ?User $user = null,
        ?string $source = null,
    ): void {
        if ($appliedUnits <= 0 && $updatedLines <= 0) {
            return;
        }

        $profile = $this->packPipeline->profileForActivityType($activity->getType());

        // Inhalt und Kiste, damit die Buchung auch bei diesen Materialien erscheint
        $related = $container->getContainerBatchId() !== null ? [['type' => 'batch', 'id' => $container->getContainerBatchId()]] : [];
        foreach ($this->entityManager->getRepository(ActivityPackContainerItem::class)->findBy(['packContainerId' => $container->getId()]) as $item) {
            $related[] = ['type' => 'material', 'id' => $item->getMaterialItemId()];
            if ($item->getMaterialBatchId() !== null) {
                $related[] = ['type' => 'batch', 'id' => $item->getMaterialBatchId()];
            }
        }

        $this->logService->activity($activity, 'activity.pack_container_bulk', [
            'pack_container_id' => $container->getId(),
            'container_label' => $container->getLabel(),
            'mode' => $mode,
            'stage_to' => $stage,
            'journey_step' => $this->journeyStepForStage($stage, $profile),
            'applied_units' => $appliedUnits,
            'updated_lines' => $updatedLines,
            'source' => $this->normalizeSource($source ?? 'bulk'),
        ], null, $user, $related);
    }

    private function journeyStepForStage(string $stage, string $profile): ?string
    {
        if ($profile === PackPipelineService::PROFILE_LOGISTICS) {
            return match ($stage) {
                PackPipelineService::STAGE_PACKED => 'pack',
                PackPipelineService::STAGE_TRANSPORT_TO => 'transport_out',
                PackPipelineService::STAGE_AT_EVENT => 'issue',
                PackPipelineService::STAGE_TRANSPORT_BACK => 'transport_back',
                PackPipelineService::STAGE_RETURNED => 'return',
                PackPipelineService::STAGE_STORED => 'store',
                default => null,
            };
        }

        return match ($stage) {
            PackPipelineService::STAGE_PACKED => 'pack',
            PackPipelineService::STAGE_AT_EVENT => 'issue',
            PackPipelineService::STAGE_RETURNED => 'return',
            PackPipelineService::STAGE_STORED => 'store',
            default => null,
        };
    }

    private function normalizeSource(?string $source): string
    {
        return \in_array($source, ['scan', 'tap', 'bulk'], true) ? $source : 'tap';
    }
}
