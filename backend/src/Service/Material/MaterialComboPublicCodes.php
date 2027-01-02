<?php

declare(strict_types=1);

namespace App\Service\Material;

use App\Entity\MaterialBatch;
use App\Entity\MaterialItem;
use App\Service\Public\PublicCodeService;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Public-Codes (Etiketten) für Komponenten und Referenz-Kiste einer Kombi.
 */
final class MaterialComboPublicCodes
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private PublicCodeService $publicCodeService,
    ) {
    }

    /**
     * @param array<string, MaterialItem> $componentMaterials
     * @param array<string, MaterialBatch> $componentBatches
     */
    public function ensureForComponents(
        array $componentMaterials,
        array $componentBatches,
        ?string $actorUserId,
    ): void {
        foreach ($componentMaterials as $mat) {
            $this->publicCodeService->ensureMaterialPublicCode($mat, $actorUserId);
        }
        foreach ($componentBatches as $batch) {
            $mat = $batch->getMaterialItem();
            if ($mat === null || $this->shouldSkipBatch($mat, $batch)) {
                continue;
            }
            $this->publicCodeService->ensureBatchPublicCode($batch, $actorUserId);
        }
    }

    /**
     * @param array<string, MaterialBatch> $componentBatchesForPublicCode
     */
    public function collectBatchesInContainer(
        MaterialBatch $containerBatch,
        MaterialItem $componentMaterial,
        array &$componentBatchesForPublicCode,
    ): void {
        foreach ($this->findComponentBatchEntitiesInContainer($containerBatch->getId(), $componentMaterial->getId()) as $batch) {
            $componentBatchesForPublicCode[$batch->getId()] = $batch;
        }
    }

    /**
     * @return MaterialBatch[]
     */
    private function findComponentBatchEntitiesInContainer(string $containerBatchId, string $componentMaterialId): array
    {
        $conn = $this->entityManager->getConnection();
        $sql = "
            SELECT DISTINCT b.id
            FROM batch_storage_allocation a
            INNER JOIN material_batch b ON a.batch_id = b.id
            WHERE a.container_batch_id = :containerId
              AND b.material_item_id = :materialId
              AND b.status = 'active'
        ";
        $ids = $conn->executeQuery($sql, [
            'containerId' => $containerBatchId,
            'materialId' => $componentMaterialId,
        ])->fetchFirstColumn();

        $repo = $this->entityManager->getRepository(MaterialBatch::class);
        $result = [];
        foreach ($ids as $id) {
            $batch = $repo->find($id);
            if ($batch !== null) {
                $result[] = $batch;
            }
        }

        return $result;
    }

    /**
     * Referenz-Sack/Kiste einer physischen Kombi: Material- + Batch-Public-Code (Etikett am Regal).
     */
    public function ensureForLinkedContainer(MaterialBatch $linkedBatch, ?string $actorUserId): void
    {
        $sackMaterial = $linkedBatch->getMaterialItem();
        if ($sackMaterial === null) {
            throw new \RuntimeException('Referenz-Sack/Kiste: Material nicht gefunden');
        }
        $this->publicCodeService->ensureMaterialPublicCode($sackMaterial, $actorUserId);
        if (!$this->shouldSkipBatch($sackMaterial, $linkedBatch)) {
            $this->publicCodeService->ensureBatchPublicCode($linkedBatch, $actorUserId);
        }
    }

    public function shouldSkipBatch(MaterialItem $material, MaterialBatch $batch): bool
    {
        return $material->getTrackingType() === 'serialized'
            && trim((string) $batch->getSerialNumber()) === '';
    }
}
