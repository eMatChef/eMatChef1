<?php

declare(strict_types=1);

namespace App\Service\Material;

use App\Doctrine\Transactional;
use App\Entity\Address;
use App\Entity\BatchStorageAllocation;
use App\Entity\MaterialBatch;
use App\Entity\MaterialItem;
use App\Entity\MaterialMovement;
use App\Entity\User;
use App\Service\Clock\BusinessClock;
use App\Service\Log\LogService;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\PersistentCollection;
use Doctrine\ORM\Query;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Einziger Schreibweg für Mengen (knowledge/02_core/07_Material-Bestand-und-Chargen.md): jede Änderung ist eine Buchung im
 * Bewegungsbuch und ein Eintrag im Verlauf. Persistiert nur, der Aufrufer flusht.
 *
 * Jede Buchung sperrt ihre Charge bis zum Ende der Transaktion und liest Menge und Lagerplätze danach frisch. Wer auf
 * bestehende Chargen bucht, ruft deshalb innerhalb von {@see transactional()} auf und flusht dort; ohne Transaktion gibt es
 * eine TransactionRequiredException. Reihenfolge: zuerst die fachliche Zeile (Zusage, Inventur, Aktivität), dann Chargen
 * nach ID. Wer mehrere Chargen bucht oder vor der Buchung rechnet, sperrt alle zusammen vorher ({@see lockItems()}, {@see lockBatches()}).
 */
