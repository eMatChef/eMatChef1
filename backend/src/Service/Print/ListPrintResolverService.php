<?php

declare(strict_types=1);

namespace App\Service\Print;

use App\Entity\Activity;
use App\Entity\User;
use App\Entity\WorkshopTicket;
use App\Service\Public\PublicCodeService;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Löst Listen-Auswahl in druckbare Einträge auf (Etikette / Blatt-Rechte je Zeile).
 */
final class ListPrintResolverService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private MaterialQrExportCollector $materialQrExportCollector,
        private PublicCodeService $publicCodeService,
        private PrintLabelPermissionService $printPermissions,
    ) {
    }

    /**
     * @param list<string> $ids
     *
     * @return list<array{
     *     source_id: string,
     *     entity_type: string,
     *     entity_id: string,
     *     label: string,
     *     public_code: ?string,
     *     public_url: string,
     *     can_label: bool,
     *     can_sheet: bool,
     *     entity?: string
     * }>
     */
    public function resolve(string $departmentId, string $source, array $ids, ?User $user): array
    {
        $source = strtolower(trim($source));
        $clean = [];
        foreach ($ids as $id) {
            $v = trim((string) $id);
            if ($v !== '') {
                $clean[$v] = true;
            }
        }
        if ($clean === []) {
            return [];
        }

        return match ($source) {
            'material' => $this->resolveMaterials($departmentId, array_keys($clean), $user),
            'activity' => $this->resolveActivities($departmentId, array_keys($clean), $user),
            'workshop' => $this->resolveWorkshop($departmentId, array_keys($clean), $user),
            default => [],
        };
    }

    /**
     * @param list<string> $materialIds
     *
     * @return list<array<string, mixed>>
     */
    private function resolveMaterials(string $departmentId, array $materialIds, ?User $user): array
    {
        if (!$this->printPermissions->canManageMaterialLabels($user, $departmentId)) {
            return [];
        }
        $actorId = $user instanceof User ? $user->getId() : null;
        $rows = $this->materialQrExportCollector->collectPrimaryListRowsForMaterialIds(
            $departmentId,
            $materialIds,
            $actorId,
            true,
        );
        /** @var list<array<string, mixed>> $mapped */
        $mapped = [];
        /** @var array<string, MaterialQrExportRow> $byBatch */
        $byBatch = [];
        foreach ($rows as $row) {
            if ($row->batchId !== '') {
                $byBatch[$row->batchId] = $row;
            }
        }
        /** @var \App\Entity\MaterialItem[] $materials */
        $materials = $this->entityManager->getRepository(\App\Entity\MaterialItem::class)
            ->createQueryBuilder('m')
            ->leftJoin('m.batches', 'b')->addSelect('b')
            ->leftJoin('m.linkedContainerBatch', 'lb')->addSelect('lb')
            ->where('m.id IN (:ids)')
            ->setParameter('ids', $materialIds)
            ->getQuery()
            ->getResult();
        foreach ($materials as $material) {
            $batchId = null;
            if ($material->getMaterialType() === 'physical_combo' && $material->getLinkedContainerBatchId()) {
                $batchId = (string) $material->getLinkedContainerBatchId();
            } else {
                foreach ($material->getBatches() as $batch) {
                    if ($batch->getStatus() === 'active') {
                        $batchId = (string) $batch->getId();
                        break;
                    }
                }
            }
            if ($batchId === null || !isset($byBatch[$batchId])) {
                continue;
            }
            $row = $byBatch[$batchId];
            $label = trim($row->materialName . ($row->lineLabel !== '' ? ' · ' . $row->lineLabel : ''));
            $entity = ($material->getMaterialType() === 'physical_combo' || $material->getIsContainer()) ? 'crate' : null;
            $mapped[] = [
                'source_id' => (string) $material->getId(),
                'entity_type' => 'batch',
                'entity_id' => $batchId,
                'label' => $label,
                'public_code' => $row->publicCode !== '' ? $row->publicCode : null,
                'public_url' => $row->publicUrl,
                'can_label' => true,
                'can_sheet' => false,
                'entity' => $entity,
            ];
        }

        return $mapped;
    }

    /**
     * @param list<string> $activityIds
     *
     * @return list<array<string, mixed>>
     */
    private function resolveActivities(string $departmentId, array $activityIds, ?User $user): array
    {
        if (!$user instanceof User) {
            return [];
        }
        /** @var Activity[] $activities */
        $activities = $this->entityManager->getRepository(Activity::class)
            ->createQueryBuilder('a')
            ->where('a.departmentId = :departmentId')
            ->andWhere('a.id IN (:ids)')
            ->andWhere('a.deletedAt IS NULL')
            ->setParameter('departmentId', $departmentId)
            ->setParameter('ids', $activityIds)
            ->getQuery()
            ->getResult();

        foreach ($activities as $activity) {
            if ($this->printPermissions->canPrintActivityLabel($user, $activity)) {
                $this->publicCodeService->ensureActivityPublicCode($activity, $user->getId());
            }
        }
        $this->entityManager->flush();

        $out = [];

        foreach ($activities as $activity) {
            $canLabel = $this->printPermissions->canPrintActivityLabel($user, $activity);
            $canSheet = $this->printPermissions->canViewActivitySheet($user, $activity);
            if (!$canLabel && !$canSheet) {
                continue;
            }
            $entry = $this->publicCodeService->getActiveActivityPublicCode((string) $activity->getId());
            $code = $entry?->getPublicCode();
            $url = $code ? $this->publicCodeService->buildQrUrl($code) : null;
            $out[] = [
                'source_id' => (string) $activity->getId(),
                'entity_type' => 'activity',
                'entity_id' => (string) $activity->getId(),
                'label' => $activity->getName(),
                'public_code' => $code,
                'public_url' => $url ?? '',
                'can_label' => $canLabel && $url !== null && $url !== '',
                'can_sheet' => $canSheet,
            ];
        }

        return $out;
    }

    /**
     * @param list<string> $ticketIds
     *
     * @return list<array<string, mixed>>
     */
    private function resolveWorkshop(string $departmentId, array $ticketIds, ?User $user): array
    {
        if (!$user instanceof User) {
            return [];
        }
        /** @var WorkshopTicket[] $tickets */
        $tickets = $this->entityManager->getRepository(WorkshopTicket::class)
            ->createQueryBuilder('t')
            ->where('t.departmentId = :departmentId')
            ->andWhere('t.id IN (:ids)')
            ->setParameter('departmentId', $departmentId)
            ->setParameter('ids', $ticketIds)
            ->getQuery()
            ->getResult();

        foreach ($tickets as $ticket) {
            if ($this->printPermissions->canManageWorkshopLabels($user, $ticket)) {
                $this->publicCodeService->ensureWorkshopPublicCode($ticket, $user->getId());
            }
        }
        $this->entityManager->flush();

        $out = [];
        foreach ($tickets as $ticket) {
            $canLabel = $this->printPermissions->canManageWorkshopLabels($user, $ticket);
            $canSheet = $this->printPermissions->canViewWorkshopSheet($user, $ticket);
            if (!$canLabel && !$canSheet) {
                continue;
            }
            $entry = $this->publicCodeService->getActiveWorkshopPublicCode((string) $ticket->getId());
            $code = $entry?->getPublicCode();
            $url = $code ? $this->publicCodeService->buildQrUrl($code) : null;
            $out[] = [
                'source_id' => (string) $ticket->getId(),
                'entity_type' => 'workshop',
                'entity_id' => (string) $ticket->getId(),
                'label' => $ticket->getTitle(),
                'public_code' => $code,
                'public_url' => $url ?? '',
                'can_label' => $canLabel && $url !== null && $url !== '',
                'can_sheet' => $canSheet,
            ];
        }

        return $out;
    }
}
