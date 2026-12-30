<?php

namespace App\Controller;

use App\Entity\Activity;
use App\Entity\ActivityItem;
use App\Entity\ActivityPackItem;
use App\Entity\ActivityReturnItem;
use App\Entity\ActivityIssueReport;
use App\Entity\ActivitySurplusReport;
use App\Entity\MaterialBatch;
use App\Entity\MaterialItem;
use App\Entity\User;
use App\Controller\WorkshopController;
use App\Service\Activity\ActivityPackLocks;
use App\Service\ActivityAccessService;
use App\Service\ActivityAccountingCostService;
use App\Service\ActivityItemPipelineStatusService;
use App\Service\ActivityKisteMaterialLinker;
use App\Service\ActivityPackEventHistoryService;
use App\Service\ActivityPackCrateCheckService;
use App\Service\ActivityWetDryingService;
use App\Service\InboxMessageService;
use App\Service\Issue\IssuePhotoAccessService;
use App\Service\Issue\IssueReportPhotoService;
use App\Service\PackPipelineService;
use App\Service\Log\LogService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Controller für den Aktivitäts-Workflow:
 * - Packliste (Materialwart packt Material)
 * - Issue Reports (Meldungen während Ausleihe)
 * - Rückgabe (Materialwart erfasst Retour)
 */
