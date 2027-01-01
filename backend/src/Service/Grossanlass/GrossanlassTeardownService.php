<?php

declare(strict_types=1);

namespace App\Service\Grossanlass;

use App\Doctrine\Transactional;
use App\Entity\Department;
use App\Entity\DepartmentGrossanlassChargeMovement as Movement;
use App\Entity\DepartmentGrossanlassCommitment;
use App\Entity\DepartmentGrossanlassEinsatz;
use App\Entity\DepartmentGrossanlassPlace;
use App\Entity\User;
use App\Service\Clock\BusinessClock;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Rücknahme und Rückbau (knowledge/04_grossanlass/10_Rueckbau-und-Weiterverkauf.md): entscheidet über Material, das
 * ausgegeben ist, im Lager liegt oder in der Werkstatt steht. Eine Menge lässt sich in einem Schritt auf mehrere Wege
 * aufteilen; jede Teilmenge ist eine eigene Bewegung. Verkauft wird über den Shop, dafür wird das Material eingelagert.
 */
final class GrossanlassTeardownService
{
    use Transactional;

    public const SOURCE_EINSATZ = 'einsatz';
    public const SOURCE_STORE = 'store';
    public const SOURCE_WORKSHOP = 'workshop';

    /** So viele Tage vor der Rückgabe gilt Leihmaterial als «bald zurückzugeben». */
    private const DUE_SOON_DAYS = 7;

