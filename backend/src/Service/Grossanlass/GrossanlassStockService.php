<?php

declare(strict_types=1);

namespace App\Service\Grossanlass;

use App\Entity\Address;
use App\Entity\Department;
use App\Entity\DepartmentGrossanlassChargeMovement;
use App\Entity\DepartmentGrossanlassCommitment;
use App\Entity\MaterialBatch;
use App\Entity\MaterialItem;
use App\Entity\MaterialMovement;
use App\Service\Clock\BusinessClock;
use App\Service\Material\MaterialStockService;
use App\Service\Public\PublicCodeService;
use App\Util\IdGenerator;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Führt zu jeder Material-Zusage des Grossanlasses Artikel und Charge im gemeinsamen Materialmodell
 * (knowledge/02_core/07_Material-Bestand-und-Chargen.md). Fahrzeuge gehören nicht dazu. Persistiert nur, der Aufrufer flusht.
 */
final class GrossanlassStockService
{
    /** Bewegungen, die Material aus dem Bestand nehmen. Einlagern und Werkstatt ändern nur, wo es ist. */
    public const OUTGOING = [
        DepartmentGrossanlassChargeMovement::KIND_RETURNED_TO_OWNER,
        DepartmentGrossanlassChargeMovement::KIND_SOLD_HANDOVER,
        DepartmentGrossanlassChargeMovement::KIND_DISPOSED,
        DepartmentGrossanlassChargeMovement::KIND_CONSUMED,
        DepartmentGrossanlassChargeMovement::KIND_LOST,
        DepartmentGrossanlassChargeMovement::KIND_HANDED_TO_ORGANISATION,
    ];

    private const ORIGINS = [
        DepartmentGrossanlassCommitment::ORIGIN_LOAN => MaterialBatch::ORIGIN_LOAN,
        DepartmentGrossanlassCommitment::ORIGIN_BUY => MaterialBatch::ORIGIN_PURCHASE,
        DepartmentGrossanlassCommitment::ORIGIN_BUY_RESALE => MaterialBatch::ORIGIN_PURCHASE,
        DepartmentGrossanlassCommitment::ORIGIN_OWN => MaterialBatch::ORIGIN_OWN,
        DepartmentGrossanlassCommitment::ORIGIN_DONATION => MaterialBatch::ORIGIN_DONATION,
    ];