#[Route('/api/activities/{activityId}', name: 'api_activity_workflow_')]
class ActivityWorkflowController extends AbstractController
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private ActivityAccessService $activityAccess,
        private ActivityKisteMaterialLinker $kisteMaterialLinker,
        private ActivityPackCrateCheckService $packCrateCheckService,
        private PackPipelineService $packPipeline,
        private ActivityItemPipelineStatusService $activityItemPipelineStatus,
        private ActivityAccountingCostService $activityAccountingCost,
        private InboxMessageService $inboxMessageService,
        private IssueReportPhotoService $issueReportPhotoService,
        private IssuePhotoAccessService $issuePhotoAccess,
        private ActivityPackEventHistoryService $packEventHistory,
        private ActivityWetDryingService $wetDrying,
        private LogService $logService,
        private ActivityPackLocks $packLocks,
    ) {}

    // ═══════════════════════════════════════════════
    // PACKLISTE
    // ═══════════════════════════════════════════════

    /**
     * Packliste laden (wird beim Wechsel zu "packing" aus ActivityItems erzeugt)
     */
    #[Route('/pack-items', name: 'pack_items_list', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function listPackItems(string $activityId): JsonResponse
    {
        $activity = $this->findActivityForUser($activityId);
        if ($activity instanceof JsonResponse) {
            return $activity;
        }

        $this->packLocks->locked($activity, function () use ($activity): void {
            $this->kisteMaterialLinker->reconcileOrphanPackItemsWithoutMaterialLine($activity);

            $user = $this->getUser();
            if ($this->kisteMaterialLinker->reconcileShellPackItemsPackedFromContainers(
                $activity,
                $user instanceof User ? $user : null,
            )) {
                $this->activityItemPipelineStatus->syncForActivity($activity);
                $this->entityManager->flush();
            }
        });

        $items = $this->entityManager->getRepository(ActivityPackItem::class)
            ->createQueryBuilder('pi')
            ->leftJoin('pi.materialItem', 'mi')
            ->addSelect('mi')
            ->leftJoin('mi.linkedContainerBatch', 'linkCb')
            ->addSelect('linkCb')
            ->leftJoin('mi.storageAddress', 'storAddr')
            ->addSelect('storAddr')
            ->leftJoin('pi.packedByUser', 'u')
            ->addSelect('u')
            ->where('pi.activityId = :activityId')
            ->setParameter('activityId', $activityId)
            ->orderBy('mi.name', 'ASC')
            ->getQuery()
            ->getResult();

        $materialIds = [];
        foreach ($items as $item) {
            $materialIds[] = $item->getMaterialItemId();
        }
        $rackSlotByMid = $this->loadPrimaryStorageRackSlotByMaterialIds($materialIds);

        $result = [];
        foreach ($items as $item) {
            $mid = $item->getMaterialItemId();
            $rs = $rackSlotByMid[$mid] ?? ['rack_name' => null, 'slot_name' => null];
            $mi = $item->getMaterialItem();
            $storAddr = $mi->getStorageAddress();
            $addrName = $storAddr ? $storAddr->getName() : null;
            $result[] = $this->serializePackItem(
                $item,
                $rs['rack_name'] ?? null,
                $rs['slot_name'] ?? null,
                $addrName
            );
        }

        return new JsonResponse($result);
    }

    /**
     * Packliste initialisieren (aus den bestellten ActivityItems)
     * Wird automatisch beim Übergang zu "packing" aufgerufen, kann aber auch manuell ausgelöst werden.
     */
    #[Route('/pack-items/init', name: 'pack_items_init', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function initPackItems(string $activityId): JsonResponse
    {
        $activity = $this->findActivityForUser($activityId);
        if ($activity instanceof JsonResponse) {
            return $activity;
        }

        return $this->packLocks->locked($activity, fn (): JsonResponse => $this->initPackItemsLocked($activity, $activityId));
    }

    private function initPackItemsLocked(Activity $activity, string $activityId): JsonResponse
    {
        // Nur wenn noch keine Packliste existiert
        $existingCount = $this->entityManager->getRepository(ActivityPackItem::class)
            ->count(['activityId' => $activityId]);

        if ($existingCount > 0) {
            return new JsonResponse(['message' => 'Packliste existiert bereits', 'count' => $existingCount]);
        }

        // Aus den ActivityItems erzeugen
        $activityItems = $this->entityManager->getRepository(ActivityItem::class)
            ->findBy(['activityId' => $activityId]);

        $user = $this->getUser();
        $count = 0;

        foreach ($activityItems as $ai) {
            $packItem = new ActivityPackItem();
            $packItem->setActivity($activity);
            $packItem->setMaterialItem($ai->getMaterialItem());
            $packItem->setQuantityOrdered($ai->getQuantity());
            $packItem->setQuantityPacked(0);
            $packItem->setConditionOut('ok');

            if ($user instanceof User) {
                $packItem->setPackedByUser($user);
            }

            $this->entityManager->persist($packItem);
            $count++;
        }

        $this->activityItemPipelineStatus->syncForActivity($activity);
        $this->entityManager->flush();

        return new JsonResponse(['message' => "$count Pack-Positionen erstellt", 'count' => $count], 201);
    }

    /**
     * Einzelne Pack-Position aktualisieren
     * Body: { "quantity_packed": 5, "condition_out": "ok", "batch_numbers": "SN123", "notes": "..." }
     */
    #[Route('/pack-items/{packItemId}', name: 'pack_items_update', methods: ['PATCH'])]
    #[IsGranted('ROLE_USER')]
    public function updatePackItem(string $activityId, string $packItemId, Request $request): JsonResponse
    {
        $activity = $this->findActivityForUser($activityId);
        if ($activity instanceof JsonResponse) {
            return $activity;
        }

        return $this->packLocks->locked($activity, fn (): JsonResponse => $this->updatePackItemLocked($activity, $activityId, $packItemId, $request));
    }

    private function updatePackItemLocked(Activity $activity, string $activityId, string $packItemId, Request $request): JsonResponse
    {
        if (!$activity->isPackListEditable()) {
            return new JsonResponse(['error' => 'Packliste kann in Status "' . $activity->getStatus() . '" nicht bearbeitet werden'], 422);
        }

        $packItem = $this->entityManager->getRepository(ActivityPackItem::class)->find($packItemId);
        if (!$packItem || $packItem->getActivityId() !== $activityId) {
            return new JsonResponse(['error' => 'Pack-Position nicht gefunden'], 404);
        }

        $data = json_decode($request->getContent(), true);

        if (isset($data['quantity_packed'])) {
            $packItem->setQuantityPacked(max(0, (int)$data['quantity_packed']));
        }
        if (isset($data['quantity_issued'])) {
            $packItem->setQuantityIssued(max(0, (int)$data['quantity_issued']));
        }
        if (isset($data['quantity_returned'])) {
            $packItem->setQuantityReturned(max(0, (int)$data['quantity_returned']));
        }
        if (isset($data['condition_out'])) {
            $packItem->setConditionOut($data['condition_out']);
        }
        if (array_key_exists('batch_numbers', $data)) {
            $packItem->setBatchNumbers($data['batch_numbers']);
        }
        if (array_key_exists('notes', $data)) {
            $packItem->setNotes($data['notes']);
        }

        $packItem->setPackedAt(new \DateTime());
        $packItem->setUpdatedAt(new \DateTime());

        $user = $this->getUser();
        if ($user instanceof User) {
            $packItem->setPackedByUser($user);
        }

        $this->activityItemPipelineStatus->syncForActivity($activity);
        $this->entityManager->flush();

        $d = $this->storageDisplayForPackItem($packItem);

        return new JsonResponse($this->serializePackItem($packItem, $d['rack'], $d['slot'], $d['address']));
    }

    /**
     * Alle Pack-Positionen auf einmal aktualisieren (Batch-Update)
     * Body: { "items": [{ "id": "...", "quantity_packed": 5, ... }, ...] }
     */
    #[Route('/pack-items/batch', name: 'pack_items_batch', methods: ['PUT'])]
    #[IsGranted('ROLE_USER')]
    public function batchUpdatePackItems(string $activityId, Request $request): JsonResponse
    {
        $activity = $this->findActivityForUser($activityId);
        if ($activity instanceof JsonResponse) {
            return $activity;
        }

        return $this->packLocks->locked($activity, fn (): JsonResponse => $this->batchUpdatePackItemsLocked($activity, $activityId, $request));
    }

    private function batchUpdatePackItemsLocked(Activity $activity, string $activityId, Request $request): JsonResponse
    {
        if (!$activity->isPackListEditable()) {
            return new JsonResponse(['error' => 'Packliste kann in Status "' . $activity->getStatus() . '" nicht bearbeitet werden'], 422);
        }

        $data = json_decode($request->getContent(), true);
        $items = $data['items'] ?? [];
        $user = $this->getUser();
        $updated = 0;

        foreach ($items as $itemData) {
            if (empty($itemData['id'])) continue;

            $packItem = $this->entityManager->getRepository(ActivityPackItem::class)->find($itemData['id']);
            if (!$packItem || $packItem->getActivityId() !== $activityId) continue;

            if (isset($itemData['quantity_packed'])) {
                $packItem->setQuantityPacked(max(0, (int)$itemData['quantity_packed']));
            }
            if (isset($itemData['condition_out'])) {
                $packItem->setConditionOut($itemData['condition_out']);
            }
            if (array_key_exists('batch_numbers', $itemData)) {
                $packItem->setBatchNumbers($itemData['batch_numbers']);
            }
            if (array_key_exists('notes', $itemData)) {
                $packItem->setNotes($itemData['notes']);
            }

            $packItem->setPackedAt(new \DateTime());
            $packItem->setUpdatedAt(new \DateTime());

            if ($user instanceof User) {
                $packItem->setPackedByUser($user);
            }

            $updated++;
        }

        $this->activityItemPipelineStatus->syncForActivity($activity);
        $this->entityManager->flush();

        return new JsonResponse(['message' => "$updated Positionen aktualisiert", 'updated' => $updated]);
    }

    /**
     * Pack-Fortschritt abfragen (Statistik)
     */
    #[Route('/pack-progress', name: 'pack_progress', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function packProgress(string $activityId): JsonResponse
    {
        $activity = $this->findActivityForUser($activityId);
        if ($activity instanceof JsonResponse) {
            return $activity;
        }

        $items = $this->entityManager->getRepository(ActivityPackItem::class)
            ->findBy(['activityId' => $activityId]);

        $totalItems = count($items);
        $packedItems = 0;
        $totalOrdered = 0;
        $totalPacked = 0;

        foreach ($items as $item) {
            $totalOrdered += $item->getQuantityOrdered();
            $totalPacked += $item->getQuantityPacked();
            if ($item->isFullyPacked()) {
                $packedItems++;
            }
        }

        return new JsonResponse([
            'total_items' => $totalItems,
            'packed_items' => $packedItems,
            'total_ordered' => $totalOrdered,
            'total_packed' => $totalPacked,
            'progress_percent' => $totalItems > 0 ? round(($packedItems / $totalItems) * 100) : 0,
            'is_complete' => $packedItems === $totalItems && $totalItems > 0,
        ]);
    }

    /**
     * Pack-Position zur nächsten Stufe verschieben (Teilmenge möglich)
     * Body: { "stage": "packed"|"transport_to"|"at_event"|"transport_back"|"returned", "quantity": 5 }
     */
    #[Route('/pack-items/{packItemId}/move', name: 'pack_items_move', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function movePackItem(string $activityId, string $packItemId, Request $request): JsonResponse
    {
        $activity = $this->findActivityForUser($activityId);
        if ($activity instanceof JsonResponse) {
            return $activity;
        }

        return $this->packLocks->locked($activity, fn (): JsonResponse => $this->movePackItemLocked($activity, $activityId, $packItemId, $request));
    }

    private function movePackItemLocked(Activity $activity, string $activityId, string $packItemId, Request $request): JsonResponse
    {
        $packItem = $this->entityManager->getRepository(ActivityPackItem::class)
            ->createQueryBuilder('pi')
            ->leftJoin('pi.materialItem', 'mi')
            ->addSelect('mi')
            ->where('pi.id = :id')
            ->setParameter('id', $packItemId)
            ->getQuery()
            ->getOneOrNullResult();
        if (!$packItem || $packItem->getActivityId() !== $activityId) {
            return new JsonResponse(['error' => 'Pack-Position nicht gefunden'], 404);
        }
        if ($packItem->getMaterialItem() === null) {
            return new JsonResponse(['error' => 'Material zur Pack-Position nicht gefunden'], 404);
        }

        $data = json_decode($request->getContent(), true);
        $stage = $this->packPipeline->normalizeStage((string) ($data['stage'] ?? ''));
        $qty = max(0, (int)($data['quantity'] ?? 0));
        $profile = $this->packPipeline->profileForActivityType($activity->getType());
        $fromWet = !empty($data['from_wet']);

        if ($qty === 0) {
            return new JsonResponse(['error' => 'Menge muss grösser als 0 sein'], 400);
        }

        if (!in_array($stage, PackPipelineService::allForwardStages(), true)) {
            return new JsonResponse(['error' => 'Ungültige Stufe'], 400);
        }

        $user = $this->getUser();
        if ($user instanceof User) {
            $allowedStages = $this->activityAccess->allowedPackMoveStagesForUser($user, $activity);
            if ($allowedStages !== null && !\in_array($stage, $allowedStages, true)) {
                return new JsonResponse(['error' => 'Keine Berechtigung für diese Pack-Stufe'], 403);
            }
        }

        if ($fromWet) {
            if ($stage !== PackPipelineService::STAGE_STORED) {
                return new JsonResponse(['error' => 'from_wet nur für Stufe stored'], 400);
            }
            $maxAllowed = $this->packPipeline->maxStoreFromWet($packItem);
            if ($qty > $maxAllowed) {
                return new JsonResponse(['error' => "Maximal $maxAllowed verfügbar (nass)"], 422);
            }
            $this->wetDrying->storeFromWetPackItem($packItem, $qty);
        } else {
            $maxAllowed = $this->maxForwardAllowedForPackItem($activity, $packItem, $stage, $profile);
            if ($qty > $maxAllowed) {
                return new JsonResponse(['error' => "Maximal $maxAllowed verfügbar"], 422);
            }

            $this->packPipeline->applyForward($packItem, $stage, $qty, $profile);
        }

        $user = $this->getUser();
        $source = is_array($data) ? ($data['source'] ?? null) : null;
        $this->packEventHistory->logPackMove(
            $activity,
            $packItem,
            $stage,
            $qty,
            $user instanceof User ? $user : null,
            is_string($source) ? $source : ($fromWet ? 'store_from_wet' : null),
        );

        if ($stage === PackPipelineService::STAGE_PACKED) {
            $packItem->setPackedAt(new \DateTime());
            if ($user instanceof User) {
                $packItem->setPackedByUser($user);
            }
        }

        $packItem->setUpdatedAt(new \DateTime());
        $this->activityItemPipelineStatus->syncForActivity($activity);
        $this->kisteMaterialLinker->reconcileShellPackItemsPackedFromContainers(
            $activity,
            $user instanceof User ? $user : null,
        );
        $this->entityManager->flush();

        if ($stage === PackPipelineService::STAGE_STORED) {
            $material = $packItem->getMaterialItem();
            if ($material !== null) {
                $this->packLocks->afterCommit(fn () => $this->activityAccountingCost->enqueueAccountingForMaterialOnStore($activity, $material->getId()));
            }
        }

        $d = $this->storageDisplayForPackItem($packItem);

        return new JsonResponse($this->serializePackItem($packItem, $d['rack'], $d['slot'], $d['address']));
    }

    /**
     * Nass-/Trocknungs-Disposition setzen (nach Retour).
     * Body: { quantity_wet, wet_hung, wet_drying_* }
     */
    #[Route('/pack-items/{packItemId}/wet', name: 'pack_items_wet', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function setPackItemWet(string $activityId, string $packItemId, Request $request): JsonResponse
    {
        $activity = $this->findActivityForUser($activityId);
        if ($activity instanceof JsonResponse) {
            return $activity;
        }

        return $this->packLocks->locked($activity, fn (): JsonResponse => $this->setPackItemWetLocked($activity, $activityId, $packItemId, $request));
    }

    private function setPackItemWetLocked(Activity $activity, string $activityId, string $packItemId, Request $request): JsonResponse
    {
        $packItem = $this->entityManager->getRepository(ActivityPackItem::class)->find($packItemId);
        if (!$packItem || $packItem->getActivityId() !== $activityId) {
            return new JsonResponse(['error' => 'Pack-Position nicht gefunden'], 404);
        }

        $data = json_decode($request->getContent(), true);
        if (!\is_array($data)) {
            return new JsonResponse(['error' => 'Ungültiger Body'], 400);
        }

        $user = $this->getUser();
        try {
            $this->wetDrying->applyWetDispositionToPackItem(
                $activity,
                $packItem,
                $data,
                $user instanceof User ? $user : null,
            );
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 422);
        }
        $packItem->setUpdatedAt(new \DateTime());
        $this->entityManager->flush();

        $d = $this->storageDisplayForPackItem($packItem);

        return new JsonResponse($this->serializePackItem($packItem, $d['rack'], $d['slot'], $d['address']));
    }

    /**
     * Pack-Position zur vorherigen Stufe zurückverschieben (Teilmenge möglich)
     * Body: { "stage": "packed"|"transport_to"|"at_event"|"transport_back"|"returned", "quantity": 5 }
     */
    #[Route('/pack-items/{packItemId}/moveback', name: 'pack_items_moveback', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function moveBackPackItem(string $activityId, string $packItemId, Request $request): JsonResponse
    {
        $activity = $this->findActivityForUser($activityId);
        if ($activity instanceof JsonResponse) {
            return $activity;
        }

        return $this->packLocks->locked($activity, fn (): JsonResponse => $this->moveBackPackItemLocked($activity, $activityId, $packItemId, $request));
    }

    private function moveBackPackItemLocked(Activity $activity, string $activityId, string $packItemId, Request $request): JsonResponse
    {
        $packItem = $this->entityManager->getRepository(ActivityPackItem::class)->find($packItemId);
        if (!$packItem || $packItem->getActivityId() !== $activityId) {
            return new JsonResponse(['error' => 'Pack-Position nicht gefunden'], 404);
        }

        $data = json_decode($request->getContent(), true);
        $stage = $this->packPipeline->normalizeStage((string) ($data['stage'] ?? ''));
        $qty = max(0, (int)($data['quantity'] ?? 0));

        if ($qty === 0) {
            return new JsonResponse(['error' => 'Menge muss grösser als 0 sein'], 400);
        }

        if (!in_array($stage, PackPipelineService::allForwardStages(), true)) {
            return new JsonResponse(['error' => 'Ungültige Stufe'], 400);
        }

        $profile = $this->packPipeline->profileForActivityType($activity->getType());
        $canRemove = $this->packPipeline->maxBackwardQty($packItem, $stage, $profile);
        if ($qty > $canRemove) {
            return new JsonResponse(['error' => "Maximal $canRemove können zurückgenommen werden"], 422);
        }

        $this->packPipeline->applyBackward($packItem, $stage, $qty);

        $user = $this->getUser();
        $source = is_array($data) ? ($data['source'] ?? null) : null;
        $this->packEventHistory->logPackMoveBack(
            $activity,
            $packItem,
            $stage,
            $qty,
            $user instanceof User ? $user : null,
            is_string($source) ? $source : null,
        );

        $packItem->setUpdatedAt(new \DateTime());
        $this->activityItemPipelineStatus->syncForActivity($activity);
        $this->entityManager->flush();

        $d = $this->storageDisplayForPackItem($packItem);

        return new JsonResponse($this->serializePackItem($packItem, $d['rack'], $d['slot'], $d['address']));
    }

    /**
     * Lose Bestände für Kistencheck (Nachlegen) — mehrere Material-IDs.
     * Query: material_item_ids=id1,id2,…
     */
    #[Route('/pack-items/{packItemId}/crate-check-stock', name: 'pack_items_crate_check_stock', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function packItemCrateCheckStock(string $activityId, string $packItemId, Request $request): JsonResponse
    {
        $activity = $this->findActivityForUser($activityId);
        if ($activity instanceof JsonResponse) {
            return $activity;
        }

        $packItem = $this->entityManager->getRepository(ActivityPackItem::class)->find($packItemId);
        if (!$packItem || $packItem->getActivityId() !== $activityId) {
            return new JsonResponse(['error' => 'Pack-Position nicht gefunden'], 404);
        }

        $raw = (string) $request->query->get('material_item_ids', '');
        $ids = array_values(array_filter(array_map('trim', explode(',', $raw))));
        $stock = $this->packCrateCheckService->looseStockByMaterialIds($activity->getDepartmentId(), $ids);

        return new JsonResponse(['loose_stock_by_material_id' => $stock]);
    }

    /**
     * Sichtkontrolle Phys.-Kombi-Kiste vor Weiterbuchen (History, Nachlegen, Meldungen).
     * Body: siehe ActivityPackCrateCheckService::apply
     */
    #[Route('/pack-items/{packItemId}/crate-check', name: 'pack_items_crate_check', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function packItemCrateCheck(string $activityId, string $packItemId, Request $request): JsonResponse
    {
        $activity = $this->findActivityForUser($activityId);
        if ($activity instanceof JsonResponse) {
            return $activity;
        }

        return $this->packLocks->locked($activity, fn (): JsonResponse => $this->packItemCrateCheckLocked($activity, $activityId, $packItemId, $request));
    }

    private function packItemCrateCheckLocked(Activity $activity, string $activityId, string $packItemId, Request $request): JsonResponse
    {
        if (!$activity->isPackListEditable()) {
            return new JsonResponse(['error' => 'Packliste kann in Status "' . $activity->getStatus() . '" nicht bearbeitet werden'], 422);
        }

        $packItem = $this->entityManager->getRepository(ActivityPackItem::class)->find($packItemId);
        if (!$packItem || $packItem->getActivityId() !== $activityId) {
            return new JsonResponse(['error' => 'Pack-Position nicht gefunden'], 404);
        }

        if (!$this->packCrateCheckService->isPackItemEligibleForCrateCheck($activity, $packItem)) {
            return new JsonResponse(['error' => 'Kistencheck nur für Pack-Kisten (Kombi oder zugewiesene Rakokiste)'], 422);
        }

        $data = json_decode($request->getContent(), true);
        if (!is_array($data)) {
            return new JsonResponse(['error' => 'Ungültiger JSON-Body'], 400);
        }

        $user = $this->getUser();
        $result = $this->packCrateCheckService->apply(
            $activity,
            $packItem,
            $data,
            $user instanceof User ? $user : null,
        );

        return new JsonResponse($result, ($result['ok'] ?? false) ? 200 : 422);
    }

    /**
     * Alle Pack-Positionen zur nächsten Stufe verschieben (Batch)
     * Body: { "stage": "packed"|"at_event"|"returned" }
     */
    #[Route('/pack-items/move-all', name: 'pack_items_move_all', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function moveAllPackItems(string $activityId, Request $request): JsonResponse
    {
        $activity = $this->findActivityForUser($activityId);
        if ($activity instanceof JsonResponse) {
            return $activity;
        }

        return $this->packLocks->locked($activity, fn (): JsonResponse => $this->moveAllPackItemsLocked($activity, $activityId, $request));
    }

    private function moveAllPackItemsLocked(Activity $activity, string $activityId, Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);
        $stage = $this->packPipeline->normalizeStage((string) ($data['stage'] ?? ''));
        $profile = $this->packPipeline->profileForActivityType($activity->getType());
        $source = is_array($data) ? ($data['source'] ?? null) : null;
        $sourceStr = is_string($source) ? $source : 'bulk';

        if (!in_array($stage, PackPipelineService::allForwardStages(), true)) {
            return new JsonResponse(['error' => 'Ungültige Stufe'], 400);
        }

        $user = $this->getUser();
        if ($user instanceof User) {
            $allowedStages = $this->activityAccess->allowedPackMoveStagesForUser($user, $activity);
            if ($allowedStages !== null && !\in_array($stage, $allowedStages, true)) {
                return new JsonResponse(['error' => 'Keine Berechtigung für diese Pack-Stufe'], 403);
            }
        }

        $packItems = $this->entityManager->getRepository(ActivityPackItem::class)
            ->findBy(['activityId' => $activityId]);

        $moved = 0;

        foreach ($packItems as $packItem) {
            $remaining = $this->maxForwardAllowedForPackItem($activity, $packItem, $stage, $profile);
            if ($remaining <= 0) {
                continue;
            }

            $this->packPipeline->applyForward($packItem, $stage, $remaining, $profile);

            $this->packEventHistory->logPackMove(
                $activity,
                $packItem,
                $stage,
                $remaining,
                $user instanceof User ? $user : null,
                $sourceStr,
            );

            if ($stage === PackPipelineService::STAGE_PACKED) {
                $packItem->setPackedAt(new \DateTime());
                if ($user instanceof User) {
                    $packItem->setPackedByUser($user);
                }
            }

            $packItem->setUpdatedAt(new \DateTime());
            $moved++;
        }

        $this->activityItemPipelineStatus->syncForActivity($activity);
        $this->entityManager->flush();

        if ($stage === PackPipelineService::STAGE_STORED) {
            $seenMaterialIds = [];
            foreach ($packItems as $packItem) {
                $material = $packItem->getMaterialItem();
                if ($material === null) {
                    continue;
                }
                $mid = $material->getId();
                if (isset($seenMaterialIds[$mid])) {
                    continue;
                }
                $seenMaterialIds[$mid] = true;
                $this->packLocks->afterCommit(fn () => $this->activityAccountingCost->enqueueAccountingForMaterialOnStore($activity, $mid));
            }
        }

        return new JsonResponse(['message' => "$moved Positionen verschoben", 'moved' => $moved]);
    }

    // ═══════════════════════════════════════════════
    // MELDUNGEN (Issue Reports)
    // ═══════════════════════════════════════════════

    /**
     * Meldungen für eine Aktivität laden
     */
    #[Route('/issues', name: 'issues_list', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function listIssues(string $activityId): JsonResponse
    {
        $activity = $this->findActivityForUser($activityId);
        if ($activity instanceof JsonResponse) {
            return $activity;
        }

        $reports = $this->entityManager->getRepository(ActivityIssueReport::class)
            ->createQueryBuilder('ir')
            ->leftJoin('ir.materialItem', 'mi')
            ->addSelect('mi')
            ->leftJoin('ir.reportedByUser', 'ru')
            ->addSelect('ru')
            ->where('ir.activityId = :activityId')
            ->setParameter('activityId', $activityId)
            ->orderBy('ir.reportedAt', 'DESC')
            ->getQuery()
            ->getResult();

        $result = [];
        foreach ($reports as $report) {
            $result[] = $this->issueReportPhotoService->serializeIssueReport($report);
        }

        return new JsonResponse($result);
    }

    /**
     * Neue Meldung erstellen
     * Body: { "material_item_id": "...", "type": "damage", "quantity": 1, "description": "..." }
     */
    #[Route('/issues', name: 'issues_create', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function createIssue(string $activityId, Request $request): JsonResponse
    {
        $activity = $this->findActivityForUser($activityId);
        if ($activity instanceof JsonResponse) {
            return $activity;
        }

        return $this->packLocks->locked($activity, fn (): JsonResponse => $this->createIssueLocked($activity, $activityId, $request));
    }

    private function createIssueLocked(Activity $activity, string $activityId, Request $request): JsonResponse
    {
        if (!$activity->canReportIssues()) {
            return new JsonResponse(['error' => 'Meldungen sind in diesem Aktivitätsstatus nicht möglich'], 422);
        }

        $user = $this->getUser();
        if (!$user instanceof User) {
            return new JsonResponse(['error' => 'Nicht authentifiziert'], 401);
        }
        if (!$this->activityAccess->canUserReportActivityIssues($user, $activity)) {
            return new JsonResponse(['error' => 'Keine Berechtigung für Meldungen in diesem Aktivitätsstatus'], 403);
        }

        $data = json_decode($request->getContent(), true);

        $type = $data['type'] ?? 'damage';
        if (!in_array($type, ActivityIssueReport::ALL_TYPES)) {
            return new JsonResponse(['error' => 'Ungültiger Typ. Erlaubt: ' . implode(', ', ActivityIssueReport::ALL_TYPES)], 400);
        }

        $quantityRequested = max(1, (int) ($data['quantity'] ?? 1));

        if (!empty($data['material_item_id'])
            && in_array($type, [
                ActivityIssueReport::TYPE_REPAIR,
                ActivityIssueReport::TYPE_DAMAGE,
                ActivityIssueReport::TYPE_LOSS,
            ], true)
        ) {
            $issueQtyErr = $this->validateIssueQuantityWithinIssued(
                $activityId,
                (string) $data['material_item_id'],
                $quantityRequested,
                $type
            );
            if ($issueQtyErr !== null) {
                return new JsonResponse(['error' => $issueQtyErr], 422);
            }
        }

        if ($type === ActivityIssueReport::TYPE_CONSUMPTION && !empty($data['material_item_id'])) {
            $consumptionErr = $this->validateConsumptionWithinBooked(
                $activityId,
                (string) $data['material_item_id'],
                $quantityRequested
            );
            if ($consumptionErr !== null) {
                return new JsonResponse(['error' => $consumptionErr], 422);
            }
        }

        try {
            $report = new ActivityIssueReport();
            $report->setActivity($activity);
            $report->setType($type);
            $report->setQuantity($quantityRequested);
            $report->setDescription($data['description'] ?? null);
            if (!empty($data['photo_url']) && \is_string($data['photo_url'])) {
                $legacyUrl = trim($data['photo_url']);
                if ($legacyUrl !== '') {
                    $report->setPhotoUrl($legacyUrl);
                    $report->setPhotos([['url' => $legacyUrl, 'legacy' => true]]);
                }
            }
            $report->setNotes($data['notes'] ?? null);

            if (isset($data['repair_checklist']) && \is_array($data['repair_checklist'])) {
                $report->setRepairChecklist($data['repair_checklist']);
            }

            if (!empty($data['material_item_id'])) {
                $materialItem = $this->entityManager->getRepository(MaterialItem::class)
                    ->find($data['material_item_id']);
                if ($materialItem) {
                    $report->setMaterialItem($materialItem);
                }
            }

            $user = $this->getUser();
            if ($user instanceof User) {
                $report->setReportedByUser($user);
            }

            $this->entityManager->persist($report);

            // Bei Verlust oder Verbrauch: quantityIssued im PackItem reduzieren
            // Damit weniger Rückgabe erwartet wird
            if (in_array($type, [ActivityIssueReport::TYPE_LOSS, ActivityIssueReport::TYPE_CONSUMPTION])
                && !empty($data['material_item_id'])
            ) {
                $packItem = $this->entityManager->getRepository(ActivityPackItem::class)->findOneBy([
                    'activityId' => $activity->getId(),
                    'materialItemId' => $data['material_item_id'],
                ]);
                if ($packItem) {
                    $newIssued = max(0, $packItem->getQuantityIssued() - $report->getQuantity());
                    $packItem->setQuantityIssued($newIssued);
                    // Returned darf nicht grösser als issued sein
                    if ($packItem->getQuantityReturned() > $newIssued) {
                        $packItem->setQuantityReturned($newIssued);
                    }
                }
            }

            // History-Eintrag
            $this->createHistoryEntry($activity, 'issue_reported', [
                'type' => $type,
                'material_item_id' => $data['material_item_id'] ?? null,
                'quantity' => $report->getQuantity(),
            ], $report->getDescription());

            // ── Auto-Erstellung Workshop-Ticket bei repair/damage/loss ──
            $workshopTicket = null;
            if (in_array($type, [ActivityIssueReport::TYPE_REPAIR, ActivityIssueReport::TYPE_DAMAGE, ActivityIssueReport::TYPE_LOSS])) {
                $currentUser = $this->getUser();
                $workshopTicket = WorkshopController::autoCreateFromIssueReport(
                    $this->entityManager,
                    $this->logService,
                    $report,
                    $activity,
                    $currentUser instanceof User ? $currentUser : null
                );
            }

            $this->entityManager->flush();

            if ($user instanceof User) {
                $this->packLocks->afterCommit(fn () => $this->inboxMessageService->notifyActivityIssueReported($activity, $user, $report));
            }

            if ($type === ActivityIssueReport::TYPE_LOSS) {
                $this->packLocks->afterCommit(fn () => $this->activityAccountingCost->syncActivityAccountingFollowUps($activity));
            }

            $response = $this->issueReportPhotoService->serializeIssueReport($report);
            if ($workshopTicket) {
                $response['workshop_ticket_id'] = $workshopTicket->getId();
                $response['workshop_ticket_created'] = true;
            }

            return new JsonResponse($response, 201);
        } catch (\Exception $e) {
            $this->entityManager->getConnection()->setRollbackOnly();

            return new JsonResponse(['error' => 'Fehler: ' . $e->getMessage()], 500);
        }
    }

    /**
     * Foto zu einer Meldung hochladen (nach createIssue, max. 3 Fotos).
     */
    #[Route('/issues/{issueId}/photos', name: 'issues_upload_photo', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function uploadIssuePhoto(string $activityId, string $issueId, Request $request): JsonResponse
    {
        $activity = $this->findActivityForUser($activityId);
        if ($activity instanceof JsonResponse) {
            return $activity;
        }

        $file = $request->files->get('photo');
        if (!$file instanceof \Symfony\Component\HttpFoundation\File\UploadedFile) {
            return new JsonResponse(['error' => 'photo ist erforderlich'], 400);
        }

        try {
            $user = $this->requireUser();
            $report = $this->issuePhotoAccess->requireIssueReport($activityId, $issueId);
            $issue = $this->issueReportPhotoService->addPhoto($activity, $report, $user, $file);

            return new JsonResponse(['issue' => $issue, 'message' => 'Foto hochgeladen']);
        } catch (\Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 403);
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 400);
        }
    }

    /**
     * Meldung als erledigt markieren
     */
    #[Route('/issues/{issueId}/resolve', name: 'issues_resolve', methods: ['PATCH'])]
    #[IsGranted('ROLE_USER')]
    public function resolveIssue(string $activityId, string $issueId, Request $request): JsonResponse
    {
        $report = $this->entityManager->getRepository(ActivityIssueReport::class)->find($issueId);
        if (!$report || $report->getActivityId() !== $activityId) {
            return new JsonResponse(['error' => 'Meldung nicht gefunden'], 404);
        }

        $data = json_decode($request->getContent(), true);

        $report->setResolved(true);
        $report->setResolvedAt(new \DateTime());

        if (isset($data['notes'])) {
            $report->setNotes($data['notes']);
        }

        $user = $this->getUser();
        if ($user instanceof User) {
            $report->setResolvedByUser($user);
        }

        $this->entityManager->flush();

        return new JsonResponse($this->issueReportPhotoService->serializeIssueReport($report));
    }

    /**
     * Verbrauchsmeldung anpassen (Menge / Notiz).
     * Body: { "quantity": 2, "description": "..." }
     */
    #[Route('/issues/{issueId}/consumption', name: 'issues_update_consumption', methods: ['PATCH'])]
    #[IsGranted('ROLE_USER')]
    public function updateConsumptionIssue(string $activityId, string $issueId, Request $request): JsonResponse
    {
        $activity = $this->findActivityForUser($activityId);
        if ($activity instanceof JsonResponse) {
            return $activity;
        }

        return $this->packLocks->locked($activity, fn (): JsonResponse => $this->updateConsumptionIssueLocked($activity, $activityId, $issueId, $request));
    }

    private function updateConsumptionIssueLocked(Activity $activity, string $activityId, string $issueId, Request $request): JsonResponse
    {
        $report = $this->entityManager->getRepository(ActivityIssueReport::class)->find($issueId);
        if (!$report || $report->getActivityId() !== $activityId) {
            return new JsonResponse(['error' => 'Meldung nicht gefunden'], 404);
        }

        $currentUser = $this->getUser();
        if (!$currentUser instanceof User) {
            return new JsonResponse(['error' => 'Nicht authentifiziert'], 401);
        }

        $deny = $this->assertCanManageConsumptionReport($currentUser, $activity, $report);
        if ($deny !== null) {
            return $deny;
        }

        $data = json_decode($request->getContent(), true) ?? [];
        $oldQty = $report->getQuantity();
        $newQty = array_key_exists('quantity', $data)
            ? max(0, (int) $data['quantity'])
            : $oldQty;

        if ($newQty < 1) {
            return new JsonResponse(['error' => 'Menge muss mindestens 1 sein — zum Entfernen die Meldung löschen.'], 422);
        }

        $materialItemId = $report->getMaterialItemId();
        if ($materialItemId === null || $materialItemId === '') {
            return new JsonResponse(['error' => 'Material fehlt an dieser Meldung'], 422);
        }

        $consumptionErr = $this->validateConsumptionWithinBooked(
            $activityId,
            $materialItemId,
            $newQty,
            $issueId,
        );
        if ($consumptionErr !== null) {
            return new JsonResponse(['error' => $consumptionErr], 422);
        }

        $report->setQuantity($newQty);
        if (array_key_exists('description', $data)) {
            $desc = $data['description'];
            $report->setDescription(
                is_string($desc) && trim($desc) !== '' ? trim($desc) : null,
            );
        }

        $delta = $newQty - $oldQty;
        if ($delta !== 0) {
            $this->applyConsumptionDeltaToPackItem($activity, $materialItemId, $delta);
        }

        $this->createHistoryEntry($activity, 'consumption_updated', [
            'issue_id' => $report->getId(),
            'material_item_id' => $materialItemId,
            'quantity' => ['old' => $oldQty, 'new' => $newQty],
        ]);

        $this->entityManager->flush();
        $this->syncConsumptionAccountingIfEligible($activity);

        return new JsonResponse($this->issueReportPhotoService->serializeIssueReport($report));
    }

    /**
     * Verbrauchsmeldung löschen (bucht Verbrauch zurück).
     */
    #[Route('/issues/{issueId}/consumption', name: 'issues_delete_consumption', methods: ['DELETE'])]
    #[IsGranted('ROLE_USER')]
    public function deleteConsumptionIssue(string $activityId, string $issueId): JsonResponse
    {
        $activity = $this->findActivityForUser($activityId);
        if ($activity instanceof JsonResponse) {
            return $activity;
        }

        return $this->packLocks->locked($activity, fn (): JsonResponse => $this->deleteConsumptionIssueLocked($activity, $activityId, $issueId));
    }

    private function deleteConsumptionIssueLocked(Activity $activity, string $activityId, string $issueId): JsonResponse
    {
        $report = $this->entityManager->getRepository(ActivityIssueReport::class)->find($issueId);
        if (!$report || $report->getActivityId() !== $activityId) {
            return new JsonResponse(['error' => 'Meldung nicht gefunden'], 404);
        }

        $currentUser = $this->getUser();
        if (!$currentUser instanceof User) {
            return new JsonResponse(['error' => 'Nicht authentifiziert'], 401);
        }

        $deny = $this->assertCanManageConsumptionReport($currentUser, $activity, $report);
        if ($deny !== null) {
            return $deny;
        }

        $materialItemId = $report->getMaterialItemId();
        $removedQty = $report->getQuantity();

        if ($materialItemId !== null && $materialItemId !== '' && $removedQty > 0) {
            $this->applyConsumptionDeltaToPackItem($activity, $materialItemId, -$removedQty);
        }

        $this->createHistoryEntry($activity, 'consumption_deleted', [
            'issue_id' => $report->getId(),
            'material_item_id' => $materialItemId,
            'quantity' => $removedQty,
        ]);

        $this->entityManager->remove($report);
        $this->entityManager->flush();
        $this->syncConsumptionAccountingIfEligible($activity);

        return new JsonResponse(['message' => 'Verbrauchsmeldung gelöscht']);
    }

    /** Verbrauch-Buchhaltung erst ab Retour (docs/accounting.md). */
    private function syncConsumptionAccountingIfEligible(Activity $activity): void
    {
        if (!in_array($activity->getStatus(), [
            Activity::STATUS_RETURNED,
            Activity::STATUS_STORING,
            Activity::STATUS_COMPLETED,
        ], true)) {
            return;
        }

        $this->packLocks->afterCommit(fn () => $this->activityAccountingCost->syncActivityAccountingFollowUps($activity));
    }

    // ═══════════════════════════════════════════════
    // ÜBERSCHUSS RETOUR (Esswaren / Verbrauch)
    // ═══════════════════════════════════════════════

    /**
     * Überschuss-Meldungen einer Aktivität laden.
     * Query: ?status=open|matched|resolved|dismissed (optional, komma-getrennt)
     */
    #[Route('/surplus-reports', name: 'surplus_reports_list', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function listSurplusReports(string $activityId, Request $request): JsonResponse
    {
        $activity = $this->findActivityForUser($activityId);
        if ($activity instanceof JsonResponse) {
            return $activity;
        }

        $qb = $this->entityManager->getRepository(ActivitySurplusReport::class)
            ->createQueryBuilder('sr')
            ->leftJoin('sr.materialItem', 'mi')
            ->addSelect('mi')
            ->leftJoin('sr.reportedByUser', 'ru')
            ->addSelect('ru')
            ->where('sr.activityId = :activityId')
            ->setParameter('activityId', $activityId)
            ->orderBy('sr.createdAt', 'DESC');

        $statusParam = trim((string) $request->query->get('status', ''));
        if ($statusParam !== '') {
            $statuses = array_values(array_filter(array_map('trim', explode(',', $statusParam))));
            $statuses = array_values(array_intersect($statuses, ActivitySurplusReport::ALL_STATUSES));
            if ($statuses !== []) {
                $qb->andWhere('sr.status IN (:statuses)')->setParameter('statuses', $statuses);
            }
        }

        $result = [];
        foreach ($qb->getQuery()->getResult() as $report) {
            $result[] = $this->serializeSurplusReport($report);
        }

        return new JsonResponse(['reports' => $result]);
    }

    /**
     * Neue Überschuss-Meldung (Freitext-Rest bei Retour).
     * Body: { name_free_text, qty?, kind?, expiry_date?, notes? }
     */
    #[Route('/surplus-reports', name: 'surplus_reports_create', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function createSurplusReport(string $activityId, Request $request): JsonResponse
    {
        $activity = $this->findActivityForUser($activityId);
        if ($activity instanceof JsonResponse) {
            return $activity;
        }

        $user = $this->getUser();
        if (!$user instanceof User) {
            return new JsonResponse(['error' => 'Nicht authentifiziert'], 401);
        }
        if (!$this->activityAccess->canUserReportActivitySurplus($user, $activity)) {
            return new JsonResponse(['error' => 'Keine Berechtigung, Überschuss zu melden'], 403);
        }

        $data = json_decode($request->getContent(), true);
        if (!\is_array($data)) {
            return new JsonResponse(['error' => 'Ungültiger JSON-Body'], 400);
        }

        $name = trim((string) ($data['name_free_text'] ?? ''));
        if ($name === '') {
            return new JsonResponse(['error' => 'name_free_text ist Pflicht'], 400);
        }
        if (mb_strlen($name) > 255) {
            return new JsonResponse(['error' => 'name_free_text max. 255 Zeichen'], 400);
        }

        $qty = max(1, (int) ($data['qty'] ?? 1));
        $kind = (string) ($data['kind'] ?? ActivitySurplusReport::KIND_FOOD);
        if (!\in_array($kind, ActivitySurplusReport::ALL_KINDS, true)) {
            return new JsonResponse(['error' => 'Ungültiger kind. Erlaubt: ' . implode(', ', ActivitySurplusReport::ALL_KINDS)], 400);
        }

        $report = new ActivitySurplusReport();
        $report->setDepartment($activity->getDepartment());
        $report->setActivity($activity);
        $report->setReportedByUser($user);
        $report->setNameFreeText($name);
        $report->setQty($qty);
        $report->setKind($kind);
        $report->setNotes(isset($data['notes']) ? (trim((string) $data['notes']) ?: null) : null);
        $report->setStatus(ActivitySurplusReport::STATUS_OPEN);

        if (!empty($data['expiry_date']) && \is_string($data['expiry_date'])) {
            try {
                $report->setExpiryDate(new \DateTime($data['expiry_date']));
            } catch (\Exception) {
                return new JsonResponse(['error' => 'Ungültiges expiry_date (YYYY-MM-DD)'], 400);
            }
        }

        if (!empty($data['material_item_id']) && \is_string($data['material_item_id'])) {
            $material = $this->entityManager->getRepository(MaterialItem::class)->find($data['material_item_id']);
            if (!$material || $material->getDepartmentId() !== $activity->getDepartmentId()) {
                return new JsonResponse(['error' => 'Material nicht gefunden'], 404);
            }
            $report->setMaterialItem($material);
            $report->setStatus(ActivitySurplusReport::STATUS_MATCHED);
        }

        $this->entityManager->persist($report);
        $this->entityManager->flush();

        return new JsonResponse($this->serializeSurplusReport($report), 201);
    }

    /**
     * Überschuss-Meldung aktualisieren / auflösen.
     * Body: status?, name_free_text?, qty?, kind?, expiry_date?, notes?,
     *       material_item_id?, resolved_batch_id?, inventory_task_id?
     */
    #[Route('/surplus-reports/{reportId}', name: 'surplus_reports_update', methods: ['PATCH'])]
    #[IsGranted('ROLE_USER')]
    public function updateSurplusReport(string $activityId, string $reportId, Request $request): JsonResponse
    {
        $activity = $this->findActivityForUser($activityId);
        if ($activity instanceof JsonResponse) {
            return $activity;
        }

        $user = $this->getUser();
        if (!$user instanceof User) {
            return new JsonResponse(['error' => 'Nicht authentifiziert'], 401);
        }

        $report = $this->entityManager->getRepository(ActivitySurplusReport::class)->find($reportId);
        if (!$report || $report->getActivityId() !== $activityId) {
            return new JsonResponse(['error' => 'Meldung nicht gefunden'], 404);
        }

        $data = json_decode($request->getContent(), true);
        if (!\is_array($data)) {
            return new JsonResponse(['error' => 'Ungültiger JSON-Body'], 400);
        }

        $wantsResolveFields = array_key_exists('material_item_id', $data)
            || array_key_exists('resolved_batch_id', $data)
            || array_key_exists('inventory_task_id', $data)
            || (isset($data['status']) && \in_array($data['status'], [
                ActivitySurplusReport::STATUS_MATCHED,
                ActivitySurplusReport::STATUS_RESOLVED,
            ], true));

        $isReporter = $report->getReportedByUserId() === $user->getId();
        $canResolve = $this->activityAccess->canUserResolveActivitySurplus($user, $activity);
        $canEditOwn = $isReporter
            && $this->activityAccess->canUserReportActivitySurplus($user, $activity)
            && $report->getStatus() === ActivitySurplusReport::STATUS_OPEN;

        if ($wantsResolveFields && !$canResolve) {
            return new JsonResponse(['error' => 'Nur MW/DC können Überschuss auflösen'], 403);
        }
        if (!$canResolve && !$canEditOwn) {
            return new JsonResponse(['error' => 'Keine Berechtigung'], 403);
        }

        if (array_key_exists('name_free_text', $data) && ($canEditOwn || $canResolve)) {
            $name = trim((string) $data['name_free_text']);
            if ($name === '') {
                return new JsonResponse(['error' => 'name_free_text darf nicht leer sein'], 400);
            }
            $report->setNameFreeText($name);
        }
        if (array_key_exists('qty', $data) && ($canEditOwn || $canResolve)) {
            $report->setQty(max(1, (int) $data['qty']));
        }
        if (array_key_exists('kind', $data) && ($canEditOwn || $canResolve)) {
            $kind = (string) $data['kind'];
            if (!\in_array($kind, ActivitySurplusReport::ALL_KINDS, true)) {
                return new JsonResponse(['error' => 'Ungültiger kind'], 400);
            }
            $report->setKind($kind);
        }
        if (array_key_exists('notes', $data) && ($canEditOwn || $canResolve)) {
            $notes = $data['notes'];
            $report->setNotes($notes === null || $notes === '' ? null : trim((string) $notes));
        }
        if (array_key_exists('expiry_date', $data) && ($canEditOwn || $canResolve)) {
            if ($data['expiry_date'] === null || $data['expiry_date'] === '') {
                $report->setExpiryDate(null);
            } else {
                try {
                    $report->setExpiryDate(new \DateTime((string) $data['expiry_date']));
                } catch (\Exception) {
                    return new JsonResponse(['error' => 'Ungültiges expiry_date'], 400);
                }
            }
        }

        if ($canResolve) {
            if (array_key_exists('material_item_id', $data)) {
                if ($data['material_item_id'] === null || $data['material_item_id'] === '') {
                    $report->setMaterialItem(null);
                } else {
                    $material = $this->entityManager->getRepository(MaterialItem::class)->find((string) $data['material_item_id']);
                    if (!$material || $material->getDepartmentId() !== $activity->getDepartmentId()) {
                        return new JsonResponse(['error' => 'Material nicht gefunden'], 404);
                    }
                    $report->setMaterialItem($material);
                    if ($report->getStatus() === ActivitySurplusReport::STATUS_OPEN) {
                        $report->setStatus(ActivitySurplusReport::STATUS_MATCHED);
                    }
                }
            }
            if (array_key_exists('resolved_batch_id', $data)) {
                if ($data['resolved_batch_id'] === null || $data['resolved_batch_id'] === '') {
                    $report->setResolvedBatch(null);
                } else {
                    $batch = $this->entityManager->getRepository(MaterialBatch::class)->find((string) $data['resolved_batch_id']);
                    if (!$batch || $batch->getMaterialItem()?->getDepartmentId() !== $activity->getDepartmentId()) {
                        return new JsonResponse(['error' => 'Charge nicht gefunden'], 404);
                    }
                    $report->setResolvedBatch($batch);
                    if ($report->getMaterialItem() === null) {
                        $report->setMaterialItem($batch->getMaterialItem());
                    }
                    $report->setStatus(ActivitySurplusReport::STATUS_RESOLVED);
                }
            }
            if (array_key_exists('inventory_task_id', $data)) {
                $report->setInventoryTaskId(
                    $data['inventory_task_id'] === null || $data['inventory_task_id'] === ''
                        ? null
                        : (string) $data['inventory_task_id']
                );
            }
        }

        if (array_key_exists('status', $data)) {
            $status = (string) $data['status'];
            if (!\in_array($status, ActivitySurplusReport::ALL_STATUSES, true)) {
                return new JsonResponse(['error' => 'Ungültiger status'], 400);
            }
            if ($status === ActivitySurplusReport::STATUS_DISMISSED && ($canEditOwn || $canResolve)) {
                $report->setStatus(ActivitySurplusReport::STATUS_DISMISSED);
            } elseif ($canResolve) {
                $report->setStatus($status);
            } elseif ($status !== $report->getStatus()) {
                return new JsonResponse(['error' => 'Statuswechsel nicht erlaubt'], 403);
            }
        }

        $report->touch();
        $this->entityManager->flush();

        return new JsonResponse($this->serializeSurplusReport($report));
    }

    /**
     * Offene eigene Überschuss-Meldung löschen (oder MW jede offene).
     */
    #[Route('/surplus-reports/{reportId}', name: 'surplus_reports_delete', methods: ['DELETE'])]
    #[IsGranted('ROLE_USER')]
    public function deleteSurplusReport(string $activityId, string $reportId): JsonResponse
    {
        $activity = $this->findActivityForUser($activityId);
        if ($activity instanceof JsonResponse) {
            return $activity;
        }

        $user = $this->getUser();
        if (!$user instanceof User) {
            return new JsonResponse(['error' => 'Nicht authentifiziert'], 401);
        }

        $report = $this->entityManager->getRepository(ActivitySurplusReport::class)->find($reportId);
        if (!$report || $report->getActivityId() !== $activityId) {
            return new JsonResponse(['error' => 'Meldung nicht gefunden'], 404);
        }

        $canResolve = $this->activityAccess->canUserResolveActivitySurplus($user, $activity);
        $isReporter = $report->getReportedByUserId() === $user->getId();
        if (!$canResolve && !($isReporter && $report->getStatus() === ActivitySurplusReport::STATUS_OPEN)) {
            return new JsonResponse(['error' => 'Keine Berechtigung'], 403);
        }
        if (!$canResolve && $report->getStatus() !== ActivitySurplusReport::STATUS_OPEN) {
            return new JsonResponse(['error' => 'Nur offene Meldungen können gelöscht werden'], 422);
        }

        $this->entityManager->remove($report);
        $this->entityManager->flush();

        return new JsonResponse(['ok' => true]);
    }

    private function serializeSurplusReport(ActivitySurplusReport $report): array
    {
        $mi = $report->getMaterialItem();
        $user = $report->getReportedByUser();
        $batch = $report->getResolvedBatch();

        return [
            'id' => $report->getId(),
            'activity_id' => $report->getActivityId(),
            'department_id' => $report->getDepartmentId(),
            'name_free_text' => $report->getNameFreeText(),
            'qty' => $report->getQty(),
            'kind' => $report->getKind(),
            'expiry_date' => $report->getExpiryDate()?->format('Y-m-d'),
            'material_item_id' => $report->getMaterialItemId(),
            'material_name' => $mi?->getName(),
            'resolved_batch_id' => $report->getResolvedBatchId(),
            'inventory_task_id' => $report->getInventoryTaskId(),
            'status' => $report->getStatus(),
            'notes' => $report->getNotes(),
            'reported_by_user_id' => $report->getReportedByUserId(),
            'reported_by_display_name' => $this->userDisplayName($user),
            'batch_label' => $batch?->getLabel(),
            'created_at' => $report->getCreatedAt()->format('c'),
            'updated_at' => $report->getUpdatedAt()->format('c'),
        ];
    }

    // ═══════════════════════════════════════════════
    // RÜCKGABE
    // ═══════════════════════════════════════════════

    /**
     * Rückgabeliste laden
     */
    #[Route('/return-items', name: 'return_items_list', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function listReturnItems(string $activityId): JsonResponse
    {
        $activity = $this->findActivityForUser($activityId);
        if ($activity instanceof JsonResponse) {
            return $activity;
        }

        $items = $this->entityManager->getRepository(ActivityReturnItem::class)
            ->createQueryBuilder('ri')
            ->leftJoin('ri.materialItem', 'mi')
            ->addSelect('mi')
            ->leftJoin('ri.returnedByUser', 'u')
            ->addSelect('u')
            ->where('ri.activityId = :activityId')
            ->setParameter('activityId', $activityId)
            ->orderBy('mi.name', 'ASC')
            ->getQuery()
            ->getResult();

        $result = [];
        foreach ($items as $item) {
            $result[] = $this->serializeReturnItem($item);
        }

        return new JsonResponse($result);
    }

    /**
     * Rückgabeliste initialisieren (aus der Packliste)
     * Wird beim Übergang zu "returned" aufgerufen
     */
    #[Route('/return-items/init', name: 'return_items_init', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function initReturnItems(string $activityId): JsonResponse
    {
        $activity = $this->findActivityForUser($activityId);
        if ($activity instanceof JsonResponse) {
            return $activity;
        }

        // Nur wenn noch keine Rückgabeliste existiert
        $existingCount = $this->entityManager->getRepository(ActivityReturnItem::class)
            ->count(['activityId' => $activityId]);

        if ($existingCount > 0) {
            return new JsonResponse(['message' => 'Rückgabeliste existiert bereits', 'count' => $existingCount]);
        }

        // Aus den PackItems erzeugen (was gepackt wurde)
        $packItems = $this->entityManager->getRepository(ActivityPackItem::class)
            ->findBy(['activityId' => $activityId]);

        // Issue Reports berücksichtigen (Verluste/Verbrauch)
        $issueReports = $this->entityManager->getRepository(ActivityIssueReport::class)
            ->findBy(['activityId' => $activityId]);

        // Gemeldete Mengen pro Material summieren
        $reportedByMaterial = [];
        foreach ($issueReports as $report) {
            $mid = $report->getMaterialItemId();
            if (!$mid) continue;
            if (!isset($reportedByMaterial[$mid])) {
                $reportedByMaterial[$mid] = ['loss' => 0, 'consumption' => 0, 'damage' => 0];
            }
            match ($report->getType()) {
                'loss' => $reportedByMaterial[$mid]['loss'] += $report->getQuantity(),
                'consumption' => $reportedByMaterial[$mid]['consumption'] += $report->getQuantity(),
                'damage' => $reportedByMaterial[$mid]['damage'] += $report->getQuantity(),
                default => null,
            };
        }

        $user = $this->getUser();
        $count = 0;

        foreach ($packItems as $pi) {
            $returnItem = new ActivityReturnItem();
            $returnItem->setActivity($activity);
            $returnItem->setMaterialItem($pi->getMaterialItem());

            // Erwartete Rückgabemenge = gepackt - gemeldete Verluste/Verbrauch
            $mid = $pi->getMaterialItemId();
            $losses = ($reportedByMaterial[$mid]['loss'] ?? 0) + ($reportedByMaterial[$mid]['consumption'] ?? 0);
            $expectedReturn = max(0, $pi->getQuantityPacked() - $losses);

            // Vorab mit erwarteter Menge befüllen (Materialwart korrigiert ggf.)
            $returnItem->setQuantityReturned($expectedReturn);
            $returnItem->setQuantityMissing($losses);
            $returnItem->setQuantityDamaged($reportedByMaterial[$mid]['damage'] ?? 0);

            if ($user instanceof User) {
                $returnItem->setReturnedByUser($user);
            }

            $this->entityManager->persist($returnItem);
            $count++;
        }

        $this->entityManager->flush();

        return new JsonResponse(['message' => "$count Rückgabe-Positionen erstellt", 'count' => $count], 201);
    }

    /**
     * Einzelne Rückgabe-Position aktualisieren
     */
    #[Route('/return-items/{returnItemId}', name: 'return_items_update', methods: ['PATCH'])]
    #[IsGranted('ROLE_USER')]
    public function updateReturnItem(string $activityId, string $returnItemId, Request $request): JsonResponse
    {
        $activity = $this->findActivityForUser($activityId);
        if ($activity instanceof JsonResponse) {
            return $activity;
        }

        if (!$activity->isReturnEditable()) {
            return new JsonResponse(['error' => 'Rückgabe kann in Status "' . $activity->getStatus() . '" nicht bearbeitet werden'], 422);
        }

        $returnItem = $this->entityManager->getRepository(ActivityReturnItem::class)->find($returnItemId);
        if (!$returnItem || $returnItem->getActivityId() !== $activityId) {
            return new JsonResponse(['error' => 'Rückgabe-Position nicht gefunden'], 404);
        }

        $data = json_decode($request->getContent(), true);

        if (isset($data['quantity_returned'])) {
            $returnItem->setQuantityReturned(max(0, (int)$data['quantity_returned']));
        }
        if (isset($data['quantity_damaged'])) {
            $returnItem->setQuantityDamaged(max(0, (int)$data['quantity_damaged']));
        }
        if (isset($data['quantity_missing'])) {
            $returnItem->setQuantityMissing(max(0, (int)$data['quantity_missing']));
        }
        if (isset($data['condition_in'])) {
            $returnItem->setConditionIn($data['condition_in']);
        }
        if (array_key_exists('notes', $data)) {
            $returnItem->setNotes($data['notes']);
        }

        $returnItem->setReturnedAt(new \DateTime());
        $returnItem->setUpdatedAt(new \DateTime());

        $user = $this->getUser();
        if ($user instanceof User) {
            $returnItem->setReturnedByUser($user);
        }

        // ── Auto-Erstellung Workshop-Ticket bei defekter/beschädigter Rückgabe ──
        $workshopTicket = null;
        $conditionIn = $data['condition_in'] ?? null;
        if ($conditionIn && in_array($conditionIn, ['defekt', 'beschaedigt'])) {
            $workshopTicket = WorkshopController::autoCreateFromReturnItem(
                $this->entityManager,
                $this->logService,
                $returnItem,
                $activity,
                $user instanceof User ? $user : null
            );
        }

        $this->entityManager->flush();

        $response = $this->serializeReturnItem($returnItem);
        if ($workshopTicket) {
            $response['workshop_ticket_id'] = $workshopTicket->getId();
            $response['workshop_ticket_created'] = true;
        }

        return new JsonResponse($response);
    }

    /**
     * Rückgabe-Zusammenfassung
     */
    #[Route('/return-summary', name: 'return_summary', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function returnSummary(string $activityId): JsonResponse
    {
        $activity = $this->findActivityForUser($activityId);
        if ($activity instanceof JsonResponse) {
            return $activity;
        }

        // Packliste
        $packItems = $this->entityManager->getRepository(ActivityPackItem::class)
            ->findBy(['activityId' => $activityId]);

        // Rückgabe
        $returnItems = $this->entityManager->getRepository(ActivityReturnItem::class)
            ->findBy(['activityId' => $activityId]);

        // Issue Reports
        $issueReports = $this->entityManager->getRepository(ActivityIssueReport::class)
            ->findBy(['activityId' => $activityId]);

        $totalPacked = 0;
        $totalReturned = 0;
        $totalDamaged = 0;
        $totalMissing = 0;
        $totalIssues = count($issueReports);
        $unresolvedIssues = 0;

        foreach ($packItems as $pi) {
            $totalPacked += $pi->getQuantityPacked();
        }

        foreach ($returnItems as $ri) {
            $totalReturned += $ri->getQuantityReturned();
            $totalDamaged += $ri->getQuantityDamaged();
            $totalMissing += $ri->getQuantityMissing();
        }

        foreach ($issueReports as $ir) {
            if (!$ir->isResolved()) {
                $unresolvedIssues++;
            }
        }

        return new JsonResponse([
            'total_packed' => $totalPacked,
            'total_returned' => $totalReturned,
            'total_damaged' => $totalDamaged,
            'total_missing' => $totalMissing,
            'total_issues' => $totalIssues,
            'unresolved_issues' => $unresolvedIssues,
            'has_differences' => $totalDamaged > 0 || $totalMissing > 0,
        ]);
    }

    // ═══════════════════════════════════════════════
    // HELPER
    // ═══════════════════════════════════════════════

    /**
     * Verbrauch nur bis zur Summe der Aktivitäts-Positionen (gebuchte Menge), abzüglich bereits gebuchtem Verbrauch.
     *
     * @return null|string Fehlertext oder null wenn ok
     */
    /**
     * Reparatur/Schaden/Verlust: Menge darf ausgegebene (bzw. verbleibende) Menge nicht überschreiten.
     *
     * @return null|string Fehlertext oder null wenn ok
     */
    private function validateIssueQuantityWithinIssued(
        string $activityId,
        string $materialItemId,
        int $requestedQty,
        string $type,
    ): ?string {
        $packItems = $this->entityManager->getRepository(ActivityPackItem::class)->findBy([
            'activityId' => $activityId,
            'materialItemId' => $materialItemId,
        ]);
        $issued = 0;
        foreach ($packItems as $packItem) {
            $issued += $packItem->getQuantityIssued();
        }
        if ($issued < 1) {
            return 'Für dieses Material ist keine Menge ausgegeben.';
        }

        if (in_array($type, [ActivityIssueReport::TYPE_REPAIR, ActivityIssueReport::TYPE_DAMAGE], true)) {
            $alreadyReported = (int) $this->entityManager->createQueryBuilder()
                ->select('COALESCE(SUM(r.quantity), 0)')
                ->from(ActivityIssueReport::class, 'r')
                ->where('r.activityId = :aid')
                ->andWhere('r.materialItemId = :mid')
                ->andWhere('r.type IN (:types)')
                ->setParameter('aid', $activityId)
                ->setParameter('mid', $materialItemId)
                ->setParameter('types', [ActivityIssueReport::TYPE_REPAIR, ActivityIssueReport::TYPE_DAMAGE])
                ->getQuery()
                ->getSingleScalarResult();
            $remaining = max(0, $issued - $alreadyReported);
            if ($requestedQty > $remaining) {
                return sprintf(
                    'Menge darf die noch meldbare Ausgabemenge (%d) nicht überschreiten',
                    $remaining
                );
            }
        } elseif ($requestedQty > $issued) {
            return sprintf('Menge darf die ausgegebene Menge (%d) nicht überschreiten', $issued);
        }

        return null;
    }

    private function validateConsumptionWithinBooked(
        string $activityId,
        string $materialItemId,
        int $requestedQty,
        ?string $excludeIssueId = null,
    ): ?string {
        $booked = (int) $this->entityManager->createQueryBuilder()
            ->select('COALESCE(SUM(ai.quantity), 0)')
            ->from(ActivityItem::class, 'ai')
            ->where('ai.activityId = :aid')
            ->andWhere('ai.materialItemId = :mid')
            ->setParameter('aid', $activityId)
            ->setParameter('mid', $materialItemId)
            ->getQuery()
            ->getSingleScalarResult();

        if ($booked < 1) {
            return 'Für dieses Material ist keine Menge auf der Aktivität gebucht.';
        }

        $consumedQb = $this->entityManager->createQueryBuilder()
            ->select('COALESCE(SUM(r.quantity), 0)')
            ->from(ActivityIssueReport::class, 'r')
            ->where('r.activityId = :aid')
            ->andWhere('r.materialItemId = :mid')
            ->andWhere('r.type = :ctype')
            ->setParameter('aid', $activityId)
            ->setParameter('mid', $materialItemId)
            ->setParameter('ctype', ActivityIssueReport::TYPE_CONSUMPTION);
        if ($excludeIssueId !== null && $excludeIssueId !== '') {
            $consumedQb->andWhere('r.id != :exid')->setParameter('exid', $excludeIssueId);
        }
        $consumed = (int) $consumedQb->getQuery()->getSingleScalarResult();

        $returned = (int) $this->entityManager->createQueryBuilder()
            ->select('COALESCE(SUM(pi.quantityReturned), 0)')
            ->from(ActivityPackItem::class, 'pi')
            ->where('pi.activityId = :aid')
            ->andWhere('pi.materialItemId = :mid')
            ->setParameter('aid', $activityId)
            ->setParameter('mid', $materialItemId)
            ->getQuery()
            ->getSingleScalarResult();

        $remaining = max(0, $booked - $consumed - $returned);
        if ($requestedQty > $remaining) {
            return sprintf(
                'Verbrauch höchstens %d Stk. möglich (%d für diese Aktivität gebucht, %d bereits verbraucht).',
                $remaining,
                $booked,
                $booked - $remaining,
            );
        }

        return null;
    }

    private function assertCanManageConsumptionReport(
        User $user,
        Activity $activity,
        ActivityIssueReport $report,
    ): ?JsonResponse {
        if ($report->getType() !== ActivityIssueReport::TYPE_CONSUMPTION) {
            return new JsonResponse(['error' => 'Nur Verbrauchsmeldungen können bearbeitet werden'], 403);
        }

        if ($activity->getStatus() === Activity::STATUS_COMPLETED) {
            return new JsonResponse(['error' => 'Aktivität ist abgeschlossen'], 422);
        }

        if (
            !$activity->canReportIssues()
            && !$this->activityAccess->canUserAddMaterialBeforePacking($user, $activity)
        ) {
            return new JsonResponse(['error' => 'Keine Berechtigung für Verbrauchsmeldungen'], 403);
        }

        return null;
    }

    /** Mehr Verbrauch → weniger erwartete Retour (quantityIssued). */
    private function applyConsumptionDeltaToPackItem(
        Activity $activity,
        string $materialItemId,
        int $consumptionDelta,
    ): void {
        if ($consumptionDelta === 0) {
            return;
        }

        $packItem = $this->entityManager->getRepository(ActivityPackItem::class)->findOneBy([
            'activityId' => $activity->getId(),
            'materialItemId' => $materialItemId,
        ]);
        if (!$packItem instanceof ActivityPackItem) {
            return;
        }

        $newIssued = max(0, $packItem->getQuantityIssued() - $consumptionDelta);
        $packItem->setQuantityIssued($newIssued);
        if ($packItem->getQuantityReturned() > $newIssued) {
            $packItem->setQuantityReturned($newIssued);
        }
        $packItem->setUpdatedAt(new \DateTime());
    }

    private function findActivityForUser(string $id): Activity|JsonResponse
    {
        $activity = $this->entityManager->getRepository(Activity::class)->find($id);
        if (!$activity || $activity->isDeleted()) {
            return new JsonResponse(['error' => 'Aktivität nicht gefunden'], 404);
        }

        $currentUser = $this->getUser();
        if (!$currentUser instanceof User) {
            return new JsonResponse(['error' => 'Nicht authentifiziert'], 401);
        }

        if (!$this->activityAccess->canUserViewActivity($currentUser, $activity)) {
            return new JsonResponse(['error' => 'Keine Berechtigung fuer diese Aktivitaet'], 403);
        }

        return $activity;
    }

    private function requireUser(): User
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }

        return $user;
    }

    private function serializePackItem(
        ActivityPackItem $item,
        ?string $storageRackName = null,
        ?string $storageSlotName = null,
        ?string $storageAddressName = null,
    ): array {
        $mi = $item->getMaterialItem();
        if ($mi === null) {
            throw new \RuntimeException('Pack-Position ohne Material-Stammdaten');
        }
        $user = $item->getPackedByUser();
        $cat = $mi->getCategory();

        $rackDisplay = $storageRackName;
        if ($rackDisplay === null || trim((string) $rackDisplay) === '') {
            $loc = $mi->getLocation();
            $rackDisplay = ($loc !== null && trim($loc) !== '') ? trim($loc) : null;
        }

        $linkCb = $mi->getLinkedContainerBatch();
        $linkedContainerLabel = \App\Service\LinkedContainerDisplay::labelFromBatch($linkCb);

        return [
            'id' => $item->getId(),
            'activity_id' => $item->getActivityId(),
            'material_item_id' => $item->getMaterialItemId(),
            'material_name' => $mi->getName(),
            'material_type' => $mi->getMaterialType(),
            'tracking_type' => $mi->getTrackingType(),
            'linked_container_label' => $linkedContainerLabel,
            'linked_container_batch_id' => $linkCb?->getId(),
            'category_name' => $cat ? $cat->getName() : null,
            'category_id' => $cat ? $cat->getId() : null,
            'pack_size' => $mi->getPackSize(),
            'pack_unit' => $mi->getPackUnit(),
            'quantity_ordered' => $item->getQuantityOrdered(),
            'quantity_packed' => $item->getQuantityPacked(),
            'quantity_transport_to' => $item->getQuantityTransportTo(),
            'quantity_issued' => $item->getQuantityIssued(),
            'quantity_transport_back' => $item->getQuantityTransportBack(),
            'quantity_returned' => $item->getQuantityReturned(),
            'quantity_stored' => $item->getQuantityStored(),
            'quantity_wet' => $item->getQuantityWet(),
            'wet_hung' => $item->getWetHung(),
            'wet_drying_storage_address_id' => $item->getWetDryingStorageAddressId(),
            'wet_drying_rack_id' => $item->getWetDryingRackId(),
            'wet_drying_slot_id' => $item->getWetDryingSlotId(),
            'wet_drying_location_label' => $item->getWetDryingLocationLabel(),
            'wet_workshop_ticket_id' => $item->getWetWorkshopTicketId(),
            'condition_out' => $item->getConditionOut(),
            'batch_numbers' => $item->getBatchNumbers(),
            'notes' => $item->getNotes(),
            'is_fully_packed' => $item->isFullyPacked(),
            'is_fully_issued' => $item->isFullyIssued(),
            'is_fully_returned' => $item->isFullyReturned(),
            'is_fully_stored' => $item->isFullyStored(),
            'store_difference' => $item->getStoreDifference(),
            'pack_difference' => $item->getPackDifference(),
            'issue_difference' => $item->getIssueDifference(),
            'return_difference' => $item->getReturnDifference(),
            'packed_by' => $user ? $user->getId() : null,
            'packed_at' => $item->getPackedAt()?->format('c'),
            'is_consumable' => $mi->countsAsConsumableForActivity(),
            'is_js_material' => $mi->getIsJsMaterial(),
            'external_source' => $mi->getExternalSource(),
            'storage_rack_name' => $rackDisplay,
            'storage_slot_name' => $storageSlotName,
            'storage_address_name' => $storageAddressName,
        ];
    }

    /**
     * @return array{rack: ?string, slot: ?string, address: ?string}
     */
    private function storageDisplayForPackItem(ActivityPackItem $packItem): array
    {
        $mid = $packItem->getMaterialItemId();
        $map = $this->loadPrimaryStorageRackSlotByMaterialIds([$mid]);
        $rs = $map[$mid] ?? ['rack_name' => null, 'slot_name' => null];
        $mi = $packItem->getMaterialItem();
        $storAddr = $mi->getStorageAddress();

        return [
            'rack' => $rs['rack_name'] ?? null,
            'slot' => $rs['slot_name'] ?? null,
            'address' => $storAddr ? $storAddr->getName() : null,
        ];
    }

    /**
     * Primärer Lagerplatz (Gestell/Fach) pro Material — gleiche Logik wie früher ActivityController::listItems.
     *
     * @param list<string> $materialIds
     *
     * @return array<string, array{rack_name: ?string, slot_name: ?string}>
     */
    private function loadPrimaryStorageRackSlotByMaterialIds(array $materialIds): array
    {
        $materialIds = array_values(array_unique(array_filter($materialIds)));
        if ($materialIds === []) {
            return [];
        }

        $conn = $this->entityManager->getConnection();
        $placeholders = implode(',', array_fill(0, count($materialIds), '?'));
        $out = [];

        $sql1 = "SELECT mb.material_item_id, r.name AS rack_name, s.name AS slot_name
FROM material_batch mb
LEFT JOIN storage_rack r ON r.id = mb.rack_id
LEFT JOIN storage_slot s ON s.id = mb.slot_id
WHERE mb.status = 'active'
AND mb.material_item_id IN ($placeholders)
AND (mb.rack_id IS NOT NULL OR mb.slot_id IS NOT NULL)
ORDER BY mb.material_item_id ASC, mb.id ASC";
        foreach ($conn->executeQuery($sql1, $materialIds)->fetchAllAssociative() as $row) {
            $mid = $row['material_item_id'];
            if (!isset($out[$mid])) {
                $out[$mid] = [
                    'rack_name' => $row['rack_name'],
                    'slot_name' => $row['slot_name'],
                ];
            }
        }

        $missing = array_values(array_diff($materialIds, array_keys($out)));
        if ($missing === []) {
            return $out;
        }

        $ph2 = implode(',', array_fill(0, count($missing), '?'));
        $sql2 = "SELECT DISTINCT ON (mb.material_item_id)
  mb.material_item_id,
  r.name AS rack_name,
  s.name AS slot_name
FROM material_batch mb
INNER JOIN batch_storage_allocation a ON a.batch_id = mb.id
LEFT JOIN material_batch cb ON cb.id = a.container_batch_id
LEFT JOIN LATERAL (
    SELECT alloc.rack_id AS eff_rack_id, alloc.slot_id AS eff_slot_id
    FROM batch_storage_allocation alloc
    WHERE alloc.batch_id = cb.id
      AND alloc.container_batch_id IS NULL
      AND (alloc.rack_id IS NOT NULL OR alloc.slot_id IS NOT NULL)
    ORDER BY alloc.qty DESC
    LIMIT 1
) cb_loc ON a.container_batch_id IS NOT NULL
LEFT JOIN storage_rack r ON r.id = COALESCE(cb_loc.eff_rack_id, cb.rack_id, a.rack_id)
LEFT JOIN storage_slot s ON s.id = COALESCE(cb_loc.eff_slot_id, cb.slot_id, a.slot_id)
WHERE mb.status = 'active'
AND mb.material_item_id IN ($ph2)
AND (COALESCE(cb_loc.eff_rack_id, cb.rack_id, a.rack_id) IS NOT NULL OR COALESCE(cb_loc.eff_slot_id, cb.slot_id, a.slot_id) IS NOT NULL)
ORDER BY mb.material_item_id ASC, mb.id ASC";

        foreach ($conn->executeQuery($sql2, $missing)->fetchAllAssociative() as $row) {
            $mid = $row['material_item_id'];
            if (!isset($out[$mid])) {
                $out[$mid] = [
                    'rack_name' => $row['rack_name'],
                    'slot_name' => $row['slot_name'],
                ];
            }
        }

        $missing = array_values(array_diff($materialIds, array_keys($out)));
        if ($missing === []) {
            return $out;
        }

        // Phys.-Kombi: Lagerplatz oft über verknüpfte Referenz-Kiste (linked_container_batch_id).
        $ph3 = implode(',', array_fill(0, count($missing), '?'));
        $sql3 = "SELECT mi.id AS material_item_id,
  r.name AS rack_name,
  s.name AS slot_name
FROM material_item mi
INNER JOIN material_batch cb ON cb.id = mi.linked_container_batch_id AND cb.status = 'active'
LEFT JOIN LATERAL (
    SELECT alloc.rack_id AS eff_rack_id, alloc.slot_id AS eff_slot_id
    FROM batch_storage_allocation alloc
    WHERE alloc.batch_id = cb.id
      AND alloc.container_batch_id IS NULL
      AND (alloc.rack_id IS NOT NULL OR alloc.slot_id IS NOT NULL)
    ORDER BY alloc.qty DESC
    LIMIT 1
) cb_loc ON true
LEFT JOIN storage_rack r ON r.id = COALESCE(cb_loc.eff_rack_id, cb.rack_id)
LEFT JOIN storage_slot s ON s.id = COALESCE(cb_loc.eff_slot_id, cb.slot_id)
WHERE mi.id IN ($ph3)
AND mi.linked_container_batch_id IS NOT NULL
AND (r.id IS NOT NULL OR s.id IS NOT NULL)";

        foreach ($conn->executeQuery($sql3, $missing)->fetchAllAssociative() as $row) {
            $mid = $row['material_item_id'];
            if (!isset($out[$mid])) {
                $out[$mid] = [
                    'rack_name' => $row['rack_name'],
                    'slot_name' => $row['slot_name'],
                ];
            }
        }

        return $out;
    }

    private function serializeReturnItem(ActivityReturnItem $item): array
    {
        $mi = $item->getMaterialItem();
        $user = $item->getReturnedByUser();

        // Pack-Info laden für Vergleich
        $packItem = $this->entityManager->getRepository(ActivityPackItem::class)
            ->findOneBy([
                'activityId' => $item->getActivityId(),
                'materialItemId' => $item->getMaterialItemId(),
            ]);

        return [
            'id' => $item->getId(),
            'activity_id' => $item->getActivityId(),
            'material_item_id' => $item->getMaterialItemId(),
            'material_name' => $mi->getName(),
            'quantity_packed' => $packItem?->getQuantityPacked() ?? 0,
            'quantity_returned' => $item->getQuantityReturned(),
            'quantity_damaged' => $item->getQuantityDamaged(),
            'quantity_missing' => $item->getQuantityMissing(),
            'quantity_ok' => $item->getQuantityOk(),
            'condition_in' => $item->getConditionIn(),
            'notes' => $item->getNotes(),
            'has_differences' => $item->hasDifferences(),
            'returned_by' => $user?->getId(),
            'returned_at' => $item->getReturnedAt()?->format('c'),
            'is_js_material' => $mi->getIsJsMaterial(),
            'external_source' => $mi->getExternalSource(),
        ];
    }

    private function maxForwardAllowedForPackItem(
        Activity $activity,
        ActivityPackItem $packItem,
        string $stage,
        string $profile,
    ): int {
        $consumed = 0;
        if ($stage === PackPipelineService::STAGE_STORED) {
            $material = $packItem->getMaterialItem();
            if ($material !== null && $material->getIsConsumable()) {
                $consumed = $this->consumedQtyForMaterial($activity->getId(), $material->getId());
            }
        }

        return $this->packPipeline->maxForwardQty($packItem, $stage, $profile, $consumed);
    }

    private function consumedQtyForMaterial(string $activityId, string $materialItemId): int
    {
        return (int) $this->entityManager->createQueryBuilder()
            ->select('COALESCE(SUM(ir.quantity), 0)')
            ->from(ActivityIssueReport::class, 'ir')
            ->where('ir.activityId = :aid')
            ->andWhere('ir.materialItemId = :mid')
            ->andWhere('ir.type = :t')
            ->setParameter('aid', $activityId)
            ->setParameter('mid', $materialItemId)
            ->setParameter('t', ActivityIssueReport::TYPE_CONSUMPTION)
            ->getQuery()
            ->getSingleScalarResult();
    }

    private function createHistoryEntry(Activity $activity, string $action, array $changes = [], ?string $note = null): void
    {
        $this->logService->activity($activity, 'activity.' . $action, $changes, $note);
    }

    private function userDisplayName(?User $user): ?string
    {
        if ($user === null) {
            return null;
        }
        $profile = $user->getProfile();
        if ($profile === null) {
            return null;
        }
        $name = trim($profile->getFirstName() . ' ' . $profile->getLastName());
        if ($name !== '') {
            return $name;
        }
        $nick = trim((string) ($profile->getNickname() ?? ''));

        return $nick !== '' ? $nick : null;
    }
}
