<?php

declare(strict_types=1);

namespace App\Service\Inventory;

use App\Doctrine\Transactional;
use App\Entity\Address;
use App\Entity\BatchStorageAllocation;
use App\Entity\InventoryTask;
use App\Entity\InventoryTaskLine;
use App\Entity\MaterialBatch;
use App\Entity\MaterialCheck;
use App\Entity\MaterialItem;
use App\Entity\MaterialMovement;
use App\Entity\StorageRack;
use App\Entity\StorageSlot;
use App\Entity\User;
use App\Service\BatchStorageMoveService;
use App\Service\Log\LogService;
use App\Service\Material\InsufficientStockException;
use App\Service\Material\MaterialCheckService;
use App\Service\Material\MaterialStockService;
use App\Service\Material\StorageTarget;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Ablauf einer Inventur: Positionen anlegen, zählen, falsch Eingelagertes zurücklegen oder umlagern, abschliessen
 * (knowledge/02_core/07_Material-Bestand-und-Chargen.md). Erst der Abschluss ändert den Bestand.
 *
 * Alle Methoden mit InventoryTask sperren die Aufgabe und schreiben in einer Transaktion, damit zwei Personen gleichzeitig
 * zählen können. \DomainException = passt nicht zum aktuellen Stand (409), \InvalidArgumentException = falsche Eingabe (400).
 *
 * @phpstan-import-type Row from WarehouseStock
 */