class MaterialStockService
{
    use Transactional;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private LogService $logService,
        private BusinessClock $clock,
        private ?Security $security = null,
    ) {
    }

    /**
     * Sperrt Chargen in der Reihenfolge ihrer ID bis Transaktionsende und liest Menge und Lagerplätze frisch.
     *
     * @param list<string|null> $ids
     */
    public function lockBatches(array $ids): void
    {
        $this->lockWhere('id', $ids);
    }

    /**
     * Wie {@see lockBatches()}, für alle Chargen der Artikel.
     *
     * @param list<string|null> $materialIds
     */
    public function lockItems(array $materialIds): void
    {
        $this->lockWhere('materialItemId', $materialIds);
    }

    /** Neue Charge speichern und ihren ersten Bestand buchen. */
    public function receive(MaterialBatch $batch, int $qty, ?string $reason = null, ?string $refType = null, ?string $refId = null, ?User $actor = null): void
    {
        $this->book($batch, $qty, $batch->getIsInitial() ? MaterialMovement::OPENING : MaterialMovement::RECEIVED, $reason, $refType, $refId, $actor);
    }

    /**
     * Bucht `$delta` (mit Vorzeichen) auf eine Charge.
     *
     * @return MaterialMovement|null null, wenn es nichts zu buchen gibt
     *
     * @throws InsufficientStockException wenn die Charge dadurch unter 0 fällt
     */
    public function book(MaterialBatch $batch, int $delta, string $kind, ?string $reason = null, ?string $refType = null, ?string $refId = null, ?User $actor = null, ?MaterialMovement $reverses = null): ?MaterialMovement
    {
        $material = $batch->getMaterialItem();
        $this->entityManager->persist($material);
        $this->entityManager->persist($batch);
        if ($delta === 0) {
            return null;
        }
        // Eine neue, noch nicht gespeicherte Charge sieht sonst niemand
        if (!$this->entityManager->getUnitOfWork()->isScheduledForInsert($batch)) {
            $this->lockBatches([$batch->getId()]);
        }

        return $this->apply($batch, $delta, $kind, $reason, $refType, $refId, $actor, $reverses);
    }

    /** Bucht auf eine Charge, die der Aufrufer schon gesperrt hat. */
    private function apply(MaterialBatch $batch, int $delta, string $kind, ?string $reason, ?string $refType, ?string $refId, ?User $actor, ?MaterialMovement $reverses = null): MaterialMovement
    {
        $material = $batch->getMaterialItem();
        $old = $batch->getQty();
        if ($delta < 0 && $old + $delta < 0) {
            throw new InsufficientStockException($material, -$delta, max(0, $old));
        }

        $batch->applyMovement($delta);
        if ($delta < 0) {
            $this->shrinkAllocations($batch);
        }

        $actor ??= $this->security?->getUser() instanceof User ? $this->security->getUser() : null;
        $movement = new MaterialMovement(
            $batch,
            $material->getDepartment(),
            $kind,
            $delta,
            \DateTimeImmutable::createFromInterface($this->clock->now($material->getDepartment())),
            $reason,
            $refType,
            $refId,
            $reverses,
            $actor,
        );
        $this->entityManager->persist($movement);
        $this->logService->material(
            $material,
            $reverses !== null ? 'movement.reversed' : 'movement.booked',
            ['movement.kind' => ['old' => null, 'new' => $kind], 'batch.qty' => ['old' => $old, 'new' => $batch->getQty()]],
            [
                ['type' => 'batch', 'id' => (string) $batch->getId()],
                ['type' => 'movement', 'id' => (string) $movement->getId()],
                ...($refType !== null && $refId !== null ? [['type' => $refType, 'id' => $refId]] : []),
            ],
            $reason,
            $actor,
        );

        return $movement;
    }

    /**
     * Bucht einen Abgang über mehrere aktive Chargen: zuerst `$first`, dann früher ablaufende, dann älteste.
     *
     * @return list<MaterialMovement>
     *
     * @throws InsufficientStockException wenn der Bestand nicht reicht; dann ist nichts gebucht
     */
    public function take(MaterialItem $material, int $qty, string $kind, ?string $reason = null, ?string $refType = null, ?string $refId = null, ?User $actor = null, ?MaterialBatch $first = null): array
    {
        $this->lockItems([$material->getId()]);
        /** @var list<MaterialBatch> $batches */
        $batches = $this->entityManager->getRepository(MaterialBatch::class)->findBy(['materialItemId' => $material->getId(), 'status' => 'active']);
        // Abschreibungen aus der Zeit vor dem Bewegungsbuch sind eigene Chargen mit negativer Menge
        $available = array_sum(array_map(static fn (MaterialBatch $b): int => $b->getQty(), $batches));
        if ($first !== null) {
            $batches = array_values(array_filter($batches, static fn (MaterialBatch $b): bool => $b !== $first));
            $available += $first->getStatus() === 'active' ? 0 : $first->getQty();
        }
        if ($available < $qty) {
            throw new InsufficientStockException($material, $qty, max(0, $available));
        }

        usort($batches, static fn (MaterialBatch $a, MaterialBatch $b): int => [
            $a->getExpiryDate()?->format('Y-m-d') ?? '9999', $a->getAcquiredOn()->format('Y-m-d'), $a->getId(),
        ] <=> [
            $b->getExpiryDate()?->format('Y-m-d') ?? '9999', $b->getAcquiredOn()->format('Y-m-d'), $b->getId(),
        ]);
        $movements = [];
        foreach ($first !== null ? [$first, ...$batches] : $batches as $batch) {
            $part = min($qty, max(0, $batch->getQty()));
            if ($part > 0) {
                $movements[] = $this->apply($batch, -$part, $kind, $reason, $refType, $refId, $actor);
                $qty -= $part;
            }
        }

        return $movements;
    }

    /**
     * Abgang von Hand mit gewählter Verteilung auf die Chargen; erst prüfen, dann buchen.
     *
     * @param array<string, int> $parts Chargen-ID => Menge
     *
     * @throws \InvalidArgumentException bei ungültiger Eingabe
     * @throws InsufficientStockException wenn eine Charge nicht reicht; dann ist nichts gebucht
     */
    public function remove(MaterialItem $material, string $kind, array $parts, ?string $reason = null, ?string $salePrice = null, ?Address $buyer = null): void
    {
        if (!\in_array($kind, MaterialMovement::MANUAL, true)) {
            throw new \InvalidArgumentException('Ungültige Art der Buchung');
        }
        $sale = $kind === MaterialMovement::SOLD;
        if ($sale && ($salePrice === null || $buyer === null)) {
            throw new \InvalidArgumentException('Für einen Verkauf sind Käufer und Preis nötig');
        }
        $this->lockBatches(array_map(strval(...), array_keys($parts)));
        $batches = [];
        foreach ($parts as $id => $qty) {
            $batch = $this->entityManager->find(MaterialBatch::class, (string) $id);
            if ($qty < 1 || !$batch instanceof MaterialBatch || $batch->getMaterialItem() !== $material || $batch->getStatus() !== 'active') {
                throw new \InvalidArgumentException('Ungültige Charge oder Menge');
            }
            if ($sale && $batch->getOwnerKind() !== MaterialBatch::OWNER_SELF) {
                throw new \InvalidArgumentException('Material, das jemand anderem gehört, kann nicht verkauft werden');
            }
            if ($batch->getQty() < $qty) {
                throw new InsufficientStockException($material, $qty, max(0, $batch->getQty()));
            }
            $batches[] = [$batch, $qty];
        }
        if ($batches === []) {
            throw new \InvalidArgumentException('Menge ist erforderlich');
        }
        foreach ($batches as [$batch, $qty]) {
            $movement = $this->apply($batch, -$qty, $kind, $reason, null, null, null);
            if ($sale) {
                $movement->setSale($salePrice, $buyer);
            }
        }
    }

    /** Gezählte Menge setzen: bucht die Differenz mit Pflichtgrund. */
    public function count(MaterialBatch $batch, int $counted, string $reason, ?User $actor = null): ?MaterialMovement
    {
        if (trim($reason) === '') {
            throw new \InvalidArgumentException('Für eine Inventurdifferenz ist ein Grund nötig');
        }

        $this->lockBatches([$batch->getId()]);

        return $this->book($batch, $counted - $batch->getQty(), MaterialMovement::INVENTORY_DIFF, trim($reason), actor: $actor);
    }

    /**
     * Wie {@see book()}, aber an einem bestimmten Lagerplatz der Charge: dessen Menge ändert sich mit, die übrigen Plätze bleiben.
     *
     * @throws InsufficientStockException wenn am Platz weniger liegt, als abgehen soll
     */
    public function bookAt(MaterialBatch $batch, ?BatchStorageAllocation $allocation, int $delta, string $kind, ?string $reason = null, ?string $refType = null, ?string $refId = null, ?User $actor = null): ?MaterialMovement
    {
        $this->lockBatches([$batch->getId()]);
        if ($allocation !== null) {
            if ($allocation->getQty() + $delta < 0) {
                throw new InsufficientStockException($batch->getMaterialItem(), -$delta, $allocation->getQty());
            }
            $allocation->setQty($allocation->getQty() + $delta);
            if ($allocation->getQty() === 0) {
                $batch->removeAllocation($allocation);
            }
        }

        return $this->book($batch, $delta, $kind, $reason, $refType, $refId, $actor);
    }

    /**
     * Gegenbuchung: hebt eine Buchung auf, ohne sie zu löschen.
     *
     * @throws \DomainException wenn die Buchung nicht aufgehoben werden kann
     */
    public function reverse(MaterialMovement $movement, string $reason, ?User $actor = null): MaterialMovement
    {
        if (trim($reason) === '') {
            throw new \InvalidArgumentException('Für eine Gegenbuchung ist ein Grund nötig');
        }
        if (!\in_array($movement->getKind(), MaterialMovement::REVERSIBLE, true)) {
            throw new \DomainException('Diese Buchung kann nicht aufgehoben werden');
        }
        $this->lockBatches([$movement->getBatch()->getId()]);
        if ($this->entityManager->getRepository(MaterialMovement::class)->findOneBy(['reverses' => $movement]) !== null) {
            throw new \DomainException('Diese Buchung ist bereits aufgehoben');
        }

        return $this->book($movement->getBatch(), -$movement->getQty(), MaterialMovement::REVERSAL, trim($reason), $movement->getRefType(), $movement->getRefId(), $actor, $movement)
            ?? throw new \LogicException('Leere Buchung');
    }

    /** Chargen, die ohne Buchungen in die Datenbank kamen (Import eines Datenauszugs), mit ihrer Menge eröffnen; flusht. */
    public function openMissing(): int
    {
        /** @var list<MaterialBatch> $batches */
        $batches = $this->entityManager->createQuery(
            'SELECT b FROM ' . MaterialBatch::class . ' b WHERE b.qty <> 0 AND NOT EXISTS (SELECT m.id FROM ' . MaterialMovement::class . ' m WHERE m.batch = b)',
        )->getResult();
        foreach ($batches as $batch) {
            $department = $batch->getMaterialItem()->getDepartment();
            $this->entityManager->persist(new MaterialMovement(
                $batch,
                $department,
                MaterialMovement::OPENING,
                $batch->getQty(),
                \DateTimeImmutable::createFromInterface($this->clock->now($department)),
            ));
        }
        $this->entityManager->flush();

        return \count($batches);
    }

    /** @param list<string|null> $ids */
    private function lockWhere(string $field, array $ids): void
    {
        $ids = array_values(array_unique(array_filter($ids)));
        if ($ids === []) {
            return;
        }
        /** @var list<array{id: string, qty: int}> $rows */
        $rows = $this->entityManager->createQuery('SELECT b.id, b.qty FROM ' . MaterialBatch::class . ' b WHERE b.' . $field . ' IN (:ids) ORDER BY b.id')
            ->setParameter('ids', $ids)
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->getArrayResult();

        // Kein refresh(): das verwürfe ungespeicherte Änderungen des Aufrufers an der Charge
        $unitOfWork = $this->entityManager->getUnitOfWork();
        $stale = [];
        foreach ($rows as $row) {
            $batch = $unitOfWork->tryGetById($row['id'], MaterialBatch::class);
            if (!$batch instanceof MaterialBatch) {
                continue;
            }
            $batch->getQty(); // lädt einen Proxy, bevor der Ausgangswert gelesen wird
            $batch->applyMovement($row['qty'] - $unitOfWork->getOriginalEntityData($batch)['qty']);
            $unitOfWork->setOriginalEntityProperty(spl_object_id($batch), 'qty', $row['qty']);
            $allocations = $batch->getAllocations();
            if ($allocations instanceof PersistentCollection && !$this->hasPendingAllocations($allocations)) {
                $allocations->setInitialized(false);
                $stale[] = $row['id'];
            }
        }
        if ($stale !== []) {
            $this->entityManager->createQuery('SELECT a FROM ' . BatchStorageAllocation::class . ' a WHERE a.batchId IN (:ids)')
                ->setParameter('ids', $stale)
                ->setHint(Query::HINT_REFRESH, true)
                ->getResult();
        }
    }

    /** @param PersistentCollection<int, BatchStorageAllocation> $allocations */
    private function hasPendingAllocations(PersistentCollection $allocations): bool
    {
        if (!$allocations->isInitialized()) {
            return false;
        }
        if ($allocations->isDirty()) {
            return true;
        }
        foreach ($allocations as $allocation) {
            if (($this->entityManager->getUnitOfWork()->getOriginalEntityData($allocation)['qty'] ?? null) !== $allocation->getQty()) {
                return true;
            }
        }

        return false;
    }

    /** Lagerplätze dürfen zusammen nie mehr enthalten als die Charge; gekürzt wird vom zuletzt angelegten her. */
    private function shrinkAllocations(MaterialBatch $batch): void
    {
        $allocations = $batch->getAllocations()->toArray();
        $over = array_sum(array_map(static fn ($a): int => $a->getQty(), $allocations)) - $batch->getQty();
        foreach (array_reverse($allocations) as $allocation) {
            if ($over <= 0) {
                return;
            }
            $part = min($over, $allocation->getQty());
            $over -= $part;
            if ($part === $allocation->getQty()) {
                $batch->removeAllocation($allocation);
            } else {
                $allocation->setQty($allocation->getQty() - $part);
            }
        }
    }
}