    private const NEEDS_REASON = [Movement::KIND_DISPOSED, Movement::KIND_CONSUMED, Movement::KIND_LOST];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly GrossanlassAccessService $access,
        private readonly GrossanlassChargeMovementService $movements,
        private readonly GrossanlassStockService $stock,
        private readonly BusinessClock $clock,
    ) {
    }

    /** @return array{items: list<array<string, mixed>>} */
    public function overview(Department $department, User $user): array
    {
        $this->access->assertGrossanlassDepartment($department);
        $rights = $this->rights($department, $user);
        if (!$rights['take'] && !$this->access->canSeeMaterialUebersicht($user, $department)) {
            throw new \RuntimeException('Keine Berechtigung für den Rückbau');
        }
        /** @var list<DepartmentGrossanlassCommitment> $commitments */
        $commitments = $this->entityManager->createQuery('SELECT c, b, i FROM ' . DepartmentGrossanlassCommitment::class . ' c LEFT JOIN c.materialBatch b LEFT JOIN b.materialItem i WHERE c.departmentId = :d ORDER BY c.name, c.id')
            ->setParameter('d', $department->getId())->getResult();
        $sums = $this->movements->sums(array_map(static fn (DepartmentGrossanlassCommitment $c): string => $c->getId(), $commitments));
        $issued = $this->issued(['departmentId' => $department->getId()]);
        $takenBack = $this->movements->takenBack(['departmentId' => $department->getId()]);

        $items = [];
        foreach ($commitments as $commitment) {
            $rows = $issued[$commitment->getId()] ?? [];
            foreach ($this->open($commitment, $rows, $takenBack, $sums[$commitment->getId()] ?? []) as [$source, $einsatz, $open]) {
                if ($open > 0) {
                    $items[] = $this->serialize($department, $rights, $commitment, $source, $einsatz, $open);
                }
            }
        }

        return ['items' => $items];
    }

    /**
     * Entscheidet über eine Menge aus einer Quelle; die Teile gehen je auf einen Weg.
     *
     * @param array<array-key, mixed> $data `source`, `einsatz_id`, `parts`: Liste aus `kind`, `quantity`, `note`, `place_id`
     *
     * @return array{items: list<array<string, mixed>>}
     */
    public function book(Department $department, User $user, string $commitmentId, array $data): array
    {
        $this->access->assertGrossanlassDepartment($department);
        $rights = $this->rights($department, $user);
        if (!$rights['take']) {
            throw new \RuntimeException('Keine Berechtigung für die Rücknahme');
        }
        $source = $data['source'] ?? null;
        $parts = $this->parts($department, $data['parts'] ?? null);

        $this->transactional(function () use ($department, $user, $rights, $commitmentId, $source, $data, $parts): void {
            $this->stock->lock([$commitmentId]);
            $commitment = $this->entityManager->find(DepartmentGrossanlassCommitment::class, $commitmentId);
            if (!$commitment instanceof DepartmentGrossanlassCommitment || $commitment->getDepartmentId() !== $department->getId()) {
                throw new \InvalidArgumentException('Zusage nicht gefunden');
            }
            $sums = $this->movements->sums([$commitmentId])[$commitmentId] ?? [];
            $rows = $this->issued(['commitmentId' => $commitmentId])[$commitmentId] ?? [];
            $match = array_values(array_filter(
                $this->open($commitment, $rows, $this->movements->takenBack(['commitmentId' => $commitmentId]), $sums),
                static fn (array $row): bool => $row[0] === $source && $row[1]?->getId() === ($source === self::SOURCE_EINSATZ ? ($data['einsatz_id'] ?? null) : null),
            ));
            [, $einsatz, $open] = $match[0] ?? throw new \InvalidArgumentException('Dieses Material ist nicht (mehr) offen');
            $total = array_sum(array_column($parts, 'quantity'));
            if ($total > $open) {
                throw new \InvalidArgumentException(sprintf('«%s»: nur noch %d offen, %d angegeben', $commitment->getName(), $open, $total));
            }
            $ways = $this->ways($rights, $commitment, $source);
            foreach ($parts as $part) {
                if (!in_array($part['kind'], $ways, true)) {
                    throw new \RuntimeException('Dieser Weg ist für dieses Material oder diese Rolle nicht erlaubt');
                }
            }

            if ($source === self::SOURCE_WORKSHOP) {
                $this->movement($commitment, $user, Movement::KIND_FROM_WORKSHOP, $total);
            }
            foreach ($parts as $part) {
                if ($source === self::SOURCE_WORKSHOP && $part['kind'] === Movement::KIND_RETURNED_TO_STORE) {
                    continue; // steht mit `from_workshop` wieder im Lager
                }
                $this->movement($commitment, $user, $part['kind'], $part['quantity'], $einsatz, $part['note'], $part['place']);
            }
            if ($einsatz !== null && $total === $open) {
                $this->close($einsatz);
            }
            $returned = in_array(Movement::KIND_RETURNED_TO_OWNER, array_column($parts, 'kind'), true) || ($sums[Movement::KIND_RETURNED_TO_OWNER] ?? 0) > 0;
            if ($returned && $commitment->isReturnRequired() && $this->stock->onHand($commitment) === 0) {
                $commitment->setReturnedToFirm(true);
            }
            $this->entityManager->flush();
        });

        return $this->overview($department, $user);
    }

    /** Ganze offene Menge eines ausgegebenen Einsatzes einlagern (Status «zurückgenommen» aus der Übersicht). */
    public function storeRest(DepartmentGrossanlassEinsatz $einsatz, User $user): void
    {
        $commitment = $einsatz->getCommitment();
        if ($commitment === null) {
            return;
        }
        $this->stock->lock([$commitment->getId()]);
        $open = $einsatz->getQty() - ($this->movements->takenBack(['einsatzId' => $einsatz->getId()])[$einsatz->getId()] ?? 0);
        if ($open > 0) {
            $this->movement($commitment, $user, Movement::KIND_RETURNED_TO_STORE, $open, $einsatz);
        }
    }

    /**
     * @param array<string, int> $sums
     * @param list<DepartmentGrossanlassEinsatz> $issued
     * @param array<string, int> $takenBack
     *
     * @return list<array{0: string, 1: DepartmentGrossanlassEinsatz|null, 2: int}> Quelle, Einsatz, offene Menge
     */
    private function open(DepartmentGrossanlassCommitment $commitment, array $issued, array $takenBack, array $sums): array
    {
        $out = [];
        $outside = 0;
        foreach ($issued as $einsatz) {
            $open = max(0, $einsatz->getQty() - ($takenBack[$einsatz->getId()] ?? 0));
            $outside += $open;
            $out[] = [self::SOURCE_EINSATZ, $einsatz, $open];
        }
        $workshop = GrossanlassChargeMovementService::inWorkshop($sums);
        $out[] = [self::SOURCE_WORKSHOP, null, $workshop];
        $out[] = [self::SOURCE_STORE, null, max(0, $this->stock->onHand($commitment) - $outside - $workshop)];

        return $out;
    }

    /**
     * Ausgegebene Einsätze je Zusage; Abhol- und Liefer-Einsätze bringen die Ware erst zum Anlass und zählen nicht.
     *
     * @param array<string, string> $criteria
     *
     * @return array<string, list<DepartmentGrossanlassEinsatz>>
     */
    private function issued(array $criteria): array
    {
        $out = [];
        foreach ($this->entityManager->getRepository(DepartmentGrossanlassEinsatz::class)->findBy([
            ...$criteria,
            'kind' => DepartmentGrossanlassEinsatz::KIND_EINSATZ,
            'status' => DepartmentGrossanlassEinsatz::STATUS_ISSUED,
        ], ['endsAt' => 'ASC']) as $row) {
            $commitment = $row->getCommitment();
            if ($commitment !== null && !in_array($row->getId(), GrossanlassAvailabilityService::inboundIds($commitment), true)) {
                $out[$commitment->getId()][] = $row;
            }
        }

        return $out;
    }

    /** Vorgesehener Weg: Geliehenes zum Eigentümer, Verbrauchsmaterial verbraucht, alles andere ins Lager (auch vor dem Verkauf). */
    private function intended(DepartmentGrossanlassCommitment $commitment): string
    {
        return match (true) {
            $commitment->isReturnRequired() => Movement::KIND_RETURNED_TO_OWNER,
            $commitment->getMaterialBatch()?->getMaterialItem()->countsAsConsumableForActivity() === true => Movement::KIND_CONSUMED,
            default => Movement::KIND_RETURNED_TO_STORE,
        };
    }

    /**
     * Wege, die dieser Person offenstehen: einlagern, Werkstatt und der vorgesehene Weg für alle, die zurücknehmen;
     * Ausnahmen für `mw`, `cmw`, `lw`, `clw`; entsorgen nur `mw`. Geliehenes wird weder entsorgt noch verbraucht.
     *
     * @param array{take: bool, deviate: bool, dispose: bool} $rights
     *
     * @return list<string>
     */
    private function ways(array $rights, DepartmentGrossanlassCommitment $commitment, string $source): array
    {
        if (!$rights['take']) {
            return [];
        }
        $ways = $source === self::SOURCE_STORE ? [] : [Movement::KIND_RETURNED_TO_STORE];
        if ($source !== self::SOURCE_WORKSHOP) {
            $ways[] = Movement::KIND_TO_WORKSHOP;
        }
        $intended = $this->intended($commitment);
        if ($commitment->isReturnRequired()) {
            $ways[] = Movement::KIND_RETURNED_TO_OWNER;
        } elseif ($rights['deviate'] || $intended === Movement::KIND_CONSUMED) {
            $ways[] = Movement::KIND_CONSUMED;
        }
        if ($rights['deviate']) {
            $ways[] = Movement::KIND_LOST;
        }
        if ($rights['dispose'] && !$commitment->isReturnRequired()) {
            $ways[] = Movement::KIND_DISPOSED;
        }

        return $ways;
    }

    /** @return array{take: bool, deviate: bool, dispose: bool} */
    private function rights(Department $department, User $user): array
    {
        $role = $this->access->membershipRole($user, $department) ?? '';
        $deviate = GrossanlassAccessRoles::isOneOf($role, ['mw', 'cmw', 'lw', 'clw']);

        return [
            'take' => $deviate || $this->access->isOnDeskShift($user, $department),
            'deviate' => $deviate,
            'dispose' => GrossanlassAccessRoles::isOneOf($role, ['mw']),
        ];
    }

    /** @return list<array{kind: string, quantity: int, note: string|null, place: DepartmentGrossanlassPlace|null}> */
    private function parts(Department $department, mixed $raw): array
    {
        $parts = [];
        foreach (is_array($raw) ? $raw : [] as $part) {
            $kind = is_array($part) ? ($part['kind'] ?? null) : null;
            $quantity = is_array($part) ? ($part['quantity'] ?? null) : null;
            if (!is_string($kind) || !is_int($quantity) || $quantity < 1) {
                throw new \InvalidArgumentException('Weg oder Menge ist ungültig');
            }
            $note = is_string($part['note'] ?? null) ? trim($part['note']) : '';
            if ($note === '' && in_array($kind, self::NEEDS_REASON, true)) {
                throw new \InvalidArgumentException('Für Entsorgung, Verbrauch und Verlust ist ein Grund erforderlich');
            }
            $placeId = is_string($part['place_id'] ?? null) ? trim($part['place_id']) : '';
            $parts[] = [
                'kind' => $kind,
                'quantity' => $quantity,
                'note' => $note === '' ? null : $note,
                'place' => $placeId === '' ? null : $this->movements->resolveStoragePlace($department, $placeId),
            ];
        }
        if ($parts === []) {
            throw new \InvalidArgumentException('Weg oder Menge ist ungültig');
        }

        return $parts;
    }

    private function movement(
        DepartmentGrossanlassCommitment $commitment,
        User $user,
        string $kind,
        int $quantity,
        ?DepartmentGrossanlassEinsatz $einsatz = null,
        ?string $note = null,
        ?DepartmentGrossanlassPlace $place = null,
    ): void {
        if ($kind === Movement::KIND_LOST && $einsatz !== null && $this->holder($einsatz) !== '') {
            $note .= ' (ausgegeben an: ' . $this->holder($einsatz) . ')';
        }
        $row = (new Movement())
            ->setCommitment($commitment)
            ->setKind($kind)
            ->setQuantity($quantity)
            ->setOccurredAt($this->clock->now($commitment->getDepartment()))
            ->setEinsatz($einsatz)
            ->setPlace($place)
            ->setNote($note)
            ->setCreatedByUser($user);
        $this->stock->record($row);
        // Fahrzeuge haben keine Charge: Ihr Bestand kommt aus den gespeicherten Bewegungen.
        $this->entityManager->flush();
    }

    private function close(DepartmentGrossanlassEinsatz $einsatz): void
    {
        $einsatz->setStatus(DepartmentGrossanlassEinsatz::STATUS_RETURNED);
        $einsatz->setPlace(DepartmentGrossanlassEinsatz::PLACE_LAGER);
    }

    /** Wer das Material hat: die Person aus der Ausgabe, sonst das Ressort. */
    private function holder(DepartmentGrossanlassEinsatz $einsatz): string
    {
        $who = trim($einsatz->getWho());

        return $einsatz->getIssuedToUserId() !== null && $who !== '' ? $who : ($einsatz->getGroup()?->getName() ?? $who);
    }

    /**
     * @param array{take: bool, deviate: bool, dispose: bool} $rights
     *
     * @return array<string, mixed>
     */
    private function serialize(Department $department, array $rights, DepartmentGrossanlassCommitment $commitment, string $source, ?DepartmentGrossanlassEinsatz $einsatz, int $open): array
    {
        $due = $commitment->isReturnRequired() ? ($commitment->getReturnFrom() ?? $commitment->getPresentTo()) : null;
        $today = $this->clock->today($department)->format('Y-m-d');
        $soon = $this->clock->today($department)->modify('+' . self::DUE_SOON_DAYS . ' days')->format('Y-m-d');
        $day = $due?->format('Y-m-d');

        return [
            'commitment_id' => $commitment->getId(),
            'source' => $source,
            'einsatz_id' => $einsatz?->getId(),
            'name' => $commitment->getName(),
            'open' => $open,
            'quantity' => $einsatz?->getQty() ?? $open,
            'group_name' => $einsatz?->getGroup()?->getName(),
            'holder' => $einsatz !== null ? $this->holder($einsatz) : null,
            'back_at' => $einsatz?->getEndsAt()->format(\DateTimeInterface::ATOM),
            'origin' => $commitment->getOrigin(),
            'owner' => $commitment->isReturnRequired() ? $commitment->getSource() : null,
            'due' => $day,
            'due_state' => match (true) {
                $day === null => null,
                $day < $today => 'overdue',
                $day <= $soon => 'soon',
                default => 'later',
            },
            'resale' => $commitment->getOrigin() === DepartmentGrossanlassCommitment::ORIGIN_BUY_RESALE || $commitment->getMaterialBatch()?->getResalePrice() !== null,
            'intended' => $this->intended($commitment),
            'ways' => $this->ways($rights, $commitment, $source),
        ];
    }
}