    /** Art der GA-Bewegung => Art und Vorzeichen im Bewegungsbuch; was fehlt, ändert den Bestand nicht. */
    private const KINDS = [
        DepartmentGrossanlassChargeMovement::KIND_RECEIVED => [MaterialMovement::RECEIVED, 1],
        DepartmentGrossanlassChargeMovement::KIND_RECEIPT_REVERSED => [MaterialMovement::REVERSAL, -1],
        DepartmentGrossanlassChargeMovement::KIND_SOLD_HANDOVER => [MaterialMovement::SOLD, -1],
        DepartmentGrossanlassChargeMovement::KIND_HANDED_TO_ORGANISATION => [MaterialMovement::HANDED_OVER, -1],
        DepartmentGrossanlassChargeMovement::KIND_RETURNED_TO_OWNER => [MaterialMovement::RETURNED_TO_OWNER, -1],
        DepartmentGrossanlassChargeMovement::KIND_DISPOSED => [MaterialMovement::DISPOSED, -1],
        DepartmentGrossanlassChargeMovement::KIND_CONSUMED => [MaterialMovement::CONSUMED, -1],
        DepartmentGrossanlassChargeMovement::KIND_LOST => [MaterialMovement::LOST, -1],
    ];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly MaterialStockService $stock,
        private readonly BusinessClock $clock,
        private readonly PublicCodeService $publicCodes,
    ) {
    }

    /** Artikel und Charge anlegen bzw. an die Zusage angleichen; vor dem Flush der Zusage aufrufen. */
    public function sync(DepartmentGrossanlassCommitment $commitment): ?MaterialBatch
    {
        if ($commitment->getFamily() !== DepartmentGrossanlassCommitment::FAMILY_MATERIAL) {
            $this->release($commitment);

            return null;
        }
        $batch = $commitment->getMaterialBatch();
        $new = $batch === null;
        $batch ??= new MaterialBatch();
        $this->assignItem($commitment, $batch, $new);
        $batch->setOrigin(self::ORIGINS[$commitment->getOrigin()]);
        $order = $commitment->getOrder();
        if ($order !== null && $commitment->getQuantity() > 0) {
            // Was zurück muss, ist gemietet: Der Betrag ist dann kein Wert des Materials.
            $batch->setUnitValue($commitment->isReturnRequired() ? null : number_format((float) $order->getCostChf() / $commitment->getQuantity(), 2, '.', ''));
        }
        // Ein im Adressbuch umbenannter Leihgeber bleibt verknüpft, solange die Zusage selbst nicht ändert.
        $before = $this->entityManager->getUnitOfWork()->getOriginalEntityData($commitment);
        if ($new || $before === [] || $before['source'] !== $commitment->getSource() || $before['ownerKind'] !== $commitment->getOwnerKind()
            || $before['ownerDepartment'] !== $commitment->getOwnerDepartment()) {
            $batch->setOwner(match ($commitment->getOwnerKind()) {
                DepartmentGrossanlassCommitment::OWNER_DEPARTMENT => $commitment->getOwnerDepartment(),
                DepartmentGrossanlassCommitment::OWNER_EXTERNAL => $this->lender($commitment->getDepartment(), $commitment->getSource()),
                default => null,
            });
        }
        if ($new) {
            $batch->setAcquiredOn(clone ($commitment->getPresentFrom() ?? $this->clock->now($commitment->getDepartment())));
            $commitment->setMaterialBatch($batch);
            // Zusage aus der Zeit vor dem gemeinsamen Modell: mit ihrem heutigen Bestand eröffnen.
            $this->stock->book($batch, $this->movementBalance($commitment), MaterialMovement::OPENING);
            $this->publicCodes->ensureBatchPublicCode($batch);
        }

        return $batch;
    }

    /**
     * Sperrt Zusagen in der Reihenfolge ihrer ID, danach ihre Chargen. Nur innerhalb einer Transaktion.
     *
     * @param list<string> $commitmentIds
     */
    public function lock(array $commitmentIds): void
    {
        if ($commitmentIds === []) {
            return;
        }
        /** @var list<array{id: string, batch: string|null}> $rows */
        $rows = $this->entityManager->createQuery('SELECT c.id, IDENTITY(c.materialBatch) AS batch FROM ' . DepartmentGrossanlassCommitment::class . ' c WHERE c.id IN (:ids) ORDER BY c.id')
            ->setParameter('ids', $commitmentIds)
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->getArrayResult();
        $this->stock->lockBatches(array_column($rows, 'batch'));
    }

    /** Menge, die beim Anlass ist: erhalten minus alles, was ausgebucht wurde. */
    public function onHand(DepartmentGrossanlassCommitment $commitment): int
    {
        return $commitment->getMaterialBatch()?->getQty() ?? $this->movementBalance($commitment);
    }

    /**
     * GA-Bewegung anlegen und dieselbe Menge im Bewegungsbuch buchen.
     *
     * @throws \InvalidArgumentException wenn mehr abgehen soll, als da ist
     */
    public function record(DepartmentGrossanlassChargeMovement $movement, ?string $salePrice = null): void
    {
        $commitment = $movement->getCommitment();
        if (!isset(self::KINDS[$movement->getKind()])) {
            $this->entityManager->persist($movement);

            return;
        }
        [$kind, $sign] = self::KINDS[$movement->getKind()];
        $batch = $commitment->getMaterialBatch() ?? $this->sync($commitment);
        if ($batch !== null && !$this->entityManager->getUnitOfWork()->isScheduledForInsert($batch)) {
            $this->stock->lockBatches([$batch->getId()]);
        }
        $onHand = $this->onHand($commitment);
        if ($sign < 0 && $movement->getQuantity() > $onHand) {
            throw new \InvalidArgumentException(sprintf('«%s»: nur %d an Lager, %d nötig. Zuerst den Wareneingang buchen.', $commitment->getName(), $onHand, $movement->getQuantity()));
        }
        $this->entityManager->persist($movement);
        if ($batch === null) {
            return;
        }
        $booked = $this->stock->book($batch, $sign * $movement->getQuantity(), $kind, $movement->getNote(), 'ga_charge_movement', $movement->getId(), $movement->getCreatedByUser());
        if ($salePrice !== null) {
            $booked?->setSale($salePrice, null);
        }
    }

    /** Charge (und ihren Artikel, wenn er sonst keine hat) mit der Zusage entfernen; was Bestand hat, bleibt. */
    public function release(DepartmentGrossanlassCommitment $commitment): void
    {
        $batch = $commitment->getMaterialBatch();
        if ($batch === null || $this->hasMovements($batch)) {
            return;
        }
        $commitment->setMaterialBatch(null);
        $item = $batch->getMaterialItem();
        $this->publicCodes->retireCodesForEntity(PublicCodeService::ENTITY_BATCH, $batch->getId());
        $this->entityManager->remove($batch);
        if ($this->batchCount($item) <= 1) {
            $this->entityManager->remove($item);
        }
    }

    /** Zusagen zur selben Bedarfsposition, sonst mit demselben Namen, sind Chargen desselben Artikels (wie `commitmentStemKey` im Frontend). */
    private function assignItem(DepartmentGrossanlassCommitment $commitment, MaterialBatch $batch, bool $new): void
    {
        $name = mb_substr($commitment->getName(), 0, 160);
        $item = $new ? null : $batch->getMaterialItem();
        $shared = null;
        foreach ($this->entityManager->getRepository(DepartmentGrossanlassCommitment::class)->findBy(['departmentId' => $commitment->getDepartmentId()], ['createdAt' => 'ASC']) as $other) {
            if ($other !== $commitment && $other->getMaterialBatch() !== null && self::stem($other) === self::stem($commitment)) {
                $shared = $other->getMaterialBatch()->getMaterialItem();
                break;
            }
        }
        if ($item !== null && ($shared === $item || $this->hasMovements($batch))) {
            return; // Gebuchtes bleibt beim Artikel, das Bewegungsbuch verweist darauf.
        }
        $alone = $item !== null && $this->batchCount($item) <= 1;
        if ($shared === null && $alone) {
            $item->setName($name);

            return;
        }
        if ($shared === null) {
            $shared = new MaterialItem();
            $shared->setDepartment($commitment->getDepartment());
            $shared->setName($name);
            $shared->setTrackingType('bulk');
            $shared->setIsRentable(false);
            $this->entityManager->persist($shared);
        }
        $batch->setMaterialItem($shared);
        if ($alone) {
            // Endgültig löschen nähme die umgehängte Charge mit (Kaskade).
            $item->setDeletedAt(new \DateTime());
        }
    }

    private static function stem(DepartmentGrossanlassCommitment $commitment): string
    {
        $line = trim((string) ($commitment->getItemDetails()['from_line_id'] ?? ''));

        return $line !== '' ? 'line:' . $line : 'name:' . mb_strtolower(trim($commitment->getName()));
    }

    private function lender(Department $department, string $name): Address
    {
        $found = $this->entityManager->createQuery(
            'SELECT a FROM ' . Address::class . ' a WHERE a.departmentId = :d AND (LOWER(a.name) = :n OR LOWER(a.company) = :n) ORDER BY a.id',
        )->setParameters(['d' => $department->getId(), 'n' => mb_strtolower($name)])->setMaxResults(1)->getOneOrNullResult();
        if ($found instanceof Address) {
            return $found;
        }
        $address = (new Address())->setDepartment($department)->setType('supplier')->setName($name)->setCompany($name);
        $this->entityManager->persist($address);

        return $address;
    }

    private function movementBalance(DepartmentGrossanlassCommitment $commitment): int
    {
        $id = IdGenerator::idOrNull($commitment);

        return $id === null ? 0 : max(0, (int) $this->entityManager->getConnection()->fetchOne(
            'SELECT ' . self::balanceSql() . ' FROM department_grossanlass_charge_movement m WHERE m.commitment_id = ?',
            [$id],
        ));
    }

    /** Bestand aus den GA-Bewegungen `m`, für Zusagen ohne Charge (Fahrzeuge, noch nicht übernommene). */
    public static function balanceSql(): string
    {
        return "COALESCE(SUM(CASE WHEN m.kind = 'received' THEN m.quantity WHEN m.kind = 'receipt_reversed' THEN -m.quantity"
            . " WHEN m.kind IN ('" . implode("','", self::OUTGOING) . "') THEN -m.quantity ELSE 0 END), 0)";
    }

    private function hasMovements(MaterialBatch $batch): bool
    {
        return $batch->getQty() !== 0 || $this->entityManager->getRepository(MaterialMovement::class)->count(['batch' => $batch]) > 0;
    }

    private function batchCount(MaterialItem $item): int
    {
        return $this->entityManager->getRepository(MaterialBatch::class)->count(['materialItemId' => $item->getId()]);
    }
}
