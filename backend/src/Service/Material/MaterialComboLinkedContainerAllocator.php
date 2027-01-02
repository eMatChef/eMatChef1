<?php

declare(strict_types=1);

namespace App\Service\Material;

use App\Entity\BatchStorageAllocation;
use App\Entity\MaterialBatch;
use App\Entity\MaterialItem;
use App\Entity\StorageRack;
use App\Entity\StorageSlot;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Bucht Komponenten-Bestand in die verknüpfte Referenz-Kiste einer physischen Kombi (und zurück).
 */
final class MaterialComboLinkedContainerAllocator
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private MaterialStockService $stock,
    ) {
    }

    public function allocateBatchQtyToContainer(
        MaterialBatch $batch,
        MaterialBatch $containerBatch,
        int $qty,
        string $departmentId,
    ): void {
        if ($qty <= 0) {
            return;
        }
        $allocation = new BatchStorageAllocation();
        $allocation->setBatch($batch);
        $allocation->setContainerBatch($containerBatch);
        $allocation->setQty($qty);
        $allocation->setDepartmentId($departmentId);
        $batch->addAllocation($allocation);
        $this->entityManager->persist($allocation);
    }

    /**
     * @return string|null Erste bewegte batch_id (für optionale Charge-Zuweisung)
     */
    public function allocateComponentStockToLinkedContainer(
        MaterialItem $componentMaterial,
        MaterialBatch $containerBatch,
        int $qtyNeeded,
        string $departmentId,
    ): ?string {
        if ($qtyNeeded <= 0) {
            return null;
        }
        if ($containerBatch->getRackId() === null) {
            throw new \RuntimeException('Die verknüpfte Kiste hat keinen Lagerplatz – zuerst Kiste einlagern');
        }

        $this->stock->lockItems([$componentMaterial->getId()]);
        $containerId = $containerBatch->getId();
        $alreadyInContainer = $this->getQtyInContainer($componentMaterial->getId(), $containerId);
        $remaining = max(0, $qtyNeeded - $alreadyInContainer);
        if ($remaining === 0) {
            return null;
        }

        $firstBatchId = null;

        $batches = $this->entityManager->getRepository(MaterialBatch::class)
            ->createQueryBuilder('b')
            ->where('b.materialItemId = :materialId')
            ->andWhere('b.status = :status')
            ->andWhere('b.qty > 0')
            ->setParameter('materialId', $componentMaterial->getId())
            ->setParameter('status', 'active')
            ->orderBy('b.acquiredOn', 'ASC')
            ->addOrderBy('b.id', 'ASC')
            ->getQuery()
            ->getResult();

        foreach ($batches as $batch) {
            if ($remaining <= 0) {
                break;
            }
            $moved = $this->moveLooseStockFromBatchToContainer($batch, $containerBatch, $remaining, $departmentId);
            if ($moved > 0 && $firstBatchId === null) {
                $firstBatchId = $batch->getId();
            }
            $remaining -= $moved;
        }

        if ($remaining > 0) {
            $remaining -= $this->moveStockFromOtherContainersToContainer(
                $componentMaterial,
                $containerBatch,
                $remaining,
                $departmentId,
            );
        }

        if ($remaining > 0) {
            $bookedNow = $qtyNeeded - $alreadyInContainer - $remaining;
            throw new \RuntimeException(
                'Es konnten nur ' . $bookedNow . ' von ' . $qtyNeeded . ' Stk. in die verknüpfte Kiste gebucht werden'
                . ($alreadyInContainer > 0 ? ' (' . $alreadyInContainer . ' lagen bereits in der Kiste)' : '')
                . '. Fehlend: ' . $remaining . ' Stk. – Bestand zuerst ins Lager buchen oder aus anderem Fach/Kiste verschieben.'
            );
        }

        return $firstBatchId;
    }

    public function deallocateComponentStockFromLinkedContainer(
        MaterialItem $componentMaterial,
        MaterialBatch $sourceContainerBatch,
        int $qtyLimit,
        string $departmentId,
        ?string $toContainerBatchId,
        ?string $toRackId,
        ?string $toSlotId,
    ): void {
        if ($qtyLimit <= 0) {
            return;
        }

        $this->stock->lockItems([$componentMaterial->getId()]);
        $containerId = $sourceContainerBatch->getId();
        $remaining = $qtyLimit;
        $material = $componentMaterial;

        $toContainerBatch = null;
        $toRack = null;
        $toSlot = null;

        if ($toContainerBatchId !== null) {
            $toContainerBatch = $this->entityManager->getRepository(MaterialBatch::class)->find($toContainerBatchId);
            if (!$toContainerBatch || !$toContainerBatch->getMaterialItem() || $toContainerBatch->getMaterialItem()->getDepartmentId() !== $departmentId) {
                throw new \RuntimeException('Ziel-Kiste ungültig oder gehört nicht zum Material-Department');
            }
            if ($toContainerBatch->getRackId() === null) {
                throw new \RuntimeException('Ziel-Kiste hat keinen Lagerplatz');
            }
        } else {
            if ($toRackId === null || $toRackId === '') {
                throw new \RuntimeException('Ziel-Regal ist erforderlich');
            }
            $toRack = $this->entityManager->getRepository(StorageRack::class)->find($toRackId);
            if (!$toRack || $toRack->getDepartmentId() !== $departmentId) {
                throw new \RuntimeException('Ziel-Gestell ungültig oder gehört nicht zum Material-Department');
            }
            if ($toSlotId !== null && $toSlotId !== '') {
                $toSlot = $this->entityManager->getRepository(StorageSlot::class)->find($toSlotId);
                if (!$toSlot || $toSlot->getRackId() !== $toRackId) {
                    throw new \RuntimeException('Ziel-Platz ungültig oder gehört nicht zum Gestell');
                }
            }
        }

        $batches = $this->entityManager->getRepository(MaterialBatch::class)
            ->createQueryBuilder('b')
            ->where('b.materialItemId = :materialId')
            ->andWhere('b.status = :status')
            ->andWhere('b.qty > 0')
            ->setParameter('materialId', $componentMaterial->getId())
            ->setParameter('status', 'active')
            ->orderBy('b.acquiredOn', 'ASC')
            ->addOrderBy('b.id', 'ASC')
            ->getQuery()
            ->getResult();

        foreach ($batches as $batch) {
            if ($remaining <= 0) {
                break;
            }
            foreach ($batch->getAllocations() as $fromAlloc) {
                if ($remaining <= 0) {
                    break;
                }
                if ($fromAlloc->getContainerBatchId() !== $containerId) {
                    continue;
                }
                $take = min($fromAlloc->getQty(), $remaining);
                if ($toContainerBatch !== null) {
                    $this->transferAllocationQtyToContainer($fromAlloc, $toContainerBatch, $take, $material, $batch);
                } else {
                    $this->transferAllocationQtyFromContainerToRack($fromAlloc, $toRack, $toSlot, $take, $material, $batch);
                }
                $remaining -= $take;
            }
        }
    }

    public function getQtyInContainer(string $materialItemId, string $containerBatchId): int
    {
        $conn = $this->entityManager->getConnection();
        $sql = "
            SELECT COALESCE(SUM(a.qty), 0) AS qty
            FROM batch_storage_allocation a
            INNER JOIN material_batch b ON a.batch_id = b.id
            WHERE b.material_item_id = :materialId
              AND b.status = 'active'
              AND a.container_batch_id = :containerId
        ";

        return (int) $conn->executeQuery($sql, [
            'materialId' => $materialItemId,
            'containerId' => $containerBatchId,
        ])->fetchOne();
    }

    private function moveStockFromOtherContainersToContainer(
        MaterialItem $componentMaterial,
        MaterialBatch $containerBatch,
        int $maxQty,
        string $departmentId,
    ): int {
        if ($maxQty <= 0) {
            return 0;
        }

        $targetId = $containerBatch->getId();
        $moved = 0;
        $material = $componentMaterial;

        $batches = $this->entityManager->getRepository(MaterialBatch::class)
            ->createQueryBuilder('b')
            ->where('b.materialItemId = :materialId')
            ->andWhere('b.status = :status')
            ->andWhere('b.qty > 0')
            ->setParameter('materialId', $componentMaterial->getId())
            ->setParameter('status', 'active')
            ->orderBy('b.acquiredOn', 'ASC')
            ->addOrderBy('b.id', 'ASC')
            ->getQuery()
            ->getResult();

        foreach ($batches as $batch) {
            if ($moved >= $maxQty) {
                break;
            }
            foreach ($batch->getAllocations() as $fromAlloc) {
                if ($moved >= $maxQty) {
                    break;
                }
                $sourceContainerId = $fromAlloc->getContainerBatchId();
                if (!$sourceContainerId || $sourceContainerId === $targetId) {
                    continue;
                }
                $take = min($fromAlloc->getQty(), $maxQty - $moved);
                $this->transferAllocationQtyToContainer($fromAlloc, $containerBatch, $take, $material, $batch);
                $moved += $take;
            }
        }

        return $moved;
    }

    private function moveLooseStockFromBatchToContainer(
        MaterialBatch $batch,
        MaterialBatch $containerBatch,
        int $maxQty,
        string $departmentId,
    ): int {
        if ($maxQty <= 0 || $batch->getStatus() !== 'active') {
            return 0;
        }

        $moved = 0;
        $material = $batch->getMaterialItem();
        $allocations = $batch->getAllocations();

        if ($allocations->count() > 0) {
            foreach ($allocations as $fromAlloc) {
                if ($moved >= $maxQty) {
                    break;
                }
                if ($fromAlloc->getContainerBatchId() !== null) {
                    continue;
                }
                $take = min($fromAlloc->getQty(), $maxQty - $moved);
                $this->transferAllocationQtyToContainer($fromAlloc, $containerBatch, $take, $material, $batch);
                $moved += $take;
            }

            return $moved;
        }

        if ($batch->getRackId() === null) {
            return 0;
        }

        $take = min($batch->getQty(), $maxQty);
        $fromRack = $batch->getRack();
        $fromSlot = $batch->getSlot();
        $remainQty = $batch->getQty() - $take;

        if ($remainQty > 0) {
            $allocStay = new BatchStorageAllocation();
            $allocStay->setBatch($batch);
            $allocStay->setRack($fromRack);
            $allocStay->setSlot($fromSlot);
            $allocStay->setQty($remainQty);
            $allocStay->setDepartmentId($departmentId);
            $batch->addAllocation($allocStay);
            $this->entityManager->persist($allocStay);
        }

        $allocNew = new BatchStorageAllocation();
        $allocNew->setBatch($batch);
        $allocNew->setContainerBatch($containerBatch);
        $allocNew->setRack(null);
        $allocNew->setSlot(null);
        $allocNew->setQty($take);
        $allocNew->setDepartmentId($departmentId);
        $batch->addAllocation($allocNew);
        $this->entityManager->persist($allocNew);

        $batch->setRack(null);
        $batch->setSlot(null);

        return $take;
    }

    private function transferAllocationQtyFromContainerToRack(
        BatchStorageAllocation $fromAlloc,
        StorageRack $rack,
        ?StorageSlot $slot,
        int $moveQty,
        MaterialItem $material,
        MaterialBatch $batch,
    ): void {
        if ($moveQty <= 0) {
            return;
        }

        $sourceQty = $fromAlloc->getQty();
        if ($moveQty > $sourceQty) {
            throw new \RuntimeException('Interner Fehler: Menge grösser als Kisten-Allokation');
        }

        $rackId = $rack->getId();
        $slotId = $slot?->getId();

        $fromAlloc->setQty($sourceQty - $moveQty);
        if ($fromAlloc->getQty() <= 0) {
            $batch->removeAllocation($fromAlloc);
            $this->entityManager->remove($fromAlloc);
        }

        $existingLoose = null;
        foreach ($batch->getAllocations() as $a) {
            if ($a->getContainerBatchId() !== null) {
                continue;
            }
            if ($a->getEffectiveRackId() === $rackId && ($a->getEffectiveSlotId() ?? '') === ($slotId ?? '')) {
                $existingLoose = $a;
                break;
            }
        }

        if ($existingLoose) {
            $existingLoose->setQty($existingLoose->getQty() + $moveQty);
        } else {
            $newAlloc = new BatchStorageAllocation();
            $newAlloc->setBatch($batch);
            $newAlloc->setContainerBatch(null);
            $newAlloc->setRack($rack);
            $newAlloc->setSlot($slot);
            $newAlloc->setQty($moveQty);
            $newAlloc->setDepartmentId($material->getDepartmentId());
            $batch->addAllocation($newAlloc);
            $this->entityManager->persist($newAlloc);
        }
    }

    private function transferAllocationQtyToContainer(
        BatchStorageAllocation $fromAlloc,
        MaterialBatch $containerBatch,
        int $moveQty,
        MaterialItem $material,
        MaterialBatch $batch,
    ): void {
        if ($moveQty <= 0) {
            return;
        }

        $containerId = $containerBatch->getId();
        $sourceQty = $fromAlloc->getQty();
        if ($moveQty > $sourceQty) {
            throw new \RuntimeException('Interner Fehler: Menge grösser als Allokation');
        }

        $fromAlloc->setQty($sourceQty - $moveQty);
        if ($fromAlloc->getQty() <= 0) {
            $batch->removeAllocation($fromAlloc);
            $this->entityManager->remove($fromAlloc);
        }

        $existingTarget = null;
        foreach ($batch->getAllocations() as $a) {
            if ($a->getContainerBatchId() !== null && $a->getContainerBatchId() === $containerId) {
                $existingTarget = $a;
                break;
            }
        }

        if ($existingTarget) {
            $existingTarget->setQty($existingTarget->getQty() + $moveQty);
        } else {
            $newAlloc = new BatchStorageAllocation();
            $newAlloc->setBatch($batch);
            $newAlloc->setContainerBatch($containerBatch);
            $newAlloc->setRack(null);
            $newAlloc->setSlot(null);
            $newAlloc->setQty($moveQty);
            $newAlloc->setDepartmentId($material->getDepartmentId());
            $batch->addAllocation($newAlloc);
            $this->entityManager->persist($newAlloc);
        }
    }
}