class InventoryCountService
{
    use Transactional;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private WarehouseStockReader $reader,
        private InventoryScope $scopes,
        private MaterialStockService $stock,
        private BatchStorageMoveService $moves,
        private MaterialCheckService $checks,
        private LogService $logService,
    ) {
    }

    /**
     * Umfang einer Auswahl vor dem Anlegen.
     *
     * @return array{materials: int, places: int, positions: int, unplaced: int}
     */
    public function preview(string $departmentId, mixed $scope): array
    {
        $stock = $this->reader->read($departmentId);
        $positions = $stock->positions($this->scopes->filter($this->scopes->normalize($scope), $stock, $departmentId));

        return [
            'materials' => \count(array_unique(array_column($positions, 'material_id'))),
            'places' => \count(array_unique(array_column($positions, 'place'))),
            'positions' => \count($positions),
            'unplaced' => \count(array_filter($positions, static fn (array $p): bool => $p['place'] === WarehouseStock::NOWHERE)),
        ];
    }

    /** Positionen einer neuen Inventur; der Aufrufer flusht. */
    public function fill(InventoryTask $task, mixed $scope): void
    {
        $normalized = $this->scopes->normalize($scope);
        $stock = $this->reader->read($task->getDepartmentId());
        $positions = $stock->positions($this->scopes->filter($normalized, $stock, $task->getDepartmentId()));
        if ($positions === []) {
            throw new \InvalidArgumentException('Zu dieser Auswahl gibt es kein Material');
        }
        // Vorab in einem Zug laden, danach liefert find() ohne weitere Abfragen
        $this->entityManager->getRepository(MaterialItem::class)->findBy(['id' => array_values(array_unique(array_column($positions, 'material_id')))]);
        $this->entityManager->getRepository(MaterialBatch::class)->findBy(['id' => array_values(array_filter(array_column($positions, 'batch_id')))]);
        $task->setScope($normalized);
        foreach ($positions as $p) {
            $material = $this->entityManager->find(MaterialItem::class, $p['material_id']) ?? throw new \LogicException('Artikel fehlt');
            $batch = $p['batch_id'] !== null ? $this->entityManager->find(MaterialBatch::class, $p['batch_id']) : null;
            $line = new InventoryTaskLine($task, $material, $batch, $p['place'], $stock->label($p['place']));
            $line->setExpected($p['qty'] - $p['away'], $p['away']);
            $task->getLines()->add($line);
        }
    }

    /** Gezählte Menge speichern, mit dem Soll in diesem Moment; null = zurück auf «nicht gezählt». */
    public function count(InventoryTask $task, string $lineId, ?int $qty, User $user): void
    {
        $this->locked($task, function () use ($task, $lineId, $qty, $user): void {
            $line = $this->line($task, $lineId);
            if ($qty === null) {
                $line->resetCount();

                return;
            }
            if ($qty < 0 || ($line->getBatch() !== null && $qty > 1)) {
                throw new \InvalidArgumentException($qty < 0 ? 'Menge darf nicht negativ sein' : 'Ein Stück mit Seriennummer ist da oder nicht da');
            }
            $this->countLine($line, $qty, $user, $this->reader->read($task->getDepartmentId()));
            $task->setStatus(InventoryTask::STATUS_IN_PROGRESS);
        });
    }

    public function setReason(InventoryTask $task, string $lineId, ?string $reason, ?string $note): void
    {
        $note = trim((string) $note);
        if ($reason !== null && !isset(InventoryTaskLine::REASONS[$reason])) {
            throw new \InvalidArgumentException('Ungültiger Grund');
        }
        if ($reason === InventoryTaskLine::REASON_OTHER && $note === '') {
            throw new \InvalidArgumentException('Bei «Anderer Grund» braucht es eine Angabe');
        }
        $this->locked($task, fn () => $this->line($task, $lineId)->setReason($reason, $note !== '' ? $note : null));
    }

    /** Material, das nicht auf der Liste steht, an einem Ort ergänzen. */
    public function add(InventoryTask $task, string $materialId, ?string $batchId, string $place): InventoryTaskLine
    {
        return $this->locked($task, function () use ($task, $materialId, $batchId, $place): InventoryTaskLine {
            $stock = $this->reader->read($task->getDepartmentId());
            [$material, $batch] = $this->material($task, $materialId, $batchId);
            if (!isset($stock->places[$place])) {
                throw new \InvalidArgumentException('Lagerort nicht gefunden');
            }
            $line = $this->find($task, $material, $batch, $place);
            if ($line !== null) {
                return $line;
            }
            if ($batch !== null && $stock->at($materialId, $batch->getId(), $place) === []) {
                $elsewhere = $stock->at($materialId, $batch->getId(), InventoryTaskLine::PLACE_ALL);
                if ($elsewhere !== []) {
                    throw new \DomainException('Dieses Stück ist an «' . $stock->label($elsewhere[0]['place']) . '» eingetragen');
                }
                if ($batch->getQty() !== 0) {
                    throw new \DomainException('Dieses Stück ist nicht als Lagerbestand geführt (Status «' . $batch->getStatus() . '»)');
                }
            }

            return $this->addLine($task, $material, $batch, $place, $stock);
        });
    }

    /**
     * Material liegt am Ort `$found`, eingetragen ist es an `$from`: zurücklegen (`put_back`, Bestand bleibt eingetragen)
     * oder hierhin umlagern (`move`).
     */
    public function misplaced(InventoryTask $task, string $action, string $materialId, ?string $batchId, string $from, string $found, int $qty, User $user): void
    {
        if (!\in_array($action, ['put_back', 'move'], true)) {
            throw new \InvalidArgumentException('Ungültige Aktion');
        }
        $this->locked($task, function () use ($task, $action, $materialId, $batchId, $from, $found, $qty, $user): void {
            $this->stock->lockItems([$materialId]);
            $stock = $this->reader->read($task->getDepartmentId());
            [$material, $batch] = $this->material($task, $materialId, $batchId);
            if ($from === $found || !isset($stock->places[$from], $stock->places[$found])) {
                throw new \InvalidArgumentException('Lagerort nicht gefunden');
            }
            $rows = $stock->at($materialId, $batch?->getId(), $from);
            $registered = array_sum(array_column($rows, 'qty'));
            if ($qty < 1 || $qty > $registered) {
                throw new \DomainException('An «' . $stock->label($from) . '» sind nur ' . $registered . ' Stück eingetragen');
            }
            $task->setStatus(InventoryTask::STATUS_IN_PROGRESS);
            $source = $this->find($task, $material, $batch, $from);
            $related = [['type' => 'inventory_task', 'id' => $task->getId()]];

            if ($action === 'put_back') {
                $this->logService->material($material, 'material.misplaced', [
                    'misplaced.registered' => ['old' => null, 'new' => $stock->label($from)],
                    'misplaced.found' => ['old' => null, 'new' => $stock->label($found)],
                    'misplaced.qty' => ['old' => null, 'new' => $qty],
                ], [...($batch !== null ? [['type' => 'batch', 'id' => (string) $batch->getId()]] : []), ...$related], 'Inventur «' . $task->getTitle() . '»', $user);
                if ($source !== null && $batch !== null) {
                    $this->countLine($source, 1, $user, $stock);
                } elseif ($source?->getCountedQty() !== null) {
                    $source->count($source->getCountedQty() + $qty, $user, self::now());
                } else {
                    $source?->addPutBack($qty);
                }

                return;
            }

            $target = $this->target($found) ?? throw new \DomainException('Umlagern geht nur in ein Gestell, ein Fach oder eine Kiste');
            $note = 'Inventur «' . $task->getTitle() . '»: gefunden an «' . $stock->label($found) . '», eingetragen an «' . $stock->label($from) . '»';
            $rest = $qty;
            foreach ($rows as $row) {
                $part = min($rest, $row['qty']);
                if ($part < 1) {
                    break;
                }
                if ($stock->isWithin($found, 'c:' . $row['batch_id'])) {
                    throw new \DomainException('Eine Kiste kann nicht in sich selbst liegen');
                }
                $moved = $this->entityManager->find(MaterialBatch::class, $row['batch_id']) ?? throw new \LogicException('Charge fehlt');
                try {
                    $this->moves->move($moved, $this->allocation($row), $target, $part, $related, $note, $user);
                } catch (\InvalidArgumentException $e) {
                    throw new \DomainException($e->getMessage(), 0, $e);
                }
                $rest -= $part;
            }
            $this->entityManager->flush();
            $before = $stock;
            $stock = $this->reader->read($task->getDepartmentId());

            $here = $this->find($task, $material, $batch, $found);
            if ($batch !== null) {
                if ($here === null && $source !== null) {
                    $source->setPlace($found, $stock->label($found));
                    $here = $source;
                }
                $this->countLine($here ?? $this->addLine($task, $material, $batch, $found, $stock), 1, $user, $stock);

                return;
            }
            if ($source?->getCountedQty() !== null) {
                $source->setExpected($source->getExpectedQty() - $qty, $source->getAwayQty());
                $source->setReason(null, null);
            } elseif ($source !== null && $source->getPutBackQty() === 0 && $stock->at($materialId, null, $from) === []) {
                $task->getLines()->removeElement($source);
            }
            if ($here?->getCountedQty() !== null) {
                $here->setExpected($here->getExpectedQty() + $qty, $here->getAwayQty());
                $here->setReason(null, null);
            } elseif ($here === null) {
                $here = $this->addLine($task, $material, null, $found, $stock);
                // Lag vorher schon Bestand hier, muss noch gezählt werden
                if ($before->at($materialId, null, $found) === []) {
                    $this->countLine($here, $qty, $user, $stock);
                }
            }
        });
    }

    /**
     * Inventur abschliessen: jede Abweichung wird an ihrem Lagerort gebucht, nicht gezählte Positionen bleiben unverändert.
     *
     * @throws InsufficientStockException wenn an einem Ort inzwischen weniger liegt, als fehlen soll
     */
    public function complete(InventoryTask $task, ?User $user): void
    {
        $this->locked($task, fn () => $this->book($task, $user));
    }

    /** Wie {@see complete()}, innerhalb der Transaktion des Aufrufers und ohne flush. */
    public function book(InventoryTask $task, ?User $user = null): void
    {
        $missing = \count(array_filter($task->getLines()->toArray(), static fn (InventoryTaskLine $l): bool => $l->difference() !== 0 && $l->getReason() === null));
        if ($missing > 0) {
            throw new \InvalidArgumentException($missing === 1 ? 'Bei einer Abweichung fehlt der Grund' : 'Bei ' . $missing . ' Abweichungen fehlt der Grund');
        }

        $this->stock->lockItems(array_values(array_map(static fn (InventoryTaskLine $l): ?string => $l->getMaterialItem()?->getId(), $task->getLines()->toArray())));
        $stock = $this->reader->read($task->getDepartmentId());
        $this->recordCrates($task, $stock);
        foreach ($task->getLines() as $line) {
            $material = $line->getMaterialItem();
            if ($line->getCountedQty() === null) {
                $this->refreshExpected($line, $stock);
                continue;
            }
            if ($material === null) {
                continue;
            }
            $this->logService->material(
                $material,
                'material.inventory',
                ['qty' => ['old' => $line->getExpectedQty(), 'new' => $line->getCountedQty()]],
                [
                    ...($line->getBatch() !== null ? [['type' => 'batch', 'id' => (string) $line->getBatch()->getId()]] : []),
                    ['type' => 'inventory_task', 'id' => $task->getId()],
                ],
                $task->getTitle() . ' · ' . $line->getPlaceLabel() . ($line->getReasonNote() !== null ? ': ' . $line->getReasonNote() : ''),
                $user,
            );
            // Alte Positionen ohne Stück: welches fehlt, sagt die Zählung nicht
            if ($line->difference() !== 0 && ($material->getTrackingType() !== 'serialized' || $line->getBatch() !== null)) {
                $this->bookDifference($line, $material, $stock, $user);
            }
        }
        $task->complete(self::now());
        $task->updateTimestamps();
    }

    private function bookDifference(InventoryTaskLine $line, MaterialItem $material, WarehouseStock $stock, ?User $user): void
    {
        $task = $line->getTask();
        $diff = $line->difference();
        $reason = 'Inventur «' . $task->getTitle() . '»: ' . InventoryTaskLine::REASONS[(string) $line->getReason()]
            . ($line->getReasonNote() !== null ? ' – ' . $line->getReasonNote() : '');
        $rows = $stock->at((string) $material->getId(), $line->getBatch()?->getId(), $line->getPlaceKey());
        $book = fn (MaterialBatch $batch, ?BatchStorageAllocation $allocation, int $delta): ?MaterialMovement => $this->stock->bookAt(
            $batch, $allocation, $delta, MaterialMovement::INVENTORY_DIFF, $reason, 'inventory_task', $task->getId(), $user,
        );
        $batchOf = fn (array $row): MaterialBatch => $this->entityManager->find(MaterialBatch::class, $row['batch_id']) ?? throw new \LogicException('Charge fehlt');

        if ($diff < 0) {
            $here = array_sum(array_column($rows, 'qty'));
            if ($here < -$diff) {
                throw new InsufficientStockException($material, -$diff, $here);
            }
            foreach ($rows as $row) {
                $part = min(-$diff, $row['qty']);
                if ($part > 0) {
                    $book($batchOf($row), $this->allocation($row), -$part);
                    $diff += $part;
                }
            }

            return;
        }

        if ($line->getBatch() !== null) {
            if ($line->getBatch()->getQty() !== 0) {
                throw new \DomainException('«' . $material->getName() . '» ist inzwischen wieder als Bestand geführt, bitte nochmals zählen');
            }
        } elseif ($rows !== []) {
            // Überzähliges zur jüngsten eigenen Charge am Ort
            $own = array_values(array_filter($rows, static fn (array $r): bool => $r['owner'] === null));
            $row = $own !== [] ? $own[\count($own) - 1] : $rows[\count($rows) - 1];
            $book($batchOf($row), $this->allocation($row), $diff);

            return;
        }

        $target = $this->target($line->getPlaceKey());
        $batch = $line->getBatch();
        if ($batch === null && $target !== null) {
            $batch = $this->entityManager->getRepository(MaterialBatch::class)->findOneBy(
                ['materialItemId' => $material->getId(), 'status' => 'active', 'ownerKind' => MaterialBatch::OWNER_SELF],
                ['acquiredOn' => 'DESC', 'id' => 'DESC'],
            );
        }
        $batch ??= (new MaterialBatch())->setMaterialItem($material)->setAcquiredOn(new \DateTime('today'))->setBatchType('found');
        $batch->setStatus('active');
        if ($target === null && str_starts_with($line->getPlaceKey(), 'a:')) {
            $batch->setStorageAddress($this->entityManager->find(Address::class, substr($line->getPlaceKey(), 2)));
        }
        $book($batch, null, $diff);
        if ($target !== null && !(new StorageTarget($batch->getRack(), $batch->getSlot()))->equals($target)) {
            $this->moves->allocate($batch, $target, $diff);
        }
    }

    /** Kisten und Kombos, deren ganzer Inhalt gezählt ist, gelten als kontrolliert. */
    private function recordCrates(InventoryTask $task, WarehouseStock $stock): void
    {
        /** @var array<string, list<InventoryTaskLine>> $crates */
        $crates = [];
        $counted = [];
        foreach ($task->getLines() as $line) {
            if ($line->getCountedQty() !== null && $line->getMaterialItem() !== null && str_starts_with($line->getPlaceKey(), 'c:')) {
                $crates[$line->getPlaceKey()][] = $line;
                $counted[WarehouseStock::positionKey((string) $line->getMaterialItem()->getId(), $line->getBatch()?->getId(), $line->getPlaceKey())] = true;
            }
        }
        $content = $stock->positions(static fn (array $row): bool => isset($crates[$row['place']]));
        foreach (array_diff_key($content, $counted) as $position) {
            unset($crates[$position['place']]);
        }
        foreach ($crates as $place => $lines) {
            $container = $this->entityManager->find(MaterialBatch::class, substr($place, 2));
            if ($container === null) {
                continue;
            }
            usort($lines, static fn (InventoryTaskLine $a, InventoryTaskLine $b): int => $a->getCountedAt() <=> $b->getCountedAt());
            $last = $lines[\count($lines) - 1];
            $combo = $this->entityManager->getRepository(MaterialItem::class)->findOneBy(['linkedContainerBatchId' => $container->getId(), 'deletedAt' => null]);
            $complete = array_filter($lines, static fn (InventoryTaskLine $l): bool => $l->difference() !== 0) === [];
            $this->checks->record($combo ?? $container->getMaterialItem(), $container, MaterialCheck::OCCASION_INVENTORY, $complete, $last->getCountedBy(), null, $task, $last->getCountedAt());
        }
    }

    private function countLine(InventoryTaskLine $line, int $qty, User $user, WarehouseStock $stock): void
    {
        $this->refreshExpected($line, $stock);
        // Ein Stück, das vor einem liegt, ist nicht unterwegs, auch wenn es noch nicht eingelagert ist
        if ($line->getBatch() !== null && $qty > 0 && $line->getAwayQty() > 0) {
            $line->setExpected(1, 0);
        }
        $line->count($qty, $user, self::now());
    }

    public function refreshExpected(InventoryTaskLine $line, WarehouseStock $stock): void
    {
        $rows = $stock->at((string) $line->getMaterialItem()?->getId(), $line->getBatch()?->getId(), $line->getPlaceKey());
        $away = array_sum(array_column($rows, 'away'));
        $line->setExpected(array_sum(array_column($rows, 'qty')) - $away, $away);
    }

    private function addLine(InventoryTask $task, MaterialItem $material, ?MaterialBatch $batch, string $place, WarehouseStock $stock): InventoryTaskLine
    {
        $line = new InventoryTaskLine($task, $material, $batch, $place, $stock->label($place));
        $this->refreshExpected($line, $stock);
        $task->getLines()->add($line);

        return $line;
    }

    /** @return array{0: MaterialItem, 1: MaterialBatch|null} Charge nur bei Artikeln mit Seriennummer */
    private function material(InventoryTask $task, string $materialId, ?string $batchId): array
    {
        $material = $this->entityManager->find(MaterialItem::class, $materialId);
        if ($material === null || $material->getDepartmentId() !== $task->getDepartmentId() || $material->getDeletedAt() !== null) {
            throw new \InvalidArgumentException('Artikel nicht gefunden');
        }
        if ($material->getMaterialType() === 'virtual_combo') {
            throw new \InvalidArgumentException('Eine virtuelle Kombo hat keinen eigenen Bestand');
        }
        if ($material->getTrackingType() !== 'serialized') {
            return [$material, null];
        }
        $batch = $batchId !== null ? $this->entityManager->find(MaterialBatch::class, $batchId) : null;
        if ($batch === null || $batch->getMaterialItemId() !== $materialId) {
            throw new \InvalidArgumentException('Bitte das Stück mit seiner Seriennummer auswählen');
        }

        return [$material, $batch];
    }

    private function find(InventoryTask $task, MaterialItem $material, ?MaterialBatch $batch, string $place): ?InventoryTaskLine
    {
        return $task->getLines()->findFirst(static fn (int $i, InventoryTaskLine $l): bool => $l->getMaterialItem() === $material && $l->getBatch() === $batch && $l->getPlaceKey() === $place);
    }

    private function line(InventoryTask $task, string $lineId): InventoryTaskLine
    {
        return $task->getLines()->findFirst(static fn (int $i, InventoryTaskLine $l): bool => $l->getId() === $lineId)
            ?? throw new \DomainException('Diese Position gibt es nicht mehr');
    }

    /** @param Row $row */
    private function allocation(array $row): ?BatchStorageAllocation
    {
        return $row['allocation_id'] !== null ? $this->entityManager->find(BatchStorageAllocation::class, $row['allocation_id']) : null;
    }

    private function target(string $place): ?StorageTarget
    {
        $id = substr($place, 2);
        switch ($place[0]) {
            case 's':
                $slot = $this->entityManager->find(StorageSlot::class, $id);

                return $slot !== null ? new StorageTarget($slot->getRack(), $slot) : null;
            case 'r':
                $rack = $this->entityManager->find(StorageRack::class, $id);

                return $rack !== null ? new StorageTarget($rack) : null;
            case 'c':
                $container = $this->entityManager->find(MaterialBatch::class, $id);

                return $container !== null ? new StorageTarget(null, null, $container) : null;
            default:
                return null;
        }
    }

    private static function now(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }

    /**
     * @template T
     * @param callable(): T $change
     * @return T
     */
    private function locked(InventoryTask $task, callable $change): mixed
    {
        return $this->transactional(function () use ($task, $change): mixed {
            $this->entityManager->refresh($task, LockMode::PESSIMISTIC_WRITE);
            if (!$task->isEditable()) {
                throw new \DomainException('Diese Inventur ist abgeschlossen oder abgebrochen');
            }
            $result = $change();
            $task->updateTimestamps();
            $this->entityManager->flush();

            return $result;
        });
    }
}
