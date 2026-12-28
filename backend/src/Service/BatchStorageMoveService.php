<?php

namespace App\Service;

use App\Entity\BatchStorageAllocation;
use App\Entity\MaterialBatch;
use App\Entity\MaterialItem;
use App\Entity\User;
use App\Service\Log\LogService;
use App\Service\Material\StorageTarget;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Verschiebt Bestand einer Charge zwischen Lagerplätzen (Gestell, Fach, Kiste). Die Menge der Charge bleibt gleich; der Aufrufer flusht.
 */
class BatchStorageMoveService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private LogService $logService,
    ) {}

    /**
     * Umlagern mit Eintrag `batch.moved` im Materialverlauf.
     *
     * @param BatchStorageAllocation|null $from null = Menge ohne Allokation (direkter Platz der Charge oder ohne Lagerplatz)
     * @param list<array{type: string, id: string}> $related zusätzliche Verweise im Verlauf
     *
     * @throws \InvalidArgumentException wenn die Menge an der Quelle nicht da ist oder Quelle und Ziel gleich sind
     */
    public function move(MaterialBatch $batch, ?BatchStorageAllocation $from, StorageTarget $to, int $qty, array $related = [], ?string $note = null, ?User $actor = null): void
    {
        $allocated = array_sum(array_map(static fn (BatchStorageAllocation $a): int => $a->getQty(), $batch->getAllocations()->toArray()));
        $available = $from !== null ? $from->getQty() : $batch->getQty() - $allocated;
        if ($qty <= 0 || $qty > $available) {
            throw new \InvalidArgumentException('Menge muss grösser als 0 und darf nicht grösser als die verfügbare Menge an der Quelle sein (' . $available . ')');
        }
        $source = $from !== null
            ? new StorageTarget($from->getRack(), $from->getSlot(), $from->getContainerBatch())
            : new StorageTarget($batch->getRack(), $batch->getSlot());
        if ($source->equals($to)) {
            throw new \InvalidArgumentException('Quelle und Ziel dürfen nicht identisch sein');
        }

        if ($from !== null) {
            $from->setQty($available - $qty);
            if ($from->getQty() === 0) {
                $batch->removeAllocation($from);
                $this->entityManager->remove($from);
            }
            $this->allocate($batch, $to, $qty);
        } elseif ($allocated === 0 && $qty === $available && $to->container === null && ($batch->getIsContainer() || $batch->getMaterialItem()->getIsContainer())) {
            // Eine ganze Kiste behält einen direkten Platz: ihr Inhalt und die Kistenauswahl richten sich danach
            $batch->setRack($to->rack);
            $batch->setSlot($to->slot);
        } else {
            if ($available > $qty && $batch->getRack() !== null) {
                $this->allocate($batch, $source, $available - $qty);
            }
            $this->allocate($batch, $to, $qty);
            $batch->setRack(null);
            $batch->setSlot(null);
        }

        $change = static fn (?string $old, ?string $new): array => ['old' => $old, 'new' => $new];
        $this->logService->material($batch->getMaterialItem(), 'batch.moved', [
            'batch_id' => $change($batch->getId(), $batch->getId()),
            'qty_moved' => ['old' => null, 'new' => $qty],
            'to_rack_id' => $change($source->rack?->getId(), $to->rack?->getId()),
            'to_slot_id' => $change($source->slot?->getId(), $to->slot?->getId()),
            'to_container_batch_id' => $change($source->container?->getId(), $to->container?->getId()),
        ], [['type' => 'batch', 'id' => (string) $batch->getId()], ...$related], $note, $actor);
    }

    /** Menge der Charge einem Platz zuordnen, ohne sie woanders wegzunehmen. */
    public function allocate(MaterialBatch $batch, StorageTarget $to, int $qty): void
    {
        foreach ($batch->getAllocations() as $a) {
            if ($to->equals(new StorageTarget($a->getRack(), $a->getSlot(), $a->getContainerBatch()))) {
                $a->setQty($a->getQty() + $qty);

                return;
            }
        }
        $allocation = (new BatchStorageAllocation())
            ->setContainerBatch($to->container)
            ->setRack($to->container === null ? $to->rack : null)
            ->setSlot($to->container === null ? $to->slot : null)
            ->setQty($qty)
            ->setDepartmentId($batch->getMaterialItem()->getDepartmentId());
        $batch->addAllocation($allocation);
        $this->entityManager->persist($allocation);
    }

    /**
     * Lose Allokation (ohne container_batch_id) → Ziel-Kiste.
     *
     * @return array{allocation_id: string, batch_id: string, qty_moved: int}
     */
    public function moveLooseQtyToContainer(
        string $materialItemId,
        string $departmentId,
        string $toContainerBatchId,
        int $qty,
    ): array {
        if ($qty <= 0) {
            throw new \InvalidArgumentException('Menge muss größer als 0 sein');
        }

        $material = $this->entityManager->getRepository(MaterialItem::class)->find($materialItemId);
        if (!$material || $material->getDepartmentId() !== $departmentId) {
            throw new \InvalidArgumentException('Material nicht gefunden');
        }

        $toContainerBatch = $this->entityManager->getRepository(MaterialBatch::class)->find($toContainerBatchId);
        if (!$toContainerBatch || !$toContainerBatch->getMaterialItem()
            || $toContainerBatch->getMaterialItem()->getDepartmentId() !== $departmentId) {
            throw new \InvalidArgumentException('Ziel-Kiste ungültig');
        }
        if ($toContainerBatch->getRackId() === null) {
            throw new \InvalidArgumentException('Ziel-Kiste hat keinen Lagerplatz');
        }

        $fromAlloc = $this->findLooseAllocation($materialItemId, $departmentId, $qty);
        if ($fromAlloc === null) {
            throw new \InvalidArgumentException('Kein loser Bestand im Lager verfügbar');
        }

        $batch = $fromAlloc->getBatch();
        $fromAllocId = $fromAlloc->getId() ?? '';
        $moveQty = min($qty, $fromAlloc->getQty());
        $sourceQty = $fromAlloc->getQty();

        $fromAlloc->setQty($sourceQty - $moveQty);
        if ($fromAlloc->getQty() <= 0) {
            $batch->removeAllocation($fromAlloc);
            $this->entityManager->remove($fromAlloc);
        }

        $existingTarget = null;
        foreach ($batch->getAllocations() as $a) {
            if ($a->getContainerBatchId() !== null && $a->getContainerBatchId() === $toContainerBatchId) {
                $existingTarget = $a;
                break;
            }
        }
        if ($existingTarget) {
            $existingTarget->setQty($existingTarget->getQty() + $moveQty);
        } else {
            $newAlloc = new BatchStorageAllocation();
            $newAlloc->setBatch($batch);
            $newAlloc->setContainerBatch($toContainerBatch);
            $newAlloc->setRack(null);
            $newAlloc->setSlot(null);
            $newAlloc->setQty($moveQty);
            $newAlloc->setDepartmentId($departmentId);
            $batch->addAllocation($newAlloc);
            $this->entityManager->persist($newAlloc);
        }

        return [
            'allocation_id' => $fromAllocId,
            'batch_id' => $batch->getId(),
            'qty_moved' => $moveQty,
        ];
    }

    /**
     * Bestand aus Kisten-Charge zurück ins lose Lager (gleicher Batch, Regal der Kiste).
     *
     * @return array{allocation_id: string, batch_id: string, qty_moved: int}
     */
    public function moveContainerQtyToLoose(
        string $materialItemId,
        string $departmentId,
        string $fromContainerBatchId,
        int $qty,
    ): array {
        if ($qty <= 0) {
            throw new \InvalidArgumentException('Menge muss größer als 0 sein');
        }

        $material = $this->entityManager->getRepository(MaterialItem::class)->find($materialItemId);
        if (!$material || $material->getDepartmentId() !== $departmentId) {
            throw new \InvalidArgumentException('Material nicht gefunden');
        }

        $fromContainerBatch = $this->entityManager->getRepository(MaterialBatch::class)->find($fromContainerBatchId);
        if (!$fromContainerBatch || !$fromContainerBatch->getMaterialItem()
            || $fromContainerBatch->getMaterialItem()->getDepartmentId() !== $departmentId) {
            throw new \InvalidArgumentException('Quell-Kiste ungültig');
        }
        if ($fromContainerBatch->getRackId() === null) {
            throw new \InvalidArgumentException('Quell-Kiste hat keinen Lagerplatz');
        }

        $fromAlloc = $this->findContainerAllocation($materialItemId, $departmentId, $fromContainerBatchId, $qty);
        if ($fromAlloc === null) {
            throw new \InvalidArgumentException('Nicht genug Bestand in der Kiste');
        }

        $batch = $fromAlloc->getBatch();
        $fromAllocId = $fromAlloc->getId() ?? '';
        $moveQty = min($qty, $fromAlloc->getQty());
        $sourceQty = $fromAlloc->getQty();

        $fromAlloc->setQty($sourceQty - $moveQty);
        if ($fromAlloc->getQty() <= 0) {
            $batch->removeAllocation($fromAlloc);
            $this->entityManager->remove($fromAlloc);
        }

        $rack = $fromContainerBatch->getRack();
        $slot = $fromContainerBatch->getSlot();
        $existingLoose = null;
        foreach ($batch->getAllocations() as $a) {
            if ($a->getContainerBatchId() !== null) {
                continue;
            }
            if ($a->getRackId() === $fromContainerBatch->getRackId()
                && ($a->getSlotId() ?? '') === ($fromContainerBatch->getSlotId() ?? '')) {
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
            $newAlloc->setDepartmentId($departmentId);
            $batch->addAllocation($newAlloc);
            $this->entityManager->persist($newAlloc);
        }

        return [
            'allocation_id' => $fromAllocId,
            'batch_id' => $batch->getId(),
            'qty_moved' => $moveQty,
        ];
    }

    /** Summe lose (nicht in Kisten) für ein Material. */
    public function sumLooseQty(string $materialItemId, string $departmentId): int
    {
        $conn = $this->entityManager->getConnection();
        $sql = "
            SELECT COALESCE(SUM(a.qty), 0) AS loose_qty
            FROM batch_storage_allocation a
            INNER JOIN material_batch b ON a.batch_id = b.id
            INNER JOIN material_item mi ON b.material_item_id = mi.id
            WHERE a.department_id = :departmentId
              AND mi.id = :materialId
              AND mi.deleted_at IS NULL
              AND b.status = 'active'
              AND a.container_batch_id IS NULL
        ";
        $row = $conn->executeQuery($sql, [
            'departmentId' => $departmentId,
            'materialId' => $materialItemId,
        ])->fetchAssociative();

        return (int) ($row['loose_qty'] ?? 0);
    }

    private function findLooseAllocation(string $materialItemId, string $departmentId, int $minQty): ?BatchStorageAllocation
    {
        $qb = $this->entityManager->createQueryBuilder();
        $qb->select('a')
            ->from(BatchStorageAllocation::class, 'a')
            ->innerJoin('a.batch', 'b')
            ->innerJoin('b.materialItem', 'mi')
            ->where('mi.id = :mid')
            ->andWhere('a.departmentId = :did')
            ->andWhere('a.containerBatchId IS NULL')
            ->andWhere('b.status = :status')
            ->andWhere('a.qty >= :minQty')
            ->setParameter('mid', $materialItemId)
            ->setParameter('did', $departmentId)
            ->setParameter('status', 'active')
            ->setParameter('minQty', max(1, $minQty))
            ->orderBy('a.qty', 'DESC')
            ->setMaxResults(1);

        $result = $qb->getQuery()->getOneOrNullResult();

        return $result instanceof BatchStorageAllocation ? $result : null;
    }

    private function findContainerAllocation(
        string $materialItemId,
        string $departmentId,
        string $containerBatchId,
        int $minQty,
    ): ?BatchStorageAllocation {
        $qb = $this->entityManager->createQueryBuilder();
        $qb->select('a')
            ->from(BatchStorageAllocation::class, 'a')
            ->innerJoin('a.batch', 'b')
            ->innerJoin('b.materialItem', 'mi')
            ->where('mi.id = :mid')
            ->andWhere('a.departmentId = :did')
            ->andWhere('a.containerBatchId = :cid')
            ->andWhere('b.status = :status')
            ->andWhere('a.qty >= :minQty')
            ->setParameter('mid', $materialItemId)
            ->setParameter('did', $departmentId)
            ->setParameter('cid', $containerBatchId)
            ->setParameter('status', 'active')
            ->setParameter('minQty', max(1, $minQty))
            ->orderBy('a.qty', 'DESC')
            ->setMaxResults(1);

        $result = $qb->getQuery()->getOneOrNullResult();

        return $result instanceof BatchStorageAllocation ? $result : null;
    }
}
