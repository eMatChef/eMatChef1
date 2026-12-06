<?php

declare(strict_types=1);

namespace App\Service\Grossanlass;

use App\Entity\ActivityGrossanlassProcurementCategory;
use App\Entity\ActivityGrossanlassProcurementFinance;
use App\Entity\ActivityGrossanlassProcurementLine;
use App\Entity\ActivityGrossanlassProcurementLineWish;
use App\Entity\ActivityGrossanlassProcurementOrder;
use App\Entity\ActivityGrossanlassProcurementQuote;
use App\Entity\ActivityGrossanlassRound;
use App\Entity\ActivityGrossanlassWishLine;
use App\Entity\ActivityGrossanlassWishResponse;
use App\Entity\ActivityGrossanlassWishResponseValue;
use App\Entity\Address;
use App\Entity\Department;
use App\Entity\DepartmentGrossanlassCommitment;
use App\Entity\DepartmentGrossanlassVehicleNeed;
use App\Entity\DepartmentGrossanlassEinsatz;
use App\Entity\DepartmentGrossanlassInquiry;
use App\Entity\Group;
use App\Entity\User;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;

class GrossanlassProcurementService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private GrossanlassAccessService $access,
        private GrossanlassProcurementQuoteStorageService $quoteStorage,
        private GrossanlassProcurementQuotePdfTextService $quotePdfText,
        private GrossanlassAnswerCollectorService $collector,
        private GrossanlassWishService $wishService,
        private GrossanlassCostService $costService,
        private GrossanlassProcurementCategoryBootstrapService $categoryBootstrap,
        private GrossanlassCommitmentService $commitmentService,
        private GrossanlassChargeMovementService $movements,
    ) {}

    /**
     * @return array{
     *     pool: list<array<string, mixed>>,
     *     lines: list<array<string, mixed>>,
     *     categories: list<array<string, mixed>>,
     *     suggestions: list<array<string, mixed>>,
     *     company_tips: list<array<string, mixed>>,
     *     free_ideas: list<array<string, mixed>>,
     *     material_rounds: list<array{id: string, name: string}>
     * }
     */
    public function getBedarfOverview(Department $department, User $user): array
    {
        $this->assertCanManageProcurement($department, $user);
        $this->categoryBootstrap->ensureForDepartment($department);
        $this->releaseSubmittedWishLines($department, $user);

        $pool = $this->listPoolWishes($department);
        $inbox = $this->collector->listInbox($department, $user);

        return [
            'pool' => $pool,
            'department_wishes' => $this->listDepartmentProcuredWishes($department),
            'lines' => $this->listLines($department),
            'categories' => $this->listCategoryArrays($department),
            'suggestions' => $this->enrichSuggestions($pool),
            'company_tips' => $inbox['company_tips'],
            'free_ideas' => $inbox['free_ideas'],
            'material_rounds' => $inbox['material_rounds'],
        ];
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    public function collectorToInquiry(Department $department, User $user, string $wishId, array $data): array
    {
        $this->collector->assignToInquiry($department, $user, $wishId, $data);

        return $this->getBedarfOverview($department, $user);
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    public function collectorToMaterial(Department $department, User $user, string $wishId, array $data): array
    {
        $this->collector->assignToMaterial($department, $user, $wishId, $data);

        return $this->getBedarfOverview($department, $user);
    }

    /**
     * @return array<string, mixed>
     */
    public function collectorDiscard(Department $department, User $user, string $wishId): array
    {
        $this->collector->discard($department, $user, $wishId);

        return $this->getBedarfOverview($department, $user);
    }

    /**
     * Materialwünsche, die das Ressort selbst beschafft (nicht im zentralen Pool, aber nachvollziehbar).
     *
     * @return list<array<string, mixed>>
     */
    public function listDepartmentProcuredWishes(Department $department): array
    {
        $lines = $this->entityManager->getRepository(ActivityGrossanlassWishLine::class)
            ->createQueryBuilder('w')
            ->innerJoin('w.round', 'r')
            ->innerJoin('r.activity', 'a')
            ->where('a.departmentId = :departmentId')
            ->andWhere('r.formPurpose = :purpose')
            ->andWhere('w.selfOrganized = true')
            ->setParameter('departmentId', $department->getId())
            ->setParameter('purpose', ActivityGrossanlassRound::PURPOSE_MATERIAL_WISH)
            ->orderBy('w.createdAt', 'DESC')
            ->getQuery()
            ->getResult();

        return array_map(fn (ActivityGrossanlassWishLine $w) => $this->wishToPoolArray($w), $lines);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listPoolWishes(Department $department): array
    {
        $bundledIds = $this->bundledWishLineIds($department);

        $qb = $this->entityManager->getRepository(ActivityGrossanlassWishLine::class)
            ->createQueryBuilder('w')
            ->innerJoin('w.round', 'r')
            ->innerJoin('r.activity', 'a')
            ->innerJoin('w.group', 'g')
            ->where('a.departmentId = :departmentId')
            ->andWhere('r.formPurpose = :purpose')
            ->setParameter('departmentId', $department->getId())
            ->setParameter('purpose', ActivityGrossanlassRound::PURPOSE_MATERIAL_WISH)
            ->orderBy('w.createdAt', 'DESC');

        if ($bundledIds !== []) {
            $qb->andWhere('w.id NOT IN (:bundledIds)')->setParameter('bundledIds', $bundledIds);
        }

        $lines = $qb->getQuery()->getResult();
        $result = [];
        foreach ($lines as $line) {
            if (!$line instanceof ActivityGrossanlassWishLine) {
                continue;
            }
            if ($line->isSelfOrganized()) {
                continue;
            }
            if ($this->coveredQtyForWish($line->getId()) >= $line->getQuantity()) {
                continue;
            }
            $result[] = $this->wishToPoolArray($line);
        }

        return $result;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listLines(Department $department): array
    {
        $lines = $this->entityManager->getRepository(ActivityGrossanlassProcurementLine::class)
            ->createQueryBuilder('p')
            ->innerJoin('p.group', 'g')
            ->addSelect('g')
            ->leftJoin('p.category', 'c')
            ->addSelect('c')
            ->leftJoin('c.parent', 'cp')
            ->addSelect('cp')
            ->where('p.departmentId = :departmentId')
            ->andWhere('p.selfOrganized = false')
            ->setParameter('departmentId', $department->getId())
            ->orderBy('p.updatedAt', 'DESC')
            ->getQuery()
            ->getResult();

        $result = [];
        $coverage = $this->coverageTotalsByLineId($department);
        $costKinds = $this->costService->mainKindsForDepartment($department);
        foreach ($lines as $line) {
            if ($line instanceof ActivityGrossanlassProcurementLine) {
                $result[] = $this->lineToArray($line, $coverage, $costKinds);
            }
        }

        return $result;
    }

    /**
     * @param list<string> $wishLineIds
     *
     * @return array<string, mixed>
     */
    public function createLineFromWishes(Department $department, User $user, array $wishLineIds, array $data = []): array
    {
        $this->access->assertGrossanlassDepartment($department);
        if (!$this->access->canManageProcurement($user, $department)) {
            throw new \RuntimeException('Keine Berechtigung für Beschaffung');
        }

        $wishLineIds = array_values(array_unique(array_filter(array_map('strval', $wishLineIds))));
        $vehicles = $this->loadOpenVehicleNeeds($department, $data['vehicle_need_ids'] ?? []);
        if ($wishLineIds === [] && $vehicles === []) {
            throw new \InvalidArgumentException('Mindestens ein Wunsch oder Fahrzeug erforderlich');
        }

        $wishes = $wishLineIds === [] ? [] : $this->loadAndValidatePoolWishes($department, $wishLineIds);
        $this->assertCentralResponsibility($wishes);
        $this->assertCompatibleUnits($wishes);
        if (count($wishes) > 1 && trim((string) ($data['label'] ?? '')) === '') {
            throw new \InvalidArgumentException('Positionsname muss bei mehreren Wünschen bestätigt werden');
        }

        $line = new ActivityGrossanlassProcurementLine();
        $line->setDepartment($department);
        $line->setCreatedByUser($user);
        $line->setStatus(ActivityGrossanlassProcurementLine::STATUS_BEDARF);
        $line->setSource(ActivityGrossanlassProcurementLine::SOURCE_FROM_WISH);
        $line->setSelfOrganized(false);

        $this->runBundling(function () use ($line, $wishes, $vehicles, $department, $user, $data): void {
            $this->lockAndRecheckTargets($wishes, $vehicles);
            if ($wishes !== []) {
                $this->applyWishAggregation($line, $wishes, $data);
                $line->setQuantityUnit($wishes[0]->getQuantityUnit());
                $this->addVehicleQuantity($line, count($vehicles), $data);
                if ($vehicles !== []) {
                    $this->mixVehicleKind($line);
                }
            } else {
                $this->applyVehicleAggregation($line, $vehicles, $data);
            }
            // Kategorie des Wunsches als Vorschlag, falls die Anfrage keine mitgibt.
            if (!array_key_exists('category_id', $data) && $wishes !== [] && $wishes[0]->getCategory() !== null) {
                $data['category_id'] = $wishes[0]->getCategory()->getId();
            }
            $this->applyCategory($line, $department, $data);
            $this->applySupplyFromKind($line, (string) ($data['cost_kind'] ?? 'loan'));

            $this->entityManager->persist($line);
            foreach ($wishes as $wish) {
                $link = new ActivityGrossanlassProcurementLineWish();
                $link->setProcurementLine($line);
                $link->setWishLine($wish);
                $this->entityManager->persist($link);
            }
            $this->attachVehicleNeeds($line, $vehicles);

            $this->entityManager->flush();
            $this->syncLinkedWishStatus($line, $user);
            $this->costService->ensureMainForLine($line, $data);
            $this->entityManager->flush();
        });

        return $this->lineToArray($line);
    }

    /**
     * Direkt-Bedarf ohne Wunsch (Ressort self-organized, MW-freigegeben).
     *
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    public function createLineDirect(Department $department, User $user, array $data = []): array
    {
        $this->access->assertGrossanlassDepartment($department);

        $groupId = trim((string) ($data['group_id'] ?? ''));
        if ($groupId === '') {
            throw new \InvalidArgumentException('Ressort ist erforderlich');
        }
        $group = $this->findGroupInDepartment($department, $groupId);
        if (!$this->access->canProcureInGroup($user, $department, $group)) {
            throw new \RuntimeException('Keine Berechtigung für Direkt-Beschaffung in diesem Ressort');
        }

        $label = trim((string) ($data['label'] ?? ''));
        if ($label === '') {
            throw new \InvalidArgumentException('Bezeichnung ist erforderlich');
        }
        $location = trim((string) ($data['location'] ?? ''));
        if ($location === '') {
            throw new \InvalidArgumentException('Ort ist erforderlich');
        }
        $quantity = max(1, (int) ($data['quantity'] ?? 1));
        $wishKind = trim((string) ($data['wish_kind'] ?? 'material'));
        if (!in_array($wishKind, ['material', 'fahrzeug', 'beides'], true)) {
            $wishKind = 'material';
        }

        $line = new ActivityGrossanlassProcurementLine();
        $line->setDepartment($department);
        $line->setGroup($group);
        $line->setLabel($label);
        $line->setQuantity($quantity);
        $line->setLocation($location);
        $line->setWishKind($wishKind);
        $line->setNotes(trim((string) ($data['notes'] ?? '')) ?: null);
        $need = strtolower(trim((string) ($data['pickup_need'] ?? '')));
        if (!in_array($need, ['can', 'must'], true)) {
            $need = '';
        }
        $place = trim((string) ($data['pickup_place'] ?? ''));
        $line->setPickupNeed($need !== '' ? $need : null);
        $line->setPickupPlace($place !== '' ? mb_substr($place, 0, 255) : null);
        if (array_key_exists('return_needed', $data)) {
            $line->setReturnNeeded(filter_var($data['return_needed'], FILTER_VALIDATE_BOOLEAN));
        }
        if (array_key_exists('quantity_unit', $data)) {
            $line->setQuantityUnit((string) $data['quantity_unit']);
        }
        $line->setCreatedByUser($user);
        $line->setStatus(ActivityGrossanlassProcurementLine::STATUS_BEDARF);
        $line->setSource(ActivityGrossanlassProcurementLine::SOURCE_DIRECT);
        $line->setSelfOrganized(true);
        $this->applyOrganizer($department, $line, $data);
        $this->applyCategory($line, $department, $data);
        $this->applySupplyFromKind($line, (string) ($data['cost_kind'] ?? 'loan'));

        $this->entityManager->persist($line);
        $this->costService->ensureMainForLine($line, $data);
        $this->entityManager->flush();

        return $this->lineToArray($line);
    }

    /**
     * Organisator der selbst organisierten Position: Ressort oder Bereich im Anlass (Standard: das eigene Ressort),
     * optional eine Person, die Mitglied des Anlasses ist und ein Ressort braucht.
     *
     * @param array<string, mixed> $data
     */
    private function applyOrganizer(Department $department, ActivityGrossanlassProcurementLine $line, array $data): void
    {
        $groupId = trim((string) ($data['organizer_group_id'] ?? ''));
        $group = $groupId === '' ? $line->getGroup() : $this->findGroupInDepartment($department, $groupId);
        $userId = trim((string) ($data['organizer_user_id'] ?? ''));
        if ($userId !== '' && $this->entityManager->getRepository(\App\Entity\Membership::class)->findOneBy(['userId' => $userId, 'departmentId' => $department->getId()]) === null) {
            throw new \InvalidArgumentException('Organisator muss Mitglied des Anlasses sein');
        }
        $line->setOrganizer($group->getId(), $userId !== '' ? $userId : null);
    }

    /**
     * Organisator für die Anzeige: eigener Eintrag, sonst der des ersten verknüpften Wunsches.
     *
     * @return array{group_id: string, group_name: string, user_id: string|null, user_name: string|null}|null
     */
    private function organizerOf(ActivityGrossanlassProcurementLine $line): ?array
    {
        $groupId = $line->getOrganizerGroupId();
        $userId = $line->getOrganizerUserId();
        if ($groupId === null) {
            $row = $this->entityManager->getConnection()->fetchAssociative(
                'SELECT w.organizer_group_id, w.organizer_user_id FROM activity_grossanlass_procurement_line_wish l
                 JOIN activity_grossanlass_wish_line w ON w.id = l.wish_line_id
                 WHERE l.procurement_line_id = ? AND w.organizer_group_id IS NOT NULL ORDER BY w.created_at LIMIT 1',
                [$line->getId()],
            );
            $groupId = $row ? (string) $row['organizer_group_id'] : null;
            $userId = $row && $row['organizer_user_id'] !== null ? (string) $row['organizer_user_id'] : null;
        }
        if ($groupId === null) {
            return null;
        }
        $group = $this->entityManager->getRepository(Group::class)->find($groupId);
        $user = $userId !== null ? $this->entityManager->getRepository(\App\Entity\User::class)->find($userId) : null;
        $profile = $user?->getProfile();

        return [
            'group_id' => $groupId,
            'group_name' => $group?->getName() ?? '',
            'user_id' => $userId,
            'user_name' => $profile !== null ? trim($profile->getFirstName() . ' ' . $profile->getLastName()) : null,
        ];
    }

    /**
     * Passt eine schon gebündelte Einzelposition an die offene Wunschmenge an.
     * Legt keine Position an — eingereichte Wünsche bleiben in der Bedarfsliste.
     */
    public function syncUncoveredWishDemand(Department $department, User $user, string $wishLineId): void
    {
        $wishLineId = trim($wishLineId);
        if ($wishLineId === '') {
            return;
        }
        $wish = $this->entityManager->getRepository(ActivityGrossanlassWishLine::class)->find($wishLineId);
        if (!$wish instanceof ActivityGrossanlassWishLine || !$this->wishBelongsToDepartment($wish, $department)) {
            return;
        }
        if ($wish->getRound()->getFormPurpose() !== ActivityGrossanlassRound::PURPOSE_MATERIAL_WISH) {
            return;
        }
        if ($wish->isSelfOrganized()) {
            $this->dropSelfOrganizedDemand($department, $user, $wish->getId());

            return;
        }

        $open = max(0, $wish->getQuantity() - $this->coveredQtyForWish($wishLineId));
        $link = $this->findWishLinkInDepartment($department, $wishLineId);
        $line = $link?->getProcurementLine();

        if ($line instanceof ActivityGrossanlassProcurementLine && !$this->canAutoAdjustDemandLine($line)) {
            return;
        }

        if ($open < 1) {
            if ($line instanceof ActivityGrossanlassProcurementLine) {
                $this->dropAutoDemandLine($line, $user);
            }

            return;
        }

        if (!$line instanceof ActivityGrossanlassProcurementLine) {
            return;
        }

        if ($line->getQuantity() !== $open) {
            $line->setQuantity($open);
            $line->touchUpdatedAt();
            $this->entityManager->flush();
        }
    }

    public function syncWishOrganization(Department $department, User $user, ActivityGrossanlassWishLine $wish): void
    {
        $this->syncUncoveredWishDemand($department, $user, $wish->getId());
    }

    private function dropSelfOrganizedDemand(Department $department, User $user, string $wishLineId): void
    {
        $link = $this->findWishLinkInDepartment($department, $wishLineId);
        $line = $link?->getProcurementLine();
        if ($line instanceof ActivityGrossanlassProcurementLine && $this->canAutoAdjustDemandLine($line)) {
            $this->dropAutoDemandLine($line, $user);
        }
    }

    private function coveredQtyForWish(string $wishLineId): int
    {
        $rows = $this->entityManager->getRepository(DepartmentGrossanlassEinsatz::class)
            ->findBy([
                'wishLineId' => $wishLineId,
                'kind' => DepartmentGrossanlassEinsatz::KIND_EINSATZ,
            ]);
        $sum = 0;
        foreach ($rows as $row) {
            if ($row instanceof DepartmentGrossanlassEinsatz) {
                $sum += max(0, $row->getQty());
            }
        }

        return $sum;
    }

    private function canAutoAdjustDemandLine(ActivityGrossanlassProcurementLine $line): bool
    {
        if ($line->getStatus() !== ActivityGrossanlassProcurementLine::STATUS_BEDARF) {
            return false;
        }
        if ($line->getQuantityAsked() !== null) {
            return false;
        }
        if ($line->getSource() !== ActivityGrossanlassProcurementLine::SOURCE_FROM_WISH) {
            return false;
        }
        $links = $this->entityManager->getRepository(ActivityGrossanlassProcurementLineWish::class)
            ->findBy(['procurementLineId' => $line->getId()]);
        if (count($links) !== 1) {
            return false;
        }
        $quotes = $this->entityManager->getRepository(ActivityGrossanlassProcurementQuote::class)
            ->findBy(['procurementLine' => $line]);

        return $quotes === [];
    }

    private function dropAutoDemandLine(ActivityGrossanlassProcurementLine $line, User $user): void
    {
        $links = $this->entityManager->getRepository(ActivityGrossanlassProcurementLineWish::class)
            ->findBy(['procurementLineId' => $line->getId()]);
        foreach ($links as $link) {
            if ($link instanceof ActivityGrossanlassProcurementLineWish) {
                $this->releaseWishFromProcurement($link->getWishLine(), $user);
                $this->entityManager->remove($link);
            }
        }
        $this->entityManager->remove($line);
        $this->entityManager->flush();
    }

    /**
     * Wunsch bleibt «eingereicht», bis er gebündelt wird.
     * Automatisch angelegte Einzelpositionen ohne Kategorie und ohne Offerte lösen sich wieder auf.
     */
    private function releaseSubmittedWishLines(Department $department, User $user): void
    {
        $lines = $this->entityManager->getRepository(ActivityGrossanlassProcurementLine::class)
            ->findBy([
                'departmentId' => $department->getId(),
                'status' => ActivityGrossanlassProcurementLine::STATUS_BEDARF,
                'source' => ActivityGrossanlassProcurementLine::SOURCE_FROM_WISH,
            ]);

        foreach ($lines as $line) {
            if (!$line instanceof ActivityGrossanlassProcurementLine) {
                continue;
            }
            if (!$this->isPrematureDemandLine($line)) {
                continue;
            }
            $this->dropAutoDemandLine($line, $user);
        }
    }

    private function isPrematureDemandLine(ActivityGrossanlassProcurementLine $line): bool
    {
        if ($line->getQuantityAsked() !== null || $line->getCategory() !== null) {
            return false;
        }
        $quotes = $this->entityManager->getRepository(ActivityGrossanlassProcurementQuote::class)
            ->findBy(['procurementLine' => $line]);
        if ($quotes !== []) {
            return false;
        }
        if ($this->loadVehiclesForLine($line) !== []) {
            return false;
        }

        $links = $this->entityManager->getRepository(ActivityGrossanlassProcurementLineWish::class)
            ->findBy(['procurementLineId' => $line->getId()]);
        if (count($links) > 1) {
            return false;
        }
        foreach ($links as $link) {
            if (!$link instanceof ActivityGrossanlassProcurementLineWish) {
                continue;
            }
            if ($link->getWishLine()->getStatus() !== ActivityGrossanlassWishLine::STATUS_REQUESTED) {
                return false;
            }
        }

        return true;
    }

    /**
     * Bündeln in einer Transaktion. Ein Wunsch gehört höchstens einer Position (Unique-Index `uniq_gplw_wish`):
     * eine parallel gewonnene Zuordnung meldet sich hier als fachlicher Fehler, nicht als Serverfehler.
     */
    private function runBundling(\Closure $work): void
    {
        try {
            $this->entityManager->wrapInTransaction($work);
        } catch (UniqueConstraintViolationException) {
            throw new \InvalidArgumentException('Wunsch ist bereits einer Beschaffungsposition zugeordnet');
        }
    }

    /**
     * Sperrt die zu bündelnden Wünsche und Fahrzeugbedarfe und prüft die Zuordnung in der Transaktion erneut,
     * damit zwei parallele Anfragen denselben Bedarf nicht beide übernehmen.
     *
     * @param list<ActivityGrossanlassWishLine>        $wishes
     * @param list<DepartmentGrossanlassVehicleNeed>   $vehicles
     */
    private function lockAndRecheckTargets(array $wishes, array $vehicles): void
    {
        foreach ($wishes as $wish) {
            $this->entityManager->lock($wish, LockMode::PESSIMISTIC_WRITE);
        }
        if ($wishes !== []) {
            $taken = (int) $this->entityManager->getRepository(ActivityGrossanlassProcurementLineWish::class)
                ->createQueryBuilder('pw')
                ->select('COUNT(pw.wishLineId)')
                ->where('pw.wishLineId IN (:ids)')
                ->setParameter('ids', array_map(static fn (ActivityGrossanlassWishLine $w) => $w->getId(), $wishes))
                ->getQuery()
                ->getSingleScalarResult();
            if ($taken > 0) {
                throw new \InvalidArgumentException('Wunsch ist bereits einer Beschaffungsposition zugeordnet');
            }
        }
        foreach ($vehicles as $vehicle) {
            $this->entityManager->refresh($vehicle, LockMode::PESSIMISTIC_WRITE);
            if ($vehicle->getProcurementLineId() !== null) {
                throw new \InvalidArgumentException('Fahrzeugbedarf ist bereits einer Beschaffungsposition zugeordnet');
            }
        }
    }

    /**
     * @param list<string> $wishLineIds
     *
     * @return array<string, mixed>
     */
    public function addWishesToLine(
        Department $department,
        User $user,
        string $lineId,
        array $wishLineIds,
        array $data = [],
    ): array {
        $this->access->assertGrossanlassDepartment($department);
        if (!$this->access->canManageProcurement($user, $department)) {
            throw new \RuntimeException('Keine Berechtigung für Beschaffung');
        }

        $line = $this->findLineInDepartment($department, $lineId);
        if (!in_array($line->getStatus(), [
            ActivityGrossanlassProcurementLine::STATUS_BEDARF,
            ActivityGrossanlassProcurementLine::STATUS_OFFERTE,
            ActivityGrossanlassProcurementLine::STATUS_BUDGETIERT,
        ], true)) {
            throw new \InvalidArgumentException('Position kann in diesem Status keinen Wunsch mehr aufnehmen');
        }
        $this->snapshotAskedIfNeeded($line);

        $wishLineIds = array_values(array_unique(array_filter(array_map('strval', $wishLineIds))));
        $vehicles = $this->loadOpenVehicleNeeds($department, $data['vehicle_need_ids'] ?? []);
        if ($wishLineIds === [] && $vehicles === []) {
            throw new \InvalidArgumentException('Mindestens ein Wunsch oder Fahrzeug erforderlich');
        }

        $newWishes = $wishLineIds === [] ? [] : $this->loadAndValidatePoolWishes($department, $wishLineIds);
        $existingWishes = $this->loadWishesForLine($line);
        $this->assertCentralResponsibility($newWishes);
        $this->assertCompatibleUnits([...$existingWishes, ...$newWishes]);
        $data = $this->guardManualQuantity($line, $existingWishes, $newWishes, count($vehicles), $data);
        // Die Position behält ihren eigenen Namen; das Hinzufügen eines Wunsches benennt sie nicht um.
        if (trim((string) ($data['label'] ?? '')) === '') {
            $data['label'] = $line->getLabel();
        }
        $allWishes = array_merge($existingWishes, $newWishes);

        $this->runBundling(function () use ($line, $newWishes, $allWishes, $vehicles, $department, $user, $data): void {
            $this->lockAndRecheckTargets($newWishes, $vehicles);
            foreach ($newWishes as $wish) {
                $link = new ActivityGrossanlassProcurementLineWish();
                $link->setProcurementLine($line);
                $link->setWishLine($wish);
                $this->entityManager->persist($link);
            }
            $this->attachVehicleNeeds($line, $vehicles);
            $allVehicles = $this->mergeVehicles($line, $vehicles);

            if ($allWishes !== []) {
                $this->applyWishAggregation($line, $allWishes, $data);
                $this->addVehicleQuantity($line, count($allVehicles), $data);
                if ($allVehicles !== []) {
                    $this->mixVehicleKind($line);
                }
            } elseif ($allVehicles !== []) {
                $this->applyVehicleAggregation($line, $allVehicles, $data);
            }
            $this->applyCategory($line, $department, $data);
            $line->touchUpdatedAt();
            $this->entityManager->flush();
            $this->syncLinkedWishStatus($line, $user);
            $this->entityManager->flush();
        });

        return $this->lineToArray($line);
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    public function updateLine(Department $department, User $user, string $lineId, array $data): array
    {
        $this->access->assertGrossanlassDepartment($department);
        if (!$this->access->canManageProcurement($user, $department)) {
            throw new \RuntimeException('Keine Berechtigung für Beschaffung');
        }

        $line = $this->findLineInDepartment($department, $lineId);
        $supplyOnly = array_key_exists('supply_mode', $data)
            && count(array_diff(array_keys($data), ['supply_mode'])) === 0;
        if (array_key_exists('supply_mode', $data)) {
            $mode = strtolower(trim((string) $data['supply_mode']));
            if (!in_array($mode, ActivityGrossanlassProcurementLine::SUPPLY_MODES, true)) {
                throw new \InvalidArgumentException('Ungültige Beschaffungsart');
            }
            $line->setSupplyMode($mode);
        }
        if ($supplyOnly) {
            $line->touchUpdatedAt();
            $this->entityManager->flush();

            return $this->lineToArray($line);
        }
        if (!in_array($line->getStatus(), [
            ActivityGrossanlassProcurementLine::STATUS_BEDARF,
            ActivityGrossanlassProcurementLine::STATUS_OFFERTE,
            ActivityGrossanlassProcurementLine::STATUS_BUDGETIERT,
        ], true)) {
            throw new \InvalidArgumentException('Position kann in diesem Status nicht mehr bearbeitet werden');
        }
        $quantityLocked = $line->getStatus() !== ActivityGrossanlassProcurementLine::STATUS_BEDARF
            || GrossanlassProcurementQuantityFreeze::isFrozen($line->getQuantityAsked());
        if (isset($data['quantity']) && $quantityLocked && (int) $data['quantity'] !== $line->getQuantity()) {
            throw new \InvalidArgumentException('Die Menge bleibt, solange eine Offerte oder Anfrage dazu besteht');
        }

        if (isset($data['label'])) {
            $label = trim((string) $data['label']);
            if ($label === '') {
                throw new \InvalidArgumentException('Bezeichnung darf nicht leer sein');
            }
            $line->setLabel($label);
        }
        if (isset($data['quantity']) && !$quantityLocked) {
            $qty = (int) $data['quantity'];
            if ($qty < 1) {
                throw new \InvalidArgumentException('Anzahl muss mindestens 1 sein');
            }
            $line->setQuantity($qty);
        }
        if (isset($data['location'])) {
            $line->setLocation(trim((string) $data['location']));
        }
        if (array_key_exists('notes', $data)) {
            $notes = trim((string) ($data['notes'] ?? ''));
            $line->setNotes($notes === '' ? null : $notes);
        }
        if (array_key_exists('pickup_need', $data) || array_key_exists('pickup_place', $data)) {
            $need = strtolower(trim((string) ($data['pickup_need'] ?? $line->getPickupNeed() ?? '')));
            if (!in_array($need, ['can', 'must'], true)) {
                $need = '';
            }
            $place = array_key_exists('pickup_place', $data)
                ? trim((string) ($data['pickup_place'] ?? ''))
                : (string) ($line->getPickupPlace() ?? '');
            $line->setPickupNeed($need !== '' ? $need : null);
            $line->setPickupPlace($place !== '' ? mb_substr($place, 0, 255) : null);
        }
        if (array_key_exists('return_needed', $data)) {
            $line->setReturnNeeded(filter_var($data['return_needed'], FILTER_VALIDATE_BOOLEAN));
        }
        if (array_key_exists('quantity_unit', $data)) {
            $line->setQuantityUnit((string) $data['quantity_unit']);
        }
        if (!empty($data['group_id'])) {
            $group = $this->findGroupInDepartment($department, (string) $data['group_id']);
            $line->setGroup($group);
        }
        $this->applyCategory($line, $department, $data);
        if (array_key_exists('cost_kind', $data)) {
            $kind = strtolower(trim((string) $data['cost_kind']));
            $this->costService->setMainKind($line, $kind);
            $this->applySupplyFromKind($line, $kind);
        }
        $this->syncLinkedWishStatus($line, $user);

        $line->touchUpdatedAt();
        $this->entityManager->flush();

        return $this->lineToArray($line);
    }

    private function applySupplyFromKind(ActivityGrossanlassProcurementLine $line, string $kind): void
    {
        $buy = in_array($kind, ['purchase', 'buy_resale'], true);
        $line->setSupplyMode($buy
            ? ActivityGrossanlassProcurementLine::SUPPLY_BUY
            : ActivityGrossanlassProcurementLine::SUPPLY_PARTNER);
    }

    /**
     * @param array<string, string>|null $costKinds
     */
    private function resolveCostKind(ActivityGrossanlassProcurementLine $line, ?array $costKinds): ?string
    {
        if (is_array($costKinds)) {
            return $costKinds[$line->getId()] ?? null;
        }

        return $this->costService->mainKindForLine($line);
    }

    public function deleteLine(Department $department, User $user, string $lineId): void
    {
        $this->access->assertGrossanlassDepartment($department);
        if (!$this->access->canManageProcurement($user, $department)) {
            throw new \RuntimeException('Keine Berechtigung für Beschaffung');
        }

        $line = $this->findLineInDepartment($department, $lineId);
        GrossanlassProcurementQuantityFreeze::assertMergeAllowed($line->getStatus(), $line->getQuantityAsked());
        if ($line->getStatus() !== ActivityGrossanlassProcurementLine::STATUS_BEDARF) {
            throw new \InvalidArgumentException('Position kann nur im Status «Bedarf» gelöscht werden');
        }

        $this->assertLineHasNoCharges($line, 'Position hat Zusagen oder Bestellungen und kann nicht gelöscht werden');
        $links = $this->entityManager->getRepository(ActivityGrossanlassProcurementLineWish::class)
            ->findBy(['procurementLineId' => $line->getId()]);
        foreach ($links as $link) {
            if ($link instanceof ActivityGrossanlassProcurementLineWish) {
                $this->releaseWishFromProcurement($link->getWishLine(), $user);
            }
            $this->entityManager->remove($link);
        }
        foreach ($this->loadVehiclesForLine($line) as $vehicle) {
            $vehicle->setProcurementLine(null);
        }
        $this->entityManager->remove($line);
        $this->entityManager->flush();
    }

    /**
     * Zusagen/Chargen verweisen mit `ON DELETE SET NULL` auf die Position; ein Löschen würde ihre Herkunft kappen.
     */
    private function assertLineHasNoCharges(ActivityGrossanlassProcurementLine $line, string $message): void
    {
        $hasCharge = $this->entityManager->getRepository(DepartmentGrossanlassCommitment::class)
            ->count(['procurementLineId' => $line->getId()]) > 0;
        if ($hasCharge || $this->entityManager->getRepository(ActivityGrossanlassProcurementOrder::class)->count(['procurementLineId' => $line->getId()]) > 0) {
            throw new \InvalidArgumentException($message);
        }
    }

    public function freezeAskedFromInquiry(Department $department, DepartmentGrossanlassInquiry $inquiry): void
    {
        if ($inquiry->getDepartmentId() !== $department->getId()) {
            return;
        }
        if ($inquiry->getStatus() === DepartmentGrossanlassInquiry::STATUS_VORSCHLAG) {
            return;
        }
        $categoryIds = $inquiry->getCategoryIds();
        if ($categoryIds === []) {
            return;
        }
        $idSet = array_flip($categoryIds);
        $lines = $this->entityManager->getRepository(ActivityGrossanlassProcurementLine::class)
            ->findBy(['departmentId' => $department->getId()]);
        foreach ($lines as $line) {
            if (!$line instanceof ActivityGrossanlassProcurementLine || $line->getQuantityAsked() !== null) {
                continue;
            }
            $catId = $line->getCategoryId();
            $parentId = $line->getCategory()?->getParentId();
            if ($catId !== null && isset($idSet[$catId])) {
                $this->rememberAskedSnapshot($line);
                $line->touchUpdatedAt();
                continue;
            }
            if ($parentId !== null && isset($idSet[$parentId])) {
                $this->rememberAskedSnapshot($line);
                $line->touchUpdatedAt();
            }
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listCategories(Department $department, User $user): array
    {
        $this->assertCanSeeCategories($department, $user);
        $this->categoryBootstrap->ensureForDepartment($department);

        return $this->listCategoryArrays($department);
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    public function createCategory(Department $department, User $user, array $data): array
    {
        $this->assertCanManageProcurement($department, $user);

        $name = $this->requireCategoryName($data['name'] ?? null);
        $parent = $this->resolveCategoryParent($department, $data['parent_id'] ?? null, null);
        if ($parent === null && ActivityGrossanlassProcurementCategory::isJsNameAlias($name)) {
            throw new \InvalidArgumentException('J+S ist eine feste Kategorie und kann nicht erneut angelegt werden');
        }
        $this->assertUniqueCategoryName($department, $name, $parent?->getId(), null);

        $category = new ActivityGrossanlassProcurementCategory();
        $category->setDepartment($department);
        $category->setParent($parent);
        $category->setName($name);
        $category->setKind(
            $parent !== null && $parent->getParentId() !== null
                ? ActivityGrossanlassProcurementCategory::KIND_ITEM
                : ActivityGrossanlassProcurementCategory::KIND_PACKAGE,
        );
        if (isset($data['sort_order'])) {
            $category->setSortOrder((int) $data['sort_order']);
        } else {
            $maxSort = 0;
            $parentId = $parent?->getId();
            foreach ($this->loadCategories($department) as $row) {
                if ($row->getParentId() !== $parentId) {
                    continue;
                }
                $maxSort = max($maxSort, $row->getSortOrder());
            }
            $category->setSortOrder($maxSort + 10);
        }

        $this->entityManager->persist($category);
        $this->entityManager->flush();

        return $this->categoryToArray($category);
    }

    /**
     * @param list<string> $names
     */
    public function ensureTopLevelCategories(Department $department, User $user, array $names): int
    {
        $this->assertCanManageProcurement($department, $user);
        $created = $this->categoryBootstrap->ensureForDepartment($department);
        $existing = [];
        $maxSort = 0;
        foreach ($this->loadCategories($department) as $row) {
            if ($row->getParentId() !== null) {
                continue;
            }
            $existing[mb_strtolower($row->getName(), 'UTF-8')] = true;
            $maxSort = max($maxSort, $row->getSortOrder());
        }
        foreach ($names as $raw) {
            try {
                $name = $this->requireCategoryName($raw);
            } catch (\InvalidArgumentException) {
                continue;
            }
            if (ActivityGrossanlassProcurementCategory::isJsNameAlias($name)) {
                continue;
            }
            $key = mb_strtolower($name, 'UTF-8');
            if (isset($existing[$key])) {
                continue;
            }
            $category = new ActivityGrossanlassProcurementCategory();
            $category->setDepartment($department);
            $category->setParent(null);
            $category->setName($name);
            $maxSort += 10;
            $category->setSortOrder($maxSort);
            $this->entityManager->persist($category);
            $existing[$key] = true;
            ++$created;
        }
        if ($created > 0) {
            $this->entityManager->flush();
        }

        return $created;
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    public function updateCategory(Department $department, User $user, string $categoryId, array $data): array
    {
        $this->assertCanManageProcurement($department, $user);

        $category = $this->findCategoryInDepartment($department, $categoryId);
        $this->assertSystemCategoryMutable($category, $data);

        if (isset($data['name'])) {
            $name = $this->requireCategoryName($data['name']);
            $parentId = array_key_exists('parent_id', $data)
                ? ($data['parent_id'] ? (string) $data['parent_id'] : null)
                : $category->getParentId();
            $this->assertUniqueCategoryName($department, $name, $parentId, $category->getId());
            $category->setName($name);
        }
        if (array_key_exists('parent_id', $data)) {
            $parent = $this->resolveCategoryParent($department, $data['parent_id'], $category);
            $this->assertUniqueCategoryName(
                $department,
                $category->getName(),
                $parent?->getId(),
                $category->getId(),
            );
            $category->setParent($parent);
        }
        if (isset($data['sort_order'])) {
            $category->setSortOrder((int) $data['sort_order']);
        }

        $category->touchUpdatedAt();
        $this->entityManager->flush();

        return $this->categoryToArray($category);
    }

    /**
     * @return array{lines: list<array<string, mixed>>, inquiries: list<array<string, mixed>>}
     */
    public function categoryUsage(Department $department, User $user, string $categoryId): array
    {
        $this->assertCanManageProcurement($department, $user);
        $category = $this->findCategoryInDepartment($department, $categoryId);

        return $this->collectCategoryUsage($department, $category);
    }

    /**
     * @return array{
     *     removed_ids: list<string>,
     *     from_paths: list<string>,
     *     to_path: string,
     *     inquiry_ids: list<string>
     * }
     */
    public function deleteCategory(
        Department $department,
        User $user,
        string $categoryId,
        ?string $reassignToId = null,
    ): array {
        $this->assertCanManageProcurement($department, $user);

        $category = $this->findCategoryInDepartment($department, $categoryId);
        if ($category->isSystemLocked()) {
            throw new \InvalidArgumentException('Die Kategorie J+S ist fest und kann nicht gelöscht werden');
        }

        $tree = $this->categoryTree($department, $category);
        $treeIds = array_map(static fn (ActivityGrossanlassProcurementCategory $row) => $row->getId(), $tree);
        $usage = $this->collectCategoryUsage($department, $category);
        $target = null;
        if ($usage['lines'] !== [] || $usage['inquiries'] !== []) {
            if ($reassignToId === null || $reassignToId === '') {
                throw new GrossanlassCategoryInUseException([
                    'code' => 'category_in_use',
                    'lines' => $usage['lines'],
                    'inquiries' => $usage['inquiries'],
                ]);
            }
            $target = $this->findCategoryInDepartment($department, $reassignToId);
            if (in_array($target->getId(), $treeIds, true)) {
                throw new \InvalidArgumentException('Zielkategorie darf nicht die zu löschende Kategorie sein');
            }
            $this->reassignCategoryUsage($department, $treeIds, $target);
        }

        $fromPaths = [];
        foreach ($tree as $row) {
            $path = $this->categoryPackagePath($row);
            if ($path !== '') {
                $fromPaths[] = $path;
            }
        }
        $inquiryIds = array_values(array_map(
            static fn (array $row): string => (string) $row['id'],
            $usage['inquiries'],
        ));
        $toPath = $target !== null ? $this->categoryPackagePath($target) : '';

        foreach ($tree as $row) {
            if ($row->getId() === $category->getId()) {
                continue;
            }
            $this->entityManager->remove($row);
        }
        $this->entityManager->remove($category);
        $this->entityManager->flush();

        return [
            'removed_ids' => $treeIds,
            'from_paths' => array_values(array_unique($fromPaths)),
            'to_path' => $toPath,
            'inquiry_ids' => $inquiryIds,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function getOverview(Department $department, User $user): array
    {
        $this->access->assertGrossanlassDepartment($department);
        if (!$this->access->canManageProcurement($user, $department)) {
            throw new \RuntimeException('Keine Berechtigung für Beschaffung');
        }

        $lines = $this->entityManager->getRepository(ActivityGrossanlassProcurementLine::class)
            ->createQueryBuilder('p')
            ->innerJoin('p.group', 'g')
            ->addSelect('g')
            ->leftJoin('p.category', 'c')
            ->addSelect('c')
            ->leftJoin('c.parent', 'cp')
            ->addSelect('cp')
            ->where('p.departmentId = :departmentId')
            ->setParameter('departmentId', $department->getId())
            ->getQuery()
            ->getResult();

        $sollChf = 0.0;
        $istChf = 0.0;
        $openQuotesCount = 0;
        $orderedNotReceivedCount = 0;
        $byStatus = [];
        /** @var array<string, array{group_id: string, group_name: string, soll_chf: float, ist_chf: float, line_count: int}> $byGroup */
        $byGroup = [];
        /** @var array<string, array{category_id: string|null, category_name: string|null, parent_id: string|null, parent_name: string|null, rahmen_chf: float|null, soll_chf: float, ist_chf: float, line_count: int}> $byCategory */
        $byCategory = [];

        foreach ($this->loadCategories($department) as $category) {
            $parent = $category->getParent();
            $byCategory[$category->getId()] = [
                'category_id' => $category->getId(),
                'category_name' => $category->getName(),
                'parent_id' => $parent?->getId(),
                'parent_name' => $parent?->getName(),
                'rahmen_chf' => $this->decimalToFloat($category->getRahmenChf()),
                'soll_chf' => 0.0,
                'ist_chf' => 0.0,
                'line_count' => 0,
            ];
        }

        foreach ($lines as $line) {
            if (!$line instanceof ActivityGrossanlassProcurementLine) {
                continue;
            }
            $status = $line->getStatus();
            $byStatus[$status] = ($byStatus[$status] ?? 0) + 1;

            $groupId = $line->getGroupId();
            if (!isset($byGroup[$groupId])) {
                $byGroup[$groupId] = [
                    'group_id' => $groupId,
                    'group_name' => $line->getGroup()->getName(),
                    'soll_chf' => 0.0,
                    'ist_chf' => 0.0,
                    'line_count' => 0,
                ];
            }
            $byGroup[$groupId]['line_count']++;

            $categoryKey = $line->getCategoryId() ?? '_uncategorized';
            if (!isset($byCategory[$categoryKey])) {
                $category = $line->getCategory();
                $parent = $category?->getParent();
                $byCategory[$categoryKey] = [
                    'category_id' => $category?->getId(),
                    'category_name' => $category?->getName(),
                    'parent_id' => $parent?->getId(),
                    'parent_name' => $parent?->getName(),
                    'rahmen_chf' => $this->decimalToFloat($category?->getRahmenChf()),
                    'soll_chf' => 0.0,
                    'ist_chf' => 0.0,
                    'line_count' => 0,
                ];
            }
            $byCategory[$categoryKey]['line_count']++;

            $selectedQuote = $this->findSelectedQuote($line);
            if ($selectedQuote !== null) {
                $amount = (float) $selectedQuote->getAmountChf();
                $sollChf += $amount;
                $byGroup[$groupId]['soll_chf'] += $amount;
                $byCategory[$categoryKey]['soll_chf'] += $amount;
            }

            $cost = 0.0;
            $activeOrders = $this->movements->activeOrders($line);
            $order = $activeOrders[0] ?? null;
            foreach ($activeOrders as $activeOrder) {
                $cost += (float) $activeOrder->getCostChf();
            }
            if ($cost > 0.0) {
                $istChf += $cost;
                $byGroup[$groupId]['ist_chf'] += $cost;
                $byCategory[$categoryKey]['ist_chf'] += $cost;
            }

            $quotes = $this->loadQuotesForLine($line);
            $hasSelected = $selectedQuote !== null;
            if ($quotes !== [] && !$hasSelected && in_array($status, [
                ActivityGrossanlassProcurementLine::STATUS_BEDARF,
                ActivityGrossanlassProcurementLine::STATUS_OFFERTE,
            ], true)) {
                ++$openQuotesCount;
            }

            if ($order !== null && !in_array($status, [
                ActivityGrossanlassProcurementLine::STATUS_ERHALTEN,
            ], true)) {
                ++$orderedNotReceivedCount;
            }
        }

        $ledger = $this->costService->buildLedgerOverview($department, $user);
        $ledger['totals']['open_quotes_count'] = $openQuotesCount;
        $ledger['totals']['ordered_not_received_count'] = $orderedNotReceivedCount;
        $ledger['by_status'] = $byStatus;

        return $ledger;
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    public function saveFinance(Department $department, User $user, array $data): array
    {
        $this->assertCanManageProcurement($department, $user);

        if (array_key_exists('rahmen_chf', $data)) {
            $this->costService->upsertBudget($department, $user, [
                'payer_group_id' => null,
                'rahmen_chf' => $data['rahmen_chf'],
            ]);
        }

        $payerBudgets = $data['payer_budgets'] ?? null;
        if (is_array($payerBudgets)) {
            foreach ($payerBudgets as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $this->costService->upsertBudget($department, $user, [
                    'payer_group_id' => $row['payer_group_id'] ?? null,
                    'rahmen_chf' => $row['rahmen_chf'] ?? null,
                ]);
            }
        }

        $categoryRows = $data['categories'] ?? null;
        if (is_array($categoryRows)) {
            foreach ($categoryRows as $row) {
                if (!is_array($row) || !isset($row['category_id'])) {
                    continue;
                }
                $category = $this->findCategoryInDepartment($department, (string) $row['category_id']);
                if (array_key_exists('rahmen_chf', $row)) {
                    $category->setRahmenChf($this->parseOptionalAmountChf($row['rahmen_chf']));
                    $category->touchUpdatedAt();
                }
            }
        }

        $this->entityManager->flush();

        return $this->getOverview($department, $user);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listAllLines(Department $department, User $user, ?string $statusFilter = null, ?string $scope = null): array
    {
        $this->access->assertGrossanlassDepartment($department);
        $groupScope = $this->access->resolveProcurementGroupScope($user, $department);
        if ($groupScope !== null && $groupScope === []) {
            throw new \RuntimeException('Keine Berechtigung für Beschaffung');
        }

        $qb = $this->entityManager->getRepository(ActivityGrossanlassProcurementLine::class)
            ->createQueryBuilder('p')
            ->innerJoin('p.group', 'g')
            ->addSelect('g')
            ->leftJoin('p.category', 'c')
            ->addSelect('c')
            ->leftJoin('c.parent', 'cp')
            ->addSelect('cp')
            ->where('p.departmentId = :departmentId')
            ->setParameter('departmentId', $department->getId())
            ->orderBy('p.updatedAt', 'DESC');

        if ($statusFilter !== null && $statusFilter !== '') {
            $qb->andWhere('p.status = :status')->setParameter('status', $statusFilter);
        }

        if ($groupScope !== null) {
            $qb->andWhere('p.groupId IN (:groupIds)')->setParameter('groupIds', $groupScope);
            if ($scope === 'own' || $scope === 'direct') {
                $qb->andWhere('p.source = :directSource')
                    ->andWhere('p.selfOrganized = true')
                    ->setParameter('directSource', ActivityGrossanlassProcurementLine::SOURCE_DIRECT);
            }
        }
        if ($scope !== 'own' && $scope !== 'direct') {
            $qb->andWhere('p.selfOrganized = false');
        }

        $lines = $qb->getQuery()->getResult();
        $result = [];
        $coverage = $this->coverageTotalsByLineId($department);
        $costKinds = $this->costService->mainKindsForDepartment($department);
        foreach ($lines as $line) {
            if ($line instanceof ActivityGrossanlassProcurementLine) {
                $result[] = $this->lineToArray($line, $coverage, $costKinds);
            }
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    public function createQuote(Department $department, User $user, string $lineId, array $data): array
    {
        $line = $this->requireLineForProcurement($department, $user, $lineId);
        $this->assertLineAllowsQuoteEdit($line);

        $supplierAddress = null;
        if (!empty($data['supplier_address_id'])) {
            $supplierAddress = $this->findSupplierAddressInDepartment($department, (string) $data['supplier_address_id']);
        }

        $supplier = trim((string) ($data['supplier'] ?? ''));
        if ($supplier === '' && $supplierAddress !== null) {
            $supplier = $this->supplierDisplayName($supplierAddress);
        }
        if ($supplier === '') {
            throw new \InvalidArgumentException('Lieferant ist erforderlich');
        }
        $amount = $this->parseAmountChf($data['amount_chf'] ?? null);

        $quote = new ActivityGrossanlassProcurementQuote();
        $quote->setProcurementLine($line);
        $quote->setSupplier($supplier);
        if ($supplierAddress !== null) {
            $quote->setSupplierAddress($supplierAddress);
        }
        $quote->setAmountChf(number_format($amount, 2, '.', ''));
        $notes = trim((string) ($data['notes'] ?? ''));
        $quote->setNotes($notes === '' ? null : $notes);
        $this->applyQuoteSchedule($quote, $data);
        $this->applyQuoteInquiry($quote, $department, $data);

        $this->entityManager->persist($quote);

        if ($line->getStatus() === ActivityGrossanlassProcurementLine::STATUS_BEDARF) {
            $line->setStatus(ActivityGrossanlassProcurementLine::STATUS_OFFERTE);
        }
        $line->touchUpdatedAt();
        $this->entityManager->flush();

        return $this->quoteToArray($quote, $department);
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    public function updateQuote(Department $department, User $user, string $lineId, string $quoteId, array $data): array
    {
        $line = $this->requireLineForProcurement($department, $user, $lineId);
        $quote = $this->findQuoteInLine($line, $quoteId);
        $this->assertLineAllowsQuoteEdit($line);

        if (array_key_exists('supplier_address_id', $data)) {
            $addressId = trim((string) ($data['supplier_address_id'] ?? ''));
            if ($addressId === '') {
                $quote->setSupplierAddress(null);
            } else {
                $quote->setSupplierAddress($this->findSupplierAddressInDepartment($department, $addressId));
            }
        }

        if (isset($data['supplier'])) {
            $supplier = trim((string) $data['supplier']);
            if ($supplier === '' && $quote->getSupplierAddress() !== null) {
                $supplier = $this->supplierDisplayName($quote->getSupplierAddress());
            }
            if ($supplier === '') {
                throw new \InvalidArgumentException('Lieferant ist erforderlich');
            }
            $quote->setSupplier($supplier);
        } elseif ($quote->getSupplierAddress() !== null && trim($quote->getSupplier()) === '') {
            $quote->setSupplier($this->supplierDisplayName($quote->getSupplierAddress()));
        }
        if (array_key_exists('amount_chf', $data)) {
            $amount = $this->parseAmountChf($data['amount_chf']);
            $quote->setAmountChf(number_format($amount, 2, '.', ''));
        }
        if (array_key_exists('notes', $data)) {
            $notes = trim((string) ($data['notes'] ?? ''));
            $quote->setNotes($notes === '' ? null : $notes);
        }
        $this->applyQuoteSchedule($quote, $data);
        $this->applyQuoteInquiry($quote, $department, $data);

        $quote->touchUpdatedAt();
        $line->touchUpdatedAt();
        $this->entityManager->flush();

        return $this->quoteToArray($quote, $department);
    }

    public function deleteQuote(Department $department, User $user, string $lineId, string $quoteId): void
    {
        $line = $this->requireLineForProcurement($department, $user, $lineId);
        $quote = $this->findQuoteInLine($line, $quoteId);
        $this->assertLineAllowsQuoteEdit($line);

        if ($quote->isSelected()) {
            throw new \InvalidArgumentException('Gewählte Offerte kann nicht gelöscht werden');
        }
        if ($this->entityManager->getRepository(ActivityGrossanlassProcurementOrder::class)->count(['quoteId' => $quote->getId()]) > 0) {
            throw new \InvalidArgumentException('Offerte ist Grundlage einer Bestellung und kann nicht gelöscht werden');
        }

        $pdfFilename = $quote->getPdfFilename();
        $departmentId = $department->getId() ?? '';

        $this->entityManager->remove($quote);
        $line->touchUpdatedAt();
        $this->entityManager->flush();

        if ($pdfFilename !== null && $pdfFilename !== '') {
            $this->quoteStorage->deleteFile($departmentId, $quoteId, $pdfFilename);
        }

        $this->syncLineStatusAfterQuoteChange($line);
    }

    /**
     * @return array<string, mixed>
     */
    public function uploadQuotePdf(
        Department $department,
        User $user,
        string $lineId,
        string $quoteId,
        UploadedFile $file,
    ): array {
        $line = $this->requireLineForProcurement($department, $user, $lineId);
        $quote = $this->findQuoteInLine($line, $quoteId);
        $this->assertLineAllowsQuoteEdit($line);

        $departmentId = $department->getId() ?? '';
        $previousFilename = $quote->getPdfFilename();

        $stored = $this->quoteStorage->store($department, $quote, $user, $file);
        $quote->setPdfFilename($stored['filename']);
        $quote->touchUpdatedAt();
        $line->touchUpdatedAt();
        $this->entityManager->flush();

        if ($previousFilename !== null && $previousFilename !== '' && $previousFilename !== $stored['filename']) {
            $this->quoteStorage->deleteFile($departmentId, $quoteId, $previousFilename);
        }

        return $this->quoteToArray($quote, $department);
    }

    /**
     * @return array<string, mixed>
     */
    public function extractContactFromQuotePdf(Department $department, User $user, UploadedFile $file): array
    {
        $this->access->assertGrossanlassDepartment($department);
        if (!$this->access->userHasProcurementDelegateSomewhere($user, $department)) {
            throw new \RuntimeException('Keine Berechtigung für Beschaffung');
        }

        return $this->quotePdfText->extractFromUploadedFile($file);
    }

    public function resolveQuotePdfPath(Department $department, User $user, string $quoteId, string $filename): string
    {
        $this->access->assertGrossanlassDepartment($department);
        if (!$this->access->canManageProcurement($user, $department)) {
            throw new \RuntimeException('Keine Berechtigung für Beschaffung');
        }

        $quote = $this->entityManager->getRepository(ActivityGrossanlassProcurementQuote::class)->find($quoteId);
        if (!$quote instanceof ActivityGrossanlassProcurementQuote) {
            throw new \InvalidArgumentException('Offerte nicht gefunden');
        }

        $line = $quote->getProcurementLine();
        if ($line->getDepartmentId() !== $department->getId()) {
            throw new \InvalidArgumentException('Offerte nicht gefunden');
        }

        if ($quote->getPdfFilename() !== $filename) {
            throw new \InvalidArgumentException('PDF nicht gefunden');
        }

        return $this->quoteStorage->resolveFilePath($department->getId() ?? '', $quoteId, $filename);
    }

    /**
     * @return array<string, mixed>
     */
    public function selectQuote(Department $department, User $user, string $lineId, string $quoteId): array
    {
        $this->assertCanManageProcurement($department, $user);
        $line = $this->findLineInDepartment($department, $lineId);
        $quote = $this->findQuoteInLine($line, $quoteId);
        $this->assertLineAllowsQuoteEdit($line);

        foreach ($this->loadQuotesForLine($line) as $existing) {
            $existing->setSelected($existing->getId() === $quote->getId());
            $existing->touchUpdatedAt();
        }

        if (in_array($line->getStatus(), [
            ActivityGrossanlassProcurementLine::STATUS_BEDARF,
            ActivityGrossanlassProcurementLine::STATUS_OFFERTE,
        ], true)) {
            $line->setStatus(ActivityGrossanlassProcurementLine::STATUS_BUDGETIERT);
        }
        $line->touchUpdatedAt();
        $this->applyQuoteLogisticsToLine($line, $quote);
        $this->costService->syncFromSelectedQuote($line, $quote);
        $this->entityManager->flush();

        return $this->lineToArray($line);
    }

    private function applyQuoteLogisticsToLine(
        ActivityGrossanlassProcurementLine $line,
        ActivityGrossanlassProcurementQuote $quote,
    ): void {
        $mode = $quote->getInboundMode();
        if ($mode === 'pickup') {
            $line->setPickupNeed('must');
        } elseif ($mode === 'delivery') {
            $line->setPickupNeed(null);
            $line->setPickupPlace(null);
        }
        $line->setReturnNeeded($quote->isReturnNeeded());
    }

    /**
     * Kompatibilität: ändert die einzige aktive Bestellung der Position oder legt die erste an.
     * Bei mehreren Bestellungen ist `order_id` erforderlich ({@see createOrder}, {@see updateOrder}).
     *
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    public function upsertOrder(Department $department, User $user, string $lineId, array $data): array
    {
        $this->assertCanManageProcurement($department, $user);
        $line = $this->findLineInDepartment($department, $lineId);
        $active = $this->movements->activeOrders($line);
        $orderId = trim((string) ($data['order_id'] ?? ''));
        if ($orderId === '' && count($active) > 1) {
            throw new \InvalidArgumentException('Die Position hat mehrere Bestellungen: bitte die Bestellung angeben');
        }
        if ($orderId === '' && count($active) === 1) {
            $orderId = $active[0]->getId();
        }

        return $orderId === ''
            ? $this->createOrder($department, $user, $lineId, $data)
            : $this->updateOrder($department, $user, $lineId, $orderId, $data);
    }

    /**
     * Neue Bestellung (Teilmenge) einer Bedarfsposition. Grundlage ist eine Offerte (`quote_id`) oder eine
     * telefonische/mündliche Absprache ohne Offerte (`supplier`). Jede Bestellung erzeugt ihre eigene Kauf-Charge.
     *
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    public function createOrder(Department $department, User $user, string $lineId, array $data): array
    {
        $this->assertCanManageProcurement($department, $user);
        $line = $this->findLineInDepartment($department, $lineId);

        return $this->saveOrder($department, $user, $line, null, $data);
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    public function updateOrder(Department $department, User $user, string $lineId, string $orderId, array $data): array
    {
        $this->assertCanManageProcurement($department, $user);
        $line = $this->findLineInDepartment($department, $lineId);
        $order = $this->findOrderInLine($line, $orderId);
        if ($order->isCancelled()) {
            throw new \InvalidArgumentException('Stornierte Bestellung kann nicht geändert werden');
        }

        return $this->saveOrder($department, $user, $line, $order, $data);
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    private function saveOrder(
        Department $department,
        User $user,
        ActivityGrossanlassProcurementLine $line,
        ?ActivityGrossanlassProcurementOrder $order,
        array $data,
    ): array {
        // Offerte decken keinen Bedarf: erst die Bestellung (oder Zusage) tut das.
        $quote = null;
        $quoteId = trim((string) ($data['quote_id'] ?? ''));
        if ($quoteId !== '') {
            $quote = $this->findQuoteInLine($line, $quoteId);
        } elseif ($order === null && !array_key_exists('supplier', $data)) {
            $quote = $this->findSelectedQuote($line);
        } elseif ($order !== null) {
            $quote = $order->getQuote();
        }
        $supplier = trim((string) ($data['supplier'] ?? ($order?->getSupplier() ?? '')));
        if ($quote === null && $supplier === '') {
            throw new \InvalidArgumentException('Bitte eine Offerte wählen oder den Lieferanten angeben');
        }
        // Eine Offerte ist grundsätzlich Pflicht; ohne Offerte (z. B. Webshop) braucht es eine Begründung.
        $noQuoteReason = trim((string) ($data['no_quote_reason'] ?? ($order?->getNoQuoteReason() ?? '')));
        if ($quote === null && $noQuoteReason === '') {
            throw new \InvalidArgumentException('Ohne Offerte bitte den Grund angeben (z. B. Webshop mit sichtbarem Preis)');
        }
        if ($order !== null && array_key_exists('quote_id', $data) && $order->getQuoteId() !== ($quote?->getId())) {
            $received = ($charge = $this->movements->buyChargeForOrder($order)) !== null ? $this->movements->receivedQuantity($charge) : 0;
            if ($received > 0) {
                throw new \InvalidArgumentException('Die Grundlage einer Bestellung mit Wareneingang lässt sich nicht mehr wechseln');
            }
        }

        $cost = $this->parseAmountChf($data['cost_chf'] ?? ($order?->getCostChf()));

        // Bestellte Teilmenge: ohne Angabe der noch offene Bedarf, eine bestehende Bestellung behält ihre Menge.
        // Deckt die Menge zusammen mit allen anderen Quellen mehr als den Bedarf, braucht es eine bewusste Bestätigung.
        $ownCharge = $order !== null ? $this->movements->buyChargeForOrder($order) : null;
        $others = array_values(array_filter(
            $this->coverageTotalsByLineId($department)['charges'][$line->getId()] ?? [],
            static fn (array $c) => $ownCharge === null || $c['id'] !== $ownCharge->getId(),
        ));
        if (array_key_exists('quantity', $data) && $data['quantity'] !== null && $data['quantity'] !== '') {
            $orderQty = (int) $data['quantity'];
            if ($orderQty < 1) {
                throw new \InvalidArgumentException('Bestellmenge muss mindestens 1 sein');
            }
        } elseif ($order !== null) {
            $orderQty = $order->getQuantity() ?? $line->getQuantity();
        } else {
            $orderQty = max(1, GrossanlassProcurementQuantities::orderableQuantity($line->getQuantity(), $others));
        }
        // Nur neue oder geänderte Mengen prüfen: Kosten/Referenz einer bestehenden Bestellung bleiben immer änderbar.
        if ($order === null || $orderQty !== ($order->getQuantity() ?? $line->getQuantity())) {
            GrossanlassOvercoverageConfirmationRequiredException::assertWithin(
                $line->getQuantity(),
                GrossanlassProcurementQuantities::compute($line->getQuantity(), $others)['covered'],
                $orderQty,
                filter_var($data['confirm_overcoverage'] ?? false, FILTER_VALIDATE_BOOLEAN),
            );
        }
        if ($ownCharge !== null && $orderQty < $this->movements->receivedQuantity($ownCharge)) {
            throw new \InvalidArgumentException(sprintf(
                'Bestellmenge %d ist kleiner als die bereits erhaltene Menge %d',
                $orderQty,
                $this->movements->receivedQuantity($ownCharge),
            ));
        }

        // Freigrenze der Stammdaten: darüber gibt die Freigabeperson frei, sonst bleibt die Bestellung offen.
        $approval = $this->approvalFor($department, $user, $cost, $order);

        $inbound = array_key_exists('inbound_mode', $data) ? strtolower(trim((string) $data['inbound_mode'])) : null;
        if ($inbound !== null && $inbound !== '' && !in_array($inbound, ['pickup', 'delivery'], true)) {
            throw new \InvalidArgumentException('Ungültige Lieferart');
        }

        $this->entityManager->wrapInTransaction(function () use ($line, $order, $quote, $supplier, $noQuoteReason, $approval, $cost, $orderQty, $data, $inbound, $user, $department): void {
            $isNew = $order === null;
            if ($isNew) {
                $order = new ActivityGrossanlassProcurementOrder();
                $order->setProcurementLine($line);
                $this->entityManager->persist($order);
            }
            $order->setQuote($quote);
            $order->setBasisKind($quote !== null ? ActivityGrossanlassProcurementOrder::BASIS_QUOTE : ActivityGrossanlassProcurementOrder::BASIS_NO_QUOTE);
            $order->setNoQuoteReason($quote === null ? mb_substr($noQuoteReason, 0, 255) : null);
            if ($approval === 'pending') {
                $order->markPendingApproval();
            } elseif ($approval === 'approve') {
                $order->markApproved($user->getId());
            }
            $order->setSupplier($quote === null && $supplier !== '' ? $supplier : null);
            if (!empty($data['ordered_at'])) {
                $order->setOrderedAt(new \DateTime((string) $data['ordered_at']));
            }
            $order->setCostChf(number_format($cost, 2, '.', ''));
            $order->setQuantity($orderQty);
            $orderRef = trim((string) ($data['order_ref'] ?? ($isNew ? '' : (string) $order->getOrderRef())));
            $order->setOrderRef($orderRef === '' ? null : $orderRef);
            $notes = trim((string) ($data['notes'] ?? ($isNew ? '' : (string) $order->getNotes())));
            $order->setNotes($notes === '' ? null : $notes);
            if (array_key_exists('delivery_at', $data)) {
                $deliveryRaw = $data['delivery_at'];
                if ($deliveryRaw === null || $deliveryRaw === '') {
                    $order->setDeliveryAt(null);
                } else {
                    try {
                        $order->setDeliveryAt(new \DateTime((string) $deliveryRaw));
                    } catch (\Exception) {
                        throw new \InvalidArgumentException('Ungültiger Liefertermin');
                    }
                }
            }
            if ($inbound !== null) {
                $order->setInboundMode($inbound === '' ? null : $inbound);
            }
            if (array_key_exists('return_needed', $data)) {
                $order->setReturnNeeded($data['return_needed'] === null ? null : filter_var($data['return_needed'], FILTER_VALIDATE_BOOLEAN));
            }
            $order->touchUpdatedAt();

            // Die Grundlage-Offerte gilt damit als gewählt, falls noch keine gewählt ist.
            if ($quote !== null && $this->findSelectedQuote($line) === null) {
                $quote->setSelected(true);
                $quote->touchUpdatedAt();
                $this->applyQuoteLogisticsToLine($line, $quote);
            }
            $line->touchUpdatedAt();
            $this->entityManager->flush();
            if ($order->isPendingApproval()) {
                return; // Kosten und Verbindlichkeit entstehen erst mit der Freigabe
            }
            $this->applyConfirmedOrder($department, $user, $line, $order, $quote);
        });

        return $this->lineToArray($line);
    }

    private function applyConfirmedOrder(Department $department, User $user, ActivityGrossanlassProcurementLine $line, ActivityGrossanlassProcurementOrder $order, ?ActivityGrossanlassProcurementQuote $quote, bool $approvedByApprover = false): void
    {
        $this->costService->syncFromOrder($line, $order);
        $this->entityManager->flush();
        $this->commitmentService->ensureBuyChargeFromOrder($department, $user, $line, $order, $quote, $approvedByApprover);
        $this->movements->syncLineReceived($line);
        $this->entityManager->flush();
    }

    /**
     * 'none' (unter der Freigrenze, Stand unverändert), 'approve' (Freigabeperson bestellt selbst) oder 'pending'.
     * Eine schon freigegebene Bestellung bleibt es, solange der Betrag nicht steigt.
     */
    private function approvalFor(Department $department, User $user, float $cost, ?ActivityGrossanlassProcurementOrder $order): string
    {
        $config = $department->getGrossanlassConfig();
        $limit = $config?->getProcurementApprovalLimit();
        if ($limit === null || $cost <= (float) $limit) {
            return $order !== null && $order->isPendingApproval() ? 'approve' : 'none';
        }
        if ($config->getProcurementApproverUserId() === null) {
            throw new \InvalidArgumentException('Der Betrag liegt über der Freigrenze, aber in den Stammdaten ist keine Freigabeperson gewählt');
        }
        if ($config->getProcurementApproverUserId() === $user->getId()) {
            return 'approve';
        }
        if ($order !== null && !$order->isPendingApproval() && $cost <= (float) $order->getCostChf()) {
            return 'none';
        }

        return 'pending';
    }

    /**
     * Freigabe einer Bestellung über der Freigrenze: nur durch die Freigabeperson der Stammdaten.
     *
     * @return array<string, mixed>
     */
    public function approveOrder(Department $department, User $user, string $lineId, string $orderId): array
    {
        $line = $this->findLineInDepartment($department, $lineId);
        $order = $this->findOrderInLine($line, $orderId);
        if ($department->getGrossanlassConfig()?->getProcurementApproverUserId() !== $user->getId()) {
            throw new \RuntimeException('Nur die Freigabeperson der Stammdaten gibt Bestellungen über der Freigrenze frei');
        }
        if ($order->isCancelled() || !$order->isPendingApproval()) {
            throw new \InvalidArgumentException('Die Bestellung wartet nicht auf Freigabe');
        }
        $this->entityManager->wrapInTransaction(function () use ($department, $user, $line, $order): void {
            $order->markApproved($user->getId());
            $order->touchUpdatedAt();
            $this->applyConfirmedOrder($department, $user, $line, $order, $order->getQuote(), true);
        });

        return $this->lineToArray($line);
    }

    /**
     * Storno einer Bestellung. Nur ohne Wareneingang (erst per Gegenbuchung zurücknehmen) und ohne Zuteilung/Pack.
     * Bestellung und Charge bleiben mit Grund und Zeitpunkt als Historie erhalten; der Bedarf gilt wieder als offen.
     *
     * @return array<string, mixed>
     */
    public function cancelOrder(Department $department, User $user, string $lineId, string $orderId, string $reason): array
    {
        $this->assertCanManageProcurement($department, $user);
        $line = $this->findLineInDepartment($department, $lineId);
        $order = $this->findOrderInLine($line, $orderId);
        if ($order->isCancelled()) {
            throw new \InvalidArgumentException('Bestellung ist bereits storniert');
        }
        $reason = trim($reason);
        if ($reason === '') {
            throw new \InvalidArgumentException('Für das Storno ist ein Grund erforderlich');
        }
        $charge = $this->movements->buyChargeForOrder($order);
        if ($charge instanceof DepartmentGrossanlassCommitment) {
            if ($this->movements->receivedQuantity($charge) > 0) {
                throw new \InvalidArgumentException('Es sind Waren eingegangen: Wareneingang zuerst per Gegenbuchung korrigieren, dann stornieren');
            }
            if ($this->movements->usedQuantity($charge) > 0 || $charge->isPacked()) {
                throw new \InvalidArgumentException('Die Charge ist bereits zugeteilt oder gepackt: erst die Zuteilung aufheben');
            }
        }

        $this->entityManager->wrapInTransaction(function () use ($department, $user, $line, $order, $reason): void {
            $order->cancel($reason);
            $order->touchUpdatedAt();
            $this->entityManager->flush();
            $this->commitmentService->ensureBuyChargeFromOrder($department, $user, $line, $order, $order->getQuote());
            $this->costService->syncFromOrder($line, $order);
            $this->movements->syncLineReceived($line);
            $line->touchUpdatedAt();
            $this->entityManager->flush();
        });

        return $this->lineToArray($line);
    }

    /**
     * Wareneingang zu einer Bestellung der Position. Gebucht wird immer an der Charge dieser Bestellung,
     * also an der tatsächlichen Beschaffungsquelle. Varianten: `quantity` (diese Lieferung), `full` (Rest der
     * Bestellung) oder `allocations` (Gesamtstand, als Zuteilung auf Wünsche). Eine Verteilung auf Wünsche
     * geschieht nur bewusst über `allocations`.
     *
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    public function recordReceived(Department $department, User $user, string $lineId, array $data): array
    {
        $this->assertCanManageProcurement($department, $user);
        $line = $this->findLineInDepartment($department, $lineId);
        $active = $this->movements->activeOrders($line);
        if ($active === []) {
            throw new \InvalidArgumentException('Position muss zuerst bestellt sein');
        }
        $orderId = trim((string) ($data['order_id'] ?? ''));
        if ($orderId === '') {
            if (count($active) > 1) {
                throw new \InvalidArgumentException('Die Position hat mehrere Bestellungen: bitte die Bestellung angeben');
            }
            $order = $active[0];
        } else {
            $order = $this->findOrderInLine($line, $orderId);
            if ($order->isCancelled()) {
                throw new \InvalidArgumentException('Bestellung ist storniert');
            }
        }

        // Physische Wahrheit ist die Bewegung an der Kauf-Charge der Bestellung.
        $charge = $this->movements->buyChargeForOrder($order);
        if ($charge === null) {
            throw new \InvalidArgumentException('Zur Bestellung gibt es keine Charge');
        }

        $links = $this->loadWishLinksForLine($line);
        $allocations = null;
        $delta = null;
        if (isset($data['quantity'])) {
            $delta = (int) $data['quantity'];
        } elseif (!empty($data['full'])) {
            $delta = max(0, $charge->getQuantity() - $this->movements->receivedQuantity($charge));
        } else {
            if ($links === []) {
                throw new \InvalidArgumentException('Keine Grundeingaben verknüpft');
            }
            $byWishId = [];
            $allocations = [];
            foreach ($links as $link) {
                $byWishId[$link->getWishLineId()] = $link;
                $allocations[$link->getWishLineId()] = $link->getReceivedQuantity();
            }
            $rows = is_array($data['allocations'] ?? null) ? $data['allocations'] : [];
            foreach ($rows as $row) {
                if (!is_array($row)) {
                    continue;
                }
                $wishId = (string) ($row['wish_line_id'] ?? '');
                if ($wishId === '' || !isset($byWishId[$wishId])) {
                    throw new \InvalidArgumentException('Ungültige Grundeingabe in Verteilung');
                }
                $qty = (int) ($row['quantity'] ?? 0);
                if ($qty < 0) {
                    throw new \InvalidArgumentException('Menge darf nicht negativ sein');
                }
                if ($qty > $byWishId[$wishId]->getWishLine()->getQuantity()) {
                    throw new \InvalidArgumentException('Verteilte Menge überschreitet Wunschmenge');
                }
                $allocations[$wishId] = $qty;
            }
        }
        $note = trim((string) ($data['note'] ?? ''));
        // Vorabprüfung ohne Sperre (eine Ausnahme in der Transaktion schliesst den EntityManager); die Prüfung unter Sperre bleibt.
        if ($delta !== null) {
            GrossanlassChargeMovementService::assertReceivable(
                $charge->getQuantity(),
                $this->movements->receivedQuantity($charge),
                $delta,
            );
        }

        $this->entityManager->wrapInTransaction(function () use ($line, $charge, $delta, $allocations, $user, $note): void {
            $this->movements->lockCommitment($charge);
            $received = $this->movements->receivedQuantity($charge);
            if ($delta === null) {
                // Gesamtstand-Variante: die Summe der Zuteilung ist der neue Eingangsstand und darf nicht sinken.
                $target = array_sum($allocations);
                if ($target < $received) {
                    throw new \InvalidArgumentException(sprintf(
                        'Bereits %d erhalten — Wareneingang lässt sich nicht verringern, bitte per Gegenbuchung korrigieren',
                        $received,
                    ));
                }
                $delta = $target - $received;
            }
            if ($delta > 0) {
                $this->movements->recordReceived($charge, $delta, $user, null, $note !== '' ? $note : 'Erfasst in der Beschaffung');
            } elseif ($delta < 0) {
                throw new \InvalidArgumentException('Menge muss grösser als 0 sein');
            }
            $this->movements->syncLineReceived($line, $allocations);
            $line->touchUpdatedAt();
            $this->entityManager->flush();
        });

        return $this->lineToArray($line);
    }

    /**
     * @return array<string, mixed>
     */
    public function removeWishFromLine(Department $department, User $user, string $lineId, string $wishLineId): array
    {
        $line = $this->requireLineForProcurement($department, $user, $lineId);
        GrossanlassProcurementQuantityFreeze::assertMergeAllowed($line->getStatus(), $line->getQuantityAsked());
        if ($line->getStatus() !== ActivityGrossanlassProcurementLine::STATUS_BEDARF) {
            throw new \InvalidArgumentException('Position kann nur im Status «Bedarf» aufgeteilt werden');
        }

        $links = $this->loadWishLinksForLine($line);
        if (count($links) <= 1) {
            throw new \InvalidArgumentException('Mindestens ein Wunsch muss in der Position bleiben — zum Entfernen Position löschen');
        }

        $target = null;
        foreach ($links as $link) {
            if ($link->getWishLineId() === $wishLineId) {
                $target = $link;
                break;
            }
        }
        if ($target === null) {
            throw new \InvalidArgumentException('Wunsch nicht in dieser Position');
        }

        $this->releaseWishFromProcurement($target->getWishLine(), $user);
        $this->entityManager->remove($target);

        $remaining = array_filter($links, static fn ($l) => $l !== $target);
        $wishes = array_map(static fn ($l) => $l->getWishLine(), $remaining);
        $this->applyWishAggregation($line, $wishes, []);
        $line->touchUpdatedAt();
        $this->entityManager->flush();

        return $this->lineToArray($line);
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array{
     *     pool: list<array<string, mixed>>,
     *     lines: list<array<string, mixed>>,
     *     categories: list<array<string, mixed>>,
     *     suggestions: list<array<string, mixed>>
     * }
     */
    public function updateBedarfWish(Department $department, User $user, string $wishLineId, array $data): array
    {
        $this->access->assertGrossanlassDepartment($department);
        if (!$this->access->canManageProcurement($user, $department)) {
            throw new \RuntimeException('Keine Berechtigung für Beschaffung');
        }

        $wish = $this->entityManager->getRepository(ActivityGrossanlassWishLine::class)->find($wishLineId);
        if (!$wish instanceof ActivityGrossanlassWishLine) {
            throw new \InvalidArgumentException('Wunsch nicht gefunden');
        }
        if (!$this->wishBelongsToDepartment($wish, $department)) {
            throw new \InvalidArgumentException('Wunsch nicht gefunden');
        }

        $link = $this->findWishLinkInDepartment($department, $wishLineId);
        if ($link !== null) {
            $line = $link->getProcurementLine();
            if ($line->getStatus() !== ActivityGrossanlassProcurementLine::STATUS_BEDARF) {
                throw new \InvalidArgumentException('Grundeingabe kann nur bei Position im Status «Bedarf» bearbeitet werden');
            }
        }

        if ($link !== null
            && ($data['procurement_responsibility'] ?? null) === ActivityGrossanlassWishLine::RESPONSIBILITY_DEPARTMENT) {
            throw new \InvalidArgumentException('Wunsch ist bereits einer Beschaffungsposition zugeordnet; Ressortbeschaffung ist nicht möglich');
        }

        $this->wishService->updateWish($department, $user, $wish->getRoundId(), $wishLineId, $data);
        $this->applyWishCategory($wish, $department, $data);

        return $this->getBedarfOverview($department, $user);
    }

    /**
     * Setzt Beschaffungskategorie und/oder Beschaffungszuständigkeit für mehrere Materialwünsche (Batch).
     * Erzeugt nie eine Beschaffungsposition. Abweichende vorhandene Werte werden nur mit $overwrite = true überschrieben;
     * der Batch ist alles-oder-nichts.
     *
     * @param list<string> $wishLineIds
     *
     * @return array{
     *     pool: list<array<string, mixed>>,
     *     lines: list<array<string, mixed>>,
     *     categories: list<array<string, mixed>>,
     *     suggestions: list<array<string, mixed>>
     * }
     */
    public function categorizeBedarfWishes(
        Department $department,
        User $user,
        array $wishLineIds,
        ?string $categoryId,
        bool $overwrite = false,
        ?string $responsibility = null,
    ): array {
        $this->assertCanManageProcurement($department, $user);

        $wishLineIds = array_values(array_unique(array_filter($wishLineIds, 'is_string')));
        if ($wishLineIds === []) {
            throw new \InvalidArgumentException('Keine Wünsche ausgewählt');
        }
        $categoryId = $categoryId === null || $categoryId === '' ? null : $categoryId;
        if ($categoryId === null && $responsibility === null) {
            throw new \InvalidArgumentException('Kategorie oder Beschaffungszuständigkeit erforderlich');
        }
        if ($responsibility !== null && !in_array($responsibility, [
            ActivityGrossanlassWishLine::RESPONSIBILITY_DEPARTMENT,
            ActivityGrossanlassWishLine::RESPONSIBILITY_CENTRAL,
        ], true)) {
            throw new \InvalidArgumentException('Beschaffungszuständigkeit ist ungültig');
        }
        $category = $categoryId === null ? null : $this->findCategoryInDepartment($department, $categoryId);

        $wishes = [];
        $conflicts = 0;
        foreach ($wishLineIds as $wishId) {
            $wish = $this->entityManager->getRepository(ActivityGrossanlassWishLine::class)->find($wishId);
            if (!$wish instanceof ActivityGrossanlassWishLine || !$this->wishBelongsToDepartment($wish, $department)) {
                throw new \InvalidArgumentException('Wunsch nicht gefunden');
            }
            if ($wish->getRound()->getFormPurpose() !== ActivityGrossanlassRound::PURPOSE_MATERIAL_WISH) {
                throw new \InvalidArgumentException('Nur Materialwünsche können kategorisiert werden');
            }
            $link = $this->findWishLinkInDepartment($department, $wishId);
            if ($link !== null && $link->getProcurementLine()->getStatus() !== ActivityGrossanlassProcurementLine::STATUS_BEDARF) {
                throw new \InvalidArgumentException('Wunsch gehört zu einer Position, die nicht mehr im Status «Bedarf» ist');
            }
            if ($link !== null && $responsibility === ActivityGrossanlassWishLine::RESPONSIBILITY_DEPARTMENT) {
                throw new \InvalidArgumentException('Wunsch ist bereits einer Beschaffungsposition zugeordnet; Ressortbeschaffung ist nicht möglich');
            }
            $current = $wish->getCategory();
            if ($category !== null && $current !== null && $current->getId() !== $category->getId()) {
                ++$conflicts;
            }
            $currentResponsibility = $wish->getProcurementResponsibility();
            if ($responsibility !== null && $currentResponsibility !== null && $currentResponsibility !== $responsibility) {
                ++$conflicts;
            }
            $wishes[] = $wish;
        }

        if ($conflicts > 0 && !$overwrite) {
            throw new \InvalidArgumentException(sprintf(
                '%d Wünsche haben bereits eine andere Kategorie oder Zuständigkeit; Überschreiben muss bestätigt werden',
                $conflicts,
            ));
        }

        $this->entityManager->wrapInTransaction(static function () use ($wishes, $category, $responsibility): void {
            foreach ($wishes as $wish) {
                if ($category !== null) {
                    $wish->setCategory($category);
                }
                if ($responsibility !== null) {
                    $wish->setProcurementResponsibility($responsibility);
                }
            }
        });

        return $this->getBedarfOverview($department, $user);
    }

    /**
     * Ähnliche bestehende Beschaffungspositionen je Wunsch (nur Vorschlag, deterministisch).
     *
     * @param list<string> $wishLineIds
     *
     * @return array{matches: array<string, list<array<string, mixed>>>}
     */
    public function suggestLinesForWishes(Department $department, User $user, array $wishLineIds): array
    {
        $this->assertCanManageProcurement($department, $user);
        $wishLineIds = array_values(array_unique(array_filter($wishLineIds, 'is_string')));
        if ($wishLineIds === []) {
            throw new \InvalidArgumentException('Keine Wünsche ausgewählt');
        }

        $addable = array_values(array_filter(
            $this->listLines($department),
            static fn (array $l) => in_array($l['status'], [
                ActivityGrossanlassProcurementLine::STATUS_BEDARF,
                ActivityGrossanlassProcurementLine::STATUS_OFFERTE,
                ActivityGrossanlassProcurementLine::STATUS_BUDGETIERT,
            ], true),
        ));
        $linesById = [];
        foreach ($addable as $l) {
            $linesById[(string) $l['id']] = $l;
        }

        $matches = [];
        foreach ($wishLineIds as $wishId) {
            $wish = $this->entityManager->getRepository(ActivityGrossanlassWishLine::class)->find($wishId);
            if (!$wish instanceof ActivityGrossanlassWishLine || !$this->wishBelongsToDepartment($wish, $department)) {
                throw new \InvalidArgumentException('Wunsch nicht gefunden');
            }
            $entries = [];
            foreach (GrossanlassProcurementLineMatcher::match($this->wishToPoolArray($wish), $addable) as $hit) {
                $line = $linesById[$hit['line_id']];
                $entries[] = $hit + [
                    'label' => $line['label'],
                    'category_id' => $line['category_id'],
                    'category_name' => $line['category_name'],
                    'category_parent_name' => $line['category_parent_name'],
                    'quantity' => $line['quantity'],
                    'quantity_unit' => $line['quantity_unit'],
                    'cost_kind' => $line['cost_kind'],
                    'supply_mode' => $line['supply_mode'],
                    'status' => $line['status'],
                    'merge_frozen' => $line['merge_frozen'],
                ];
            }
            $matches[$wishId] = $entries;
        }

        return ['matches' => $matches];
    }

    /**
     * Zentrale Übernahme nur für eindeutig zentral zu beschaffende Wünsche.
     *
     * @param list<ActivityGrossanlassWishLine> $wishes
     */
    private function assertCentralResponsibility(array $wishes): void
    {
        foreach ($wishes as $wish) {
            $responsibility = $wish->getProcurementResponsibility();
            if ($responsibility === ActivityGrossanlassWishLine::RESPONSIBILITY_DEPARTMENT) {
                throw new \InvalidArgumentException(sprintf('«%s» wird vom Ressort selbst beschafft und nicht zentral übernommen', $wish->getLabel()));
            }
            if ($responsibility !== ActivityGrossanlassWishLine::RESPONSIBILITY_CENTRAL) {
                throw new \InvalidArgumentException(sprintf('Beschaffungszuständigkeit von «%s» ist noch nicht festgelegt', $wish->getLabel()));
            }
        }
    }

    /**
     * Es ist keine Einheiten-Umrechnung definiert: verschiedene Einheiten werden nie stillschweigend summiert.
     *
     * @param list<ActivityGrossanlassWishLine> $wishes
     */
    private function assertCompatibleUnits(array $wishes): void
    {
        $units = [];
        foreach ($wishes as $wish) {
            $units[mb_strtolower(trim($wish->getQuantityUnit()), 'UTF-8')] = $wish->getQuantityUnit();
        }
        if (count($units) > 1) {
            throw new \InvalidArgumentException(sprintf('Einheiten sind nicht kompatibel (%s); es ist keine Umrechnung definiert', implode(', ', array_values($units))));
        }
    }

    /**
     * Manuell festgelegte (Menge ≠ Summe der Wünsche) oder eingefrorene Mengen nur nach Bestätigung ändern.
     * Bei manueller, nicht eingefrorener Menge wird der neue Bedarf auf die manuelle Menge aufgeschlagen.
     *
     * @param list<ActivityGrossanlassWishLine> $existingWishes
     * @param list<ActivityGrossanlassWishLine> $newWishes
     * @param array<string, mixed>              $data
     *
     * @return array<string, mixed>
     */
    private function guardManualQuantity(
        ActivityGrossanlassProcurementLine $line,
        array $existingWishes,
        array $newWishes,
        int $newVehicleCount,
        array $data,
    ): array {
        $added = array_sum(array_map(static fn (ActivityGrossanlassWishLine $w) => $w->getQuantity(), $newWishes)) + $newVehicleCount;
        if ($added === 0) {
            return $data;
        }
        $source = array_sum(array_map(static fn (ActivityGrossanlassWishLine $w) => $w->getQuantity(), $existingWishes))
            + count($this->loadVehiclesForLine($line));
        $frozen = GrossanlassProcurementQuantityFreeze::isFrozen($line->getQuantityAsked());
        $manual = $line->getQuantity() !== $source;
        if (!$frozen && !$manual) {
            return $data;
        }
        if (($data['confirm_quantity_change'] ?? false) !== true) {
            throw new GrossanlassQuantityConfirmationRequiredException($line->getQuantity(), $source, $added, $frozen);
        }
        if ($frozen) {
            // Eingefrorene Menge wird nie automatisch oder per Übersteuerung geändert; die Abweichung bleibt sichtbar.
            unset($data['quantity']);

            return $data;
        }
        if (isset($data['quantity'])) {
            if ((int) $data['quantity'] < 1) {
                throw new \InvalidArgumentException('Anzahl muss mindestens 1 sein');
            }
        } else {
            $data['quantity'] = $line->getQuantity() + $added;
        }

        return $data;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function applyWishCategory(ActivityGrossanlassWishLine $wish, Department $department, array $data): void
    {
        if (!array_key_exists('category_id', $data)) {
            return;
        }
        $categoryId = $data['category_id'];
        $wish->setCategory(
            $categoryId === null || $categoryId === ''
                ? null
                : $this->findCategoryInDepartment($department, (string) $categoryId),
        );
        $this->entityManager->flush();
    }

    /**
     * @param list<string> $wishLineIds
     *
     * @return list<ActivityGrossanlassWishLine>
     */
    private function loadAndValidatePoolWishes(Department $department, array $wishLineIds): array
    {
        $bundledIds = array_flip($this->bundledWishLineIds($department));
        $wishes = [];

        foreach ($wishLineIds as $wishId) {
            if (isset($bundledIds[$wishId])) {
                throw new \InvalidArgumentException('Wunsch ist bereits einer Beschaffungsposition zugeordnet');
            }

            $wish = $this->entityManager->getRepository(ActivityGrossanlassWishLine::class)->find($wishId);
            if ($wish === null) {
                throw new \InvalidArgumentException('Wunsch nicht gefunden');
            }
            if (!$this->wishBelongsToDepartment($wish, $department)) {
                throw new \InvalidArgumentException('Wunsch gehört nicht zu diesem Grossanlass');
            }
            if ($wish->getRound()->getFormPurpose() !== ActivityGrossanlassRound::PURPOSE_MATERIAL_WISH) {
                throw new \InvalidArgumentException('Nur Materialwünsche gehören in den Bedarf-Pool');
            }
            $wishes[] = $wish;
        }

        return $wishes;
    }

    /**
     * @return list<string>
     */
    private function bundledWishLineIds(Department $department): array
    {
        $rows = $this->entityManager->getRepository(ActivityGrossanlassProcurementLineWish::class)
            ->createQueryBuilder('pw')
            ->select('pw.wishLineId')
            ->innerJoin('pw.procurementLine', 'p')
            ->where('p.departmentId = :departmentId')
            ->setParameter('departmentId', $department->getId())
            ->getQuery()
            ->getArrayResult();

        return array_map(static fn (array $r) => (string) $r['wishLineId'], $rows);
    }

    /**
     * @return list<ActivityGrossanlassWishLine>
     */
    private function loadWishesForLine(ActivityGrossanlassProcurementLine $line): array
    {
        $links = $this->entityManager->getRepository(ActivityGrossanlassProcurementLineWish::class)
            ->findBy(['procurementLineId' => $line->getId()]);

        $wishes = [];
        foreach ($links as $link) {
            if ($link instanceof ActivityGrossanlassProcurementLineWish) {
                $wishes[] = $link->getWishLine();
            }
        }

        return $wishes;
    }

    /**
     * @param list<ActivityGrossanlassWishLine> $wishes
     * @param array<string, mixed>            $overrides
     */
    private function applyWishAggregation(
        ActivityGrossanlassProcurementLine $line,
        array $wishes,
        array $overrides = [],
    ): void {
        if ($wishes === []) {
            throw new \InvalidArgumentException('Keine Wünsche zum Bündeln');
        }

        $first = $wishes[0];
        $totalQty = array_sum(array_map(static fn (ActivityGrossanlassWishLine $w) => $w->getQuantity(), $wishes));

        $label = isset($overrides['label']) && trim((string) $overrides['label']) !== ''
            ? trim((string) $overrides['label'])
            : $first->getLabel();
        if (count($wishes) > 1 && !isset($overrides['label'])) {
            $uniqueLabels = array_unique(array_map(static fn (ActivityGrossanlassWishLine $w) => $w->getLabel(), $wishes));
            if (count($uniqueLabels) > 1) {
                $label = $first->getLabel() . ' (+ ' . (count($wishes) - 1) . ')';
            }
        }

        $quantity = isset($overrides['quantity']) ? (int) $overrides['quantity'] : $totalQty;
        if ($quantity < 1) {
            throw new \InvalidArgumentException('Anzahl muss mindestens 1 sein');
        }

        $location = isset($overrides['location']) && trim((string) $overrides['location']) !== ''
            ? trim((string) $overrides['location'])
            : $first->getLocation();

        $groupId = !empty($overrides['group_id']) ? (string) $overrides['group_id'] : $first->getGroupId();
        $group = $this->entityManager->getRepository(Group::class)->find($groupId);
        if ($group === null || $group->getDepartmentId() !== $line->getDepartmentId()) {
            throw new \InvalidArgumentException('Ressort nicht gefunden');
        }

        $kinds = array_unique(array_map(static fn (ActivityGrossanlassWishLine $w) => $w->getWishKind(), $wishes));
        $wishKind = count($kinds) === 1 ? $kinds[0] : ActivityGrossanlassWishLine::KIND_BEIDES;

        $line->setLabel($label);
        if ($line->getQuantityAsked() === null) {
            $line->setQuantity($quantity);
            $line->setSourceQuantityAck($totalQty);
        }
        $line->setLocation($location);
        $line->setGroup($group);
        $line->setWishKind($wishKind);

        if (array_key_exists('notes', $overrides)) {
            $notes = trim((string) ($overrides['notes'] ?? ''));
            $line->setNotes($notes === '' ? null : $notes);
        }
    }

    /**
     * @param list<string>|mixed $rawIds
     *
     * @return list<DepartmentGrossanlassVehicleNeed>
     */
    private function loadOpenVehicleNeeds(Department $department, mixed $rawIds): array
    {
        if (!is_array($rawIds)) {
            return [];
        }
        $ids = array_values(array_unique(array_filter(array_map('strval', $rawIds))));
        $rows = [];
        foreach ($ids as $id) {
            $row = $this->entityManager->getRepository(DepartmentGrossanlassVehicleNeed::class)->find($id);
            if (!$row instanceof DepartmentGrossanlassVehicleNeed || $row->getDepartmentId() !== $department->getId()) {
                throw new \InvalidArgumentException('Fahrzeugwunsch nicht gefunden');
            }
            if ($row->getProcurementLineId() !== null) {
                throw new \InvalidArgumentException('Fahrzeug ist bereits einer Position zugeordnet');
            }
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * @param list<DepartmentGrossanlassVehicleNeed> $vehicles
     */
    private function attachVehicleNeeds(ActivityGrossanlassProcurementLine $line, array $vehicles): void
    {
        foreach ($vehicles as $vehicle) {
            $vehicle->setProcurementLine($line);
        }
    }

    /**
     * @param list<DepartmentGrossanlassVehicleNeed> $pending
     *
     * @return list<DepartmentGrossanlassVehicleNeed>
     */
    private function mergeVehicles(ActivityGrossanlassProcurementLine $line, array $pending): array
    {
        $byId = [];
        foreach ($this->loadVehiclesForLine($line) as $vehicle) {
            $byId[$vehicle->getId()] = $vehicle;
        }
        foreach ($pending as $vehicle) {
            $byId[$vehicle->getId()] = $vehicle;
        }

        return array_values($byId);
    }

    /**
     * @return list<DepartmentGrossanlassVehicleNeed>
     */
    private function loadVehiclesForLine(ActivityGrossanlassProcurementLine $line): array
    {
        $rows = $this->entityManager->getRepository(DepartmentGrossanlassVehicleNeed::class)
            ->findBy(['procurementLine' => $line]);
        $out = [];
        foreach ($rows as $row) {
            if ($row instanceof DepartmentGrossanlassVehicleNeed) {
                $out[] = $row;
            }
        }

        return $out;
    }

    /**
     * @param list<DepartmentGrossanlassVehicleNeed> $vehicles
     * @param array<string, mixed>                  $overrides
     */
    private function applyVehicleAggregation(
        ActivityGrossanlassProcurementLine $line,
        array $vehicles,
        array $overrides = [],
    ): void {
        if ($vehicles === []) {
            throw new \InvalidArgumentException('Kein Fahrzeug zum Bündeln');
        }

        $first = $vehicles[0];
        $label = isset($overrides['label']) && trim((string) $overrides['label']) !== ''
            ? trim((string) $overrides['label'])
            : $first->getVehicleLabel();
        if (count($vehicles) > 1 && !isset($overrides['label'])) {
            $unique = array_unique(array_map(static fn (DepartmentGrossanlassVehicleNeed $row) => $row->getVehicleLabel(), $vehicles));
            if (count($unique) > 1) {
                $label = $first->getVehicleLabel() . ' (+ ' . (count($vehicles) - 1) . ')';
            }
        }

        $quantity = isset($overrides['quantity']) ? (int) $overrides['quantity'] : count($vehicles);
        if ($quantity < 1) {
            throw new \InvalidArgumentException('Anzahl muss mindestens 1 sein');
        }

        $location = isset($overrides['location']) && trim((string) $overrides['location']) !== ''
            ? trim((string) $overrides['location'])
            : ($first->getTaskLabel() !== '' ? $first->getTaskLabel() : $first->getGroup()->getName());

        $groupId = !empty($overrides['group_id']) ? (string) $overrides['group_id'] : $first->getGroupId();
        $group = $this->entityManager->getRepository(Group::class)->find($groupId);
        if ($group === null || $group->getDepartmentId() !== $line->getDepartmentId()) {
            throw new \InvalidArgumentException('Ressort nicht gefunden');
        }

        $line->setLabel($label);
        if ($line->getQuantityAsked() === null) {
            $line->setQuantity($quantity);
        }
        $line->setLocation($location);
        $line->setGroup($group);
        $line->setWishKind(ActivityGrossanlassWishLine::KIND_FAHRZEUG);
    }

    private function addVehicleQuantity(ActivityGrossanlassProcurementLine $line, int $count, array $data): void
    {
        if ($count < 1 || isset($data['quantity']) || $line->getQuantityAsked() !== null) {
            return;
        }
        $line->setQuantity($line->getQuantity() + $count);
    }

    private function mixVehicleKind(ActivityGrossanlassProcurementLine $line): void
    {
        if ($line->getWishKind() === ActivityGrossanlassWishLine::KIND_MATERIAL) {
            $line->setWishKind(ActivityGrossanlassWishLine::KIND_BEIDES);
        }
    }

    private function wishBelongsToDepartment(ActivityGrossanlassWishLine $wish, Department $department): bool
    {
        $activity = $wish->getRound()->getActivity();

        return $activity->getDepartmentId() === $department->getId();
    }

    private function findWishLinkInDepartment(Department $department, string $wishLineId): ?ActivityGrossanlassProcurementLineWish
    {
        $links = $this->entityManager->getRepository(ActivityGrossanlassProcurementLineWish::class)
            ->findBy(['wishLineId' => $wishLineId]);
        foreach ($links as $link) {
            if ($link instanceof ActivityGrossanlassProcurementLineWish
                && $link->getProcurementLine()->getDepartmentId() === $department->getId()) {
                return $link;
            }
        }

        return null;
    }

    private function findLineInDepartment(Department $department, string $lineId): ActivityGrossanlassProcurementLine
    {
        $line = $this->entityManager->getRepository(ActivityGrossanlassProcurementLine::class)->find($lineId);
        if ($line === null || $line->getDepartmentId() !== $department->getId()) {
            throw new \InvalidArgumentException('Beschaffungsposition nicht gefunden');
        }

        return $line;
    }

    private function findGroupInDepartment(Department $department, string $groupId): Group
    {
        $group = $this->entityManager->getRepository(Group::class)->find($groupId);
        if ($group === null || $group->getDepartmentId() !== $department->getId()) {
            throw new \InvalidArgumentException('Ressort nicht gefunden');
        }

        return $group;
    }

    private function assertCanSeeCategories(Department $department, User $user): void
    {
        $this->access->assertGrossanlassDepartment($department);
        if (
            !$this->access->canWorkMailbox($user, $department)
            && !$this->access->canManageProcurement($user, $department)
        ) {
            throw new \RuntimeException('Keine Berechtigung für Beschaffung');
        }
    }

    private function assertCanManageProcurement(Department $department, User $user): void
    {
        $this->access->assertGrossanlassDepartment($department);
        if (!$this->access->canManageProcurement($user, $department)) {
            throw new \RuntimeException('Keine Berechtigung für Beschaffung');
        }
    }

    /**
     * @param array<string, mixed> $data
     */
    private function applyCategory(
        ActivityGrossanlassProcurementLine $line,
        Department $department,
        array $data,
    ): void {
        if (!array_key_exists('category_id', $data)) {
            return;
        }
        $categoryId = $data['category_id'];
        if ($categoryId === null || $categoryId === '') {
            $line->setCategory(null);

            return;
        }
        $line->setCategory($this->findCategoryInDepartment($department, (string) $categoryId));
    }

    /**
     * @param list<array<string, mixed>> $pool
     *
     * @return list<array<string, mixed>>
     */
    private function enrichSuggestions(array $pool): array
    {
        $byId = [];
        foreach ($pool as $wish) {
            $id = (string) ($wish['id'] ?? '');
            if ($id !== '') {
                $byId[$id] = $wish;
            }
        }

        $groups = GrossanlassProcurementBundleSuggester::suggest($pool);
        foreach ($groups as &$group) {
            $wishes = [];
            foreach ($group['wish_ids'] as $wishId) {
                if (isset($byId[$wishId])) {
                    $wishes[] = $byId[$wishId];
                }
            }
            $group['wishes'] = $wishes;
        }
        unset($group);

        return $groups;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function listCategoryArrays(Department $department): array
    {
        return array_map($this->categoryToArray(...), $this->loadCategories($department));
    }

    /**
     * @return list<ActivityGrossanlassProcurementCategory>
     */
    private function loadCategories(Department $department): array
    {
        $rows = $this->entityManager->getRepository(ActivityGrossanlassProcurementCategory::class)
            ->createQueryBuilder('c')
            ->leftJoin('c.parent', 'p')
            ->addSelect('p')
            ->where('c.departmentId = :departmentId')
            ->setParameter('departmentId', $department->getId())
            ->orderBy('c.sortOrder', 'ASC')
            ->addOrderBy('c.name', 'ASC')
            ->getQuery()
            ->getResult();

        $parents = [];
        $childrenByParent = [];
        foreach ($rows as $row) {
            if (!$row instanceof ActivityGrossanlassProcurementCategory) {
                continue;
            }
            if ($row->getParentId() === null) {
                $parents[] = $row;
            } else {
                $childrenByParent[$row->getParentId()][] = $row;
            }
        }

        usort($parents, static function (
            ActivityGrossanlassProcurementCategory $a,
            ActivityGrossanlassProcurementCategory $b,
        ): int {
            $aSys = $a->getSystemKey() ? 0 : 1;
            $bSys = $b->getSystemKey() ? 0 : 1;
            if ($aSys !== $bSys) {
                return $aSys <=> $bSys;
            }
            $sort = $a->getSortOrder() <=> $b->getSortOrder();
            if ($sort !== 0) {
                return $sort;
            }

            return strcasecmp($a->getName(), $b->getName());
        });

        $ordered = [];
        foreach ($parents as $parent) {
            $ordered[] = $parent;
            $this->appendCategoryDescendants($ordered, $childrenByParent, $parent->getId());
            unset($childrenByParent[$parent->getId()]);
        }
        $this->appendRemainingCategoryOrphans($ordered, $childrenByParent);

        return $ordered;
    }

    /**
     * @param list<ActivityGrossanlassProcurementCategory> $ordered
     * @param array<string, list<ActivityGrossanlassProcurementCategory>> $childrenByParent
     */
    private function appendCategoryDescendants(
        array &$ordered,
        array &$childrenByParent,
        string $parentId,
    ): void {
        foreach ($childrenByParent[$parentId] ?? [] as $child) {
            $ordered[] = $child;
            $this->appendCategoryDescendants($ordered, $childrenByParent, $child->getId());
        }
        unset($childrenByParent[$parentId]);
    }

    /**
     * @param list<ActivityGrossanlassProcurementCategory> $ordered
     * @param array<string, list<ActivityGrossanlassProcurementCategory>> $childrenByParent
     */
    private function appendRemainingCategoryOrphans(
        array &$ordered,
        array $childrenByParent,
    ): void {
        foreach ($childrenByParent as $orphans) {
            foreach ($orphans as $child) {
                $ordered[] = $child;
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function categoryToArray(ActivityGrossanlassProcurementCategory $category): array
    {
        $parent = $category->getParent();

        return [
            'id' => $category->getId(),
            'department_id' => $category->getDepartmentId(),
            'parent_id' => $category->getParentId(),
            'parent_name' => $parent?->getName(),
            'path' => $this->categoryPackagePath($category),
            'name' => $category->getName(),
            'sort_order' => $category->getSortOrder(),
            'rahmen_chf' => $this->decimalToFloat($category->getRahmenChf()),
            'system_key' => $category->getSystemKey(),
            'kind' => $category->getKind(),
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    private function assertSystemCategoryMutable(
        ActivityGrossanlassProcurementCategory $category,
        array $data,
    ): void {
        if (!$category->isSystemLocked()) {
            return;
        }
        if (isset($data['name'])) {
            $name = $this->requireCategoryName($data['name']);
            if ($name !== $category->getName()) {
                throw new \InvalidArgumentException('Die Kategorie J+S kann nicht umbenannt werden');
            }
        }
        if (array_key_exists('parent_id', $data)) {
            $parentId = is_string($data['parent_id']) || is_int($data['parent_id'])
                ? trim((string) $data['parent_id'])
                : '';
            if ($parentId !== '') {
                throw new \InvalidArgumentException('Die Kategorie J+S kann nicht verschoben werden');
            }
        }
    }

    private function findCategoryInDepartment(
        Department $department,
        string $categoryId,
    ): ActivityGrossanlassProcurementCategory {
        $category = $this->entityManager->getRepository(ActivityGrossanlassProcurementCategory::class)->find($categoryId);
        if (!$category instanceof ActivityGrossanlassProcurementCategory
            || $category->getDepartmentId() !== $department->getId()) {
            throw new \InvalidArgumentException('Kategorie nicht gefunden');
        }

        return $category;
    }

    private function resolveCategoryParent(
        Department $department,
        mixed $parentId,
        ?ActivityGrossanlassProcurementCategory $category,
    ): ?ActivityGrossanlassProcurementCategory {
        $parentId = is_string($parentId) || is_int($parentId) ? trim((string) $parentId) : '';
        if ($parentId === '') {
            return null;
        }
        if ($category !== null && $parentId === $category->getId()) {
            throw new \InvalidArgumentException('Kategorie kann nicht sich selbst untergeordnet werden');
        }
        $parent = $this->findCategoryInDepartment($department, $parentId);
        if ($category !== null) {
            $treeIds = array_map(
                static fn (ActivityGrossanlassProcurementCategory $row) => $row->getId(),
                $this->categoryTree($department, $category),
            );
            if (in_array($parent->getId(), $treeIds, true)) {
                throw new \InvalidArgumentException('Kategorie kann nicht unter eine eigene Unterkategorie verschoben werden');
            }
        }

        return $parent;
    }

    private function requireCategoryName(mixed $value): string
    {
        $name = trim((string) ($value ?? ''));
        if ($name === '') {
            throw new \InvalidArgumentException('Name ist erforderlich');
        }
        if (mb_strlen($name) > 100) {
            throw new \InvalidArgumentException('Name ist zu lang');
        }

        return $name;
    }

    private function assertUniqueCategoryName(
        Department $department,
        string $name,
        ?string $parentId,
        ?string $excludeId,
    ): void {
        $qb = $this->entityManager->getRepository(ActivityGrossanlassProcurementCategory::class)
            ->createQueryBuilder('c')
            ->where('c.departmentId = :departmentId')
            ->andWhere('LOWER(c.name) = :name')
            ->setParameter('departmentId', $department->getId())
            ->setParameter('name', mb_strtolower($name, 'UTF-8'));

        if ($parentId === null) {
            $qb->andWhere('c.parentId IS NULL');
        } else {
            $qb->andWhere('c.parentId = :parentId')->setParameter('parentId', $parentId);
        }
        if ($excludeId !== null) {
            $qb->andWhere('c.id != :excludeId')->setParameter('excludeId', $excludeId);
        }

        $existing = $qb->setMaxResults(1)->getQuery()->getOneOrNullResult();
        if ($existing instanceof ActivityGrossanlassProcurementCategory) {
            throw new \InvalidArgumentException('Kategorie existiert bereits');
        }
    }

    /**
     * @return list<ActivityGrossanlassProcurementCategory>
     */
    private function categoryTree(Department $department, ActivityGrossanlassProcurementCategory $root): array
    {
        $byParent = [];
        foreach ($this->loadCategories($department) as $row) {
            $parentId = $row->getParentId() ?? '';
            $byParent[$parentId][] = $row;
        }
        $out = [];
        $walk = function (ActivityGrossanlassProcurementCategory $node) use (&$walk, &$out, $byParent): void {
            $out[] = $node;
            foreach ($byParent[$node->getId()] ?? [] as $child) {
                if ($child instanceof ActivityGrossanlassProcurementCategory) {
                    $walk($child);
                }
            }
        };
        $walk($root);

        return $out;
    }

    /**
     * @return array{lines: list<array<string, mixed>>, inquiries: list<array<string, mixed>>}
     */
    private function collectCategoryUsage(
        Department $department,
        ActivityGrossanlassProcurementCategory $category,
    ): array {
        $ids = array_map(
            static fn (ActivityGrossanlassProcurementCategory $row) => $row->getId(),
            $this->categoryTree($department, $category),
        );
        $idSet = array_fill_keys($ids, true);

        $lines = [];
        foreach ($this->entityManager->getRepository(ActivityGrossanlassProcurementLine::class)
            ->findBy(['departmentId' => $department->getId()]) as $line
        ) {
            if (!$line instanceof ActivityGrossanlassProcurementLine) {
                continue;
            }
            $catId = $line->getCategoryId();
            if ($catId === null || !isset($idSet[$catId])) {
                continue;
            }
            $lines[] = [
                'id' => $line->getId(),
                'label' => $line->getLabel(),
                'quantity' => $line->getQuantity(),
                'group_name' => $line->getGroup()->getName(),
                'status' => $line->getStatus(),
                'category_id' => $catId,
                'category_name' => $line->getCategory()?->getName(),
            ];
        }

        $inquiries = [];
        foreach ($this->entityManager->getRepository(DepartmentGrossanlassInquiry::class)
            ->findBy(['departmentId' => $department->getId()]) as $inquiry
        ) {
            if (!$inquiry instanceof DepartmentGrossanlassInquiry) {
                continue;
            }
            $hit = false;
            foreach ($inquiry->getCategoryIds() as $raw) {
                if (isset($idSet[(string) $raw])) {
                    $hit = true;
                    break;
                }
            }
            if (!$hit) {
                continue;
            }
            $inquiries[] = [
                'id' => $inquiry->getId(),
                'name' => $inquiry->getName(),
            ];
        }

        return ['lines' => $lines, 'inquiries' => $inquiries];
    }

    /**
     * @param list<string> $fromIds
     */
    private function reassignCategoryUsage(
        Department $department,
        array $fromIds,
        ActivityGrossanlassProcurementCategory $target,
    ): void {
        $fromSet = array_fill_keys($fromIds, true);
        foreach ($this->entityManager->getRepository(ActivityGrossanlassProcurementLine::class)
            ->findBy(['departmentId' => $department->getId()]) as $line
        ) {
            if (!$line instanceof ActivityGrossanlassProcurementLine) {
                continue;
            }
            $catId = $line->getCategoryId();
            if ($catId === null || !isset($fromSet[$catId])) {
                continue;
            }
            $line->setCategory($target);
            $line->touchUpdatedAt();
        }
        foreach ($this->entityManager->getRepository(DepartmentGrossanlassInquiry::class)
            ->findBy(['departmentId' => $department->getId()]) as $inquiry
        ) {
            if (!$inquiry instanceof DepartmentGrossanlassInquiry) {
                continue;
            }
            $next = [];
            $changed = false;
            foreach ($inquiry->getCategoryIds() as $raw) {
                $value = (string) $raw;
                if (isset($fromSet[$value])) {
                    $changed = true;
                    $next[] = $target->getId();
                    continue;
                }
                $next[] = $value;
            }
            if (!$changed) {
                continue;
            }
            $inquiry->setCategoryIds(array_values(array_unique($next)));
        }
        $this->entityManager->flush();
    }

    private function categoryPackagePath(ActivityGrossanlassProcurementCategory $category): string
    {
        return GrossanlassMailMergeService::categoryPackagePathFromEntity($category);
    }

    /**
     * @param list<array<string, mixed>> $sourceWishes
     * @return list<string>
     */
    private function extraWishLabels(ActivityGrossanlassProcurementLine $line, array $sourceWishes): array
    {
        $askedIds = $line->getAskedWishIds();
        if ($askedIds === []) {
            return [];
        }
        $labels = [];
        foreach ($sourceWishes as $wish) {
            $id = (string) ($wish['id'] ?? '');
            if ($id === '' || in_array($id, $askedIds, true)) {
                continue;
            }
            $label = trim((string) ($wish['label'] ?? ''));
            if ($label !== '') {
                $labels[] = $label;
            }
        }

        return $labels;
    }

    private function snapshotAskedIfNeeded(ActivityGrossanlassProcurementLine $line): void
    {
        if ($line->getQuantityAsked() !== null) {
            return;
        }
        if (!$this->lineWasAsked($line)) {
            return;
        }
        $this->rememberAskedSnapshot($line);
    }

    private function rememberAskedSnapshot(ActivityGrossanlassProcurementLine $line): void
    {
        if ($line->getQuantityAsked() !== null) {
            return;
        }
        $ids = [];
        foreach ($this->loadWishesForLine($line) as $wish) {
            $ids[] = $wish->getId();
        }
        $line->setQuantityAsked($line->getQuantity());
        $line->setAskedWishIds($ids);
    }

    private function lineWasAsked(ActivityGrossanlassProcurementLine $line): bool
    {
        if ($line->getQuantityAsked() !== null) {
            return true;
        }
        if ($line->getStatus() !== ActivityGrossanlassProcurementLine::STATUS_BEDARF) {
            return true;
        }
        if ($this->loadQuotesForLine($line) !== []) {
            return true;
        }
        $categoryId = $line->getCategoryId();
        $parentId = $line->getCategory()?->getParentId();
        if ($categoryId === null && $parentId === null) {
            return false;
        }
        $inquiries = $this->entityManager->getRepository(DepartmentGrossanlassInquiry::class)
            ->findBy(['departmentId' => $line->getDepartmentId()]);
        foreach ($inquiries as $inquiry) {
            if (!$inquiry instanceof DepartmentGrossanlassInquiry) {
                continue;
            }
            if (in_array($inquiry->getStatus(), [
                DepartmentGrossanlassInquiry::STATUS_VORSCHLAG,
                DepartmentGrossanlassInquiry::STATUS_ABSAGE,
            ], true)) {
                continue;
            }
            $ids = $inquiry->getCategoryIds();
            if ($categoryId !== null && in_array($categoryId, $ids, true)) {
                return true;
            }
            if ($parentId !== null && in_array($parentId, $ids, true)) {
                return true;
            }
        }

        return false;
    }

    private function syncLinkedWishStatus(ActivityGrossanlassProcurementLine $line, User $user): void
    {
        foreach ($this->loadWishesForLine($line) as $wish) {
            if ($line->getCategory() !== null) {
                $this->markWishAcceptedForProcurement($wish, $user);
                continue;
            }
            if ($line->getStatus() === ActivityGrossanlassProcurementLine::STATUS_BEDARF && $line->getQuantityAsked() === null) {
                $this->releaseWishFromProcurement($wish, $user);
            }
        }
    }

    private function markWishAcceptedForProcurement(ActivityGrossanlassWishLine $wish, User $user): void
    {
        if ($wish->getStatus() === ActivityGrossanlassWishLine::STATUS_ACCEPTED) {
            return;
        }

        $wish->setStatus(ActivityGrossanlassWishLine::STATUS_ACCEPTED);
        $wish->touchUpdatedAt();

        $response = $wish->getResponse();
        if ($response instanceof ActivityGrossanlassWishResponse) {
            $response->setStatus(ActivityGrossanlassWishResponse::STATUS_ACCEPTED);
            $response->touchUpdatedAt($user);
        }
    }

    private function releaseWishFromProcurement(ActivityGrossanlassWishLine $wish, User $user): void
    {
        $wish->setStatus(ActivityGrossanlassWishLine::STATUS_REQUESTED);
        $wish->touchUpdatedAt();

        $response = $wish->getResponse();
        if ($response instanceof ActivityGrossanlassWishResponse) {
            $response->setStatus(ActivityGrossanlassWishResponse::STATUS_REQUESTED);
            $response->touchUpdatedAt($user);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function wishToPoolArray(ActivityGrossanlassWishLine $wish): array
    {
        $profile = $wish->getCreatedByUser()->getProfile();
        $category = $wish->getCategory();
        $categoryParent = $category?->getParent();

        return [
            'id' => $wish->getId(),
            'round_id' => $wish->getRoundId(),
            'round_name' => $wish->getRound()->getName(),
            'category_id' => $category?->getId(),
            'category_name' => $category?->getName(),
            'category_parent_id' => $categoryParent?->getId(),
            'category_parent_name' => $categoryParent?->getName(),
            'procurement_responsibility' => $wish->getProcurementResponsibility(),
            'quantity_unit' => $wish->getQuantityUnit(),
            'group_id' => $wish->getGroupId(),
            'group_name' => $wish->getGroup()->getName(),
            'wish_kind' => $wish->getWishKind(),
            'label' => $wish->getLabel(),
            'quantity' => $wish->getQuantity(),
            'location' => $wish->getLocation(),
            'valid_from' => $wish->getValidFrom()->format(\DateTimeInterface::ATOM),
            'valid_to' => $wish->getValidTo()->format(\DateTimeInterface::ATOM),
            'timeframe_notes' => $wish->getTimeframeNotes(),
            'notes' => $wish->getNotes(),
            ...$wish->enoughOnHandPayload(),
            'status' => $wish->getStatus(),
            'created_by_user_id' => $wish->getCreatedByUserId(),
            'created_by_name' => $profile ? $profile->getDisplayName() : 'Unbekannt',
            'created_at' => $wish->getCreatedAt()->format(\DateTimeInterface::ATOM),
            'updated_at' => $wish->getUpdatedAt()->format(\DateTimeInterface::ATOM),
            'custom_values' => $this->loadWishCustomValues($wish),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function loadWishCustomValues(ActivityGrossanlassWishLine $wish): array
    {
        $response = $wish->getResponse();
        if ($response === null) {
            return [];
        }

        $values = $this->entityManager->getRepository(ActivityGrossanlassWishResponseValue::class)
            ->findBy(['responseId' => $response->getId()]);
        $out = [];
        foreach ($values as $value) {
            if (!$value instanceof ActivityGrossanlassWishResponseValue) {
                continue;
            }
            $fieldId = $value->getFieldId();
            if ($value->getValueJson() !== null) {
                $out[$fieldId] = $value->getValueJson();
            } elseif ($value->getValueNumber() !== null) {
                $out[$fieldId] = (float) $value->getValueNumber();
            } else {
                $out[$fieldId] = $value->getValueText();
            }
        }

        return $out;
    }

    /**
     * @param array{loaned: array<string, int>, ordered: array<string, int>}|null $coverage
     * @param array<string, string>|null $costKinds
     *
     * @return array<string, mixed>
     */
    private function lineToArray(ActivityGrossanlassProcurementLine $line, ?array $coverage = null, ?array $costKinds = null): array
    {
        $links = $this->loadWishLinksForLine($line);
        $sourceVehicles = [];
        foreach ($this->loadVehiclesForLine($line) as $vehicle) {
            $sourceVehicles[] = [
                'id' => $vehicle->getId(),
                'group_id' => $vehicle->getGroupId(),
                'group_name' => $vehicle->getGroup()->getName(),
                'vehicle_label' => $vehicle->getVehicleLabel(),
                'task_label' => $vehicle->getTaskLabel(),
                'quantity' => 1,
            ];
        }
        $sourceWishes = [];
        $sourceQuantitySum = count($sourceVehicles);
        $receivedQuantitySum = 0;
        $needFrom = null;
        $needTo = null;
        foreach ($links as $link) {
            $sourceWishes[] = $this->wishLinkToSourceArray($link);
            $sourceQuantitySum += $link->getWishLine()->getQuantity();
            $receivedQuantitySum += $link->getReceivedQuantity();
            $to = $link->getWishLine()->getValidTo();
            if ($needTo === null || $to > $needTo) {
                $needTo = $to;
            }
        }
        $needYear = $needTo?->format('Y');
        foreach ($links as $link) {
            $from = $link->getWishLine()->getValidFrom();
            if ($needYear !== null && $from->format('Y') !== $needYear) {
                continue;
            }
            if ($needFrom === null || $from < $needFrom) {
                $needFrom = $from;
            }
        }
        if ($needFrom === null) {
            foreach ($links as $link) {
                $from = $link->getWishLine()->getValidFrom();
                if ($needFrom === null || $from < $needFrom) {
                    $needFrom = $from;
                }
            }
        }

        $quotes = array_map(fn ($q) => $this->quoteToArray($q), $this->loadQuotesForLine($line));
        $selectedQuote = $this->findSelectedQuote($line);
        $order = $this->findOrderForLine($line);
        $category = $line->getCategory();
        $parent = $category?->getParent();
        $totals = $coverage ?? $this->coverageTotalsByLineId($line->getDepartment());
        $q = GrossanlassProcurementQuantities::compute($line->getQuantity(), $totals['charges'][$line->getId()] ?? []);

        return [
            'id' => $line->getId(),
            'department_id' => $line->getDepartmentId(),
            'group_id' => $line->getGroupId(),
            'group_name' => $line->getGroup()->getName(),
            'wish_kind' => $line->getWishKind(),
            'label' => $line->getLabel(),
            'quantity' => $line->getQuantity(),
            'location' => $line->getLocation(),
            'notes' => $line->getNotes(),
            'category_id' => $category?->getId(),
            'category_name' => $category?->getName(),
            'category_parent_id' => $parent?->getId(),
            'category_parent_name' => $parent?->getName(),
            'status' => $line->getStatus(),
            'source' => $line->getSource(),
            'cost_kind' => $this->resolveCostKind($line, $costKinds),
            'supply_mode' => $line->getSupplyMode(),
            'self_organized' => $line->isSelfOrganized(),
            'organizer' => $this->organizerOf($line),
            'pickup_need' => $line->getPickupNeed(),
            'pickup_place' => $line->getPickupPlace(),
            'return_needed' => $line->isReturnNeeded(),
            'quantity_unit' => $line->getQuantityUnit(),
            'created_by_user_id' => $line->getCreatedByUserId(),
            'quantity_asked' => $line->getQuantityAsked(),
            'extra_wishes' => $this->extraWishLabels($line, $sourceWishes),
            'quantity_current' => $sourceQuantitySum,
            'quantity_delta' => GrossanlassProcurementQuantityFreeze::delta($line->getQuantityAsked(), $sourceQuantitySum),
            'merge_frozen' => GrossanlassProcurementQuantityFreeze::isFrozen($line->getQuantityAsked()),
            'wish_line_ids' => array_map(static fn (array $w) => (string) $w['id'], $sourceWishes),
            'wish_count' => count($sourceWishes) + count($sourceVehicles),
            'source_wishes' => $sourceWishes,
            'source_vehicles' => $sourceVehicles,
            'source_quantity_sum' => $sourceQuantitySum,
            'received_quantity_sum' => $receivedQuantitySum,
            'quantity_loaned' => $q['loaned'],
            'quantity_ordered' => $q['ordered'],
            'quantity_donated' => $q['donated'],
            'quantity_covered' => $q['covered'],
            'quantity_received' => $q['received'],
            'quantity_awaiting' => $q['awaiting'],
            'quantity_open' => $q['open'],
            'quantity_over' => $q['over'],
            'source_change' => self::sourceChange($line, $sourceQuantitySum, $links, $totals['charges'][$line->getId()] ?? []),
            'need_from' => $needFrom?->format(\DateTimeInterface::ATOM),
            'need_to' => $needTo?->format(\DateTimeInterface::ATOM),
            'quotes' => $quotes,
            'selected_quote_id' => $selectedQuote?->getId(),
            'budget_chf' => $selectedQuote !== null ? (float) $selectedQuote->getAmountChf() : null,
            'order' => $order !== null ? $this->orderToArray($order) : null,
            'orders' => array_map(
                fn (ActivityGrossanlassProcurementOrder $o) => $this->orderToArray($o),
                $this->entityManager->getRepository(ActivityGrossanlassProcurementOrder::class)
                    ->findBy(['procurementLineId' => $line->getId()], ['orderedAt' => 'ASC', 'createdAt' => 'ASC', 'id' => 'ASC']),
            ),
            'created_at' => $line->getCreatedAt()->format(\DateTimeInterface::ATOM),
            'updated_at' => $line->getUpdatedAt()->format(\DateTimeInterface::ATOM),
        ];
    }

    /**
     * Chargen (Zusagen/Bestellungen) je Bedarfsposition mit physisch eingegangener Menge.
     * Grundlage der einheitlichen Mengenrechnung ({@see GrossanlassProcurementQuantities}).
     *
     * @return array{charges: array<string, list<array{id: string, origin: string, quantity: int, received: int}>>}
     */
    private function coverageTotalsByLineId(Department $department): array
    {
        $rows = $this->entityManager->getRepository(DepartmentGrossanlassCommitment::class)
            ->findBy(['departmentId' => $department->getId()]);
        $linked = [];
        foreach ($rows as $row) {
            if ($row instanceof DepartmentGrossanlassCommitment && (string) $row->getProcurementLineId() !== '') {
                $linked[] = $row;
            }
        }
        $received = $this->movements->receivedByCommitment(array_map(static fn (DepartmentGrossanlassCommitment $c) => $c->getId(), $linked));

        $charges = [];
        foreach ($linked as $row) {
            $charges[(string) $row->getProcurementLineId()][] = [
                'id' => $row->getId(),
                'origin' => $row->getOrigin(),
                'quantity' => max(0, $row->getQuantity()),
                'received' => $received[$row->getId()] ?? 0,
            ];
        }

        return ['charges' => $charges];
    }

    /**
     * Auswirkung geänderter Wünsche auf die Position. Berechnet nur; verändert nie Menge, Bestellung oder Zusagen.
     * `decision_required`: die Wunschsumme weicht von dem ab, was zuletzt bewusst übernommen wurde.
     *
     * @param list<ActivityGrossanlassProcurementLineWish>                    $links
     * @param list<array{origin: string, quantity: int, received?: int}>      $charges
     *
     * @return array<string, mixed>|null
     */
    public static function sourceChange(ActivityGrossanlassProcurementLine $line, int $sourceSum, array $links, array $charges): ?array
    {
        $baseline = $line->getSourceQuantityAck() ?? $line->getQuantity();
        $unitMismatch = false;
        foreach ($links as $link) {
            if ($link->getWishLine()->getQuantityUnit() !== $line->getQuantityUnit()) {
                $unitMismatch = true;
            }
        }
        $quantityChanged = $sourceSum !== $baseline && $links !== [];
        if (!$quantityChanged && !$unitMismatch) {
            return null;
        }
        $binding = $charges !== [] || in_array($line->getStatus(), [
            ActivityGrossanlassProcurementLine::STATUS_BESTELLT,
            ActivityGrossanlassProcurementLine::STATUS_TEILWEISE,
            ActivityGrossanlassProcurementLine::STATUS_ERHALTEN,
        ], true);
        $frozen = GrossanlassProcurementQuantityFreeze::isFrozen($line->getQuantityAsked());
        $canAdopt = $quantityChanged && !$binding && !$frozen
            && in_array($line->getStatus(), [
                ActivityGrossanlassProcurementLine::STATUS_BEDARF,
                ActivityGrossanlassProcurementLine::STATUS_OFFERTE,
                ActivityGrossanlassProcurementLine::STATUS_BUDGETIERT,
            ], true);

        return [
            'decision_required' => $quantityChanged,
            'reasons' => array_values(array_filter([$quantityChanged ? 'quantity' : null, $unitMismatch ? 'unit' : null])),
            'source_quantity' => $sourceSum,
            'accepted_quantity' => $baseline,
            'line_quantity' => $line->getQuantity(),
            'delta' => $sourceSum - $baseline,
            'binding' => $binding,
            'frozen' => $frozen,
            'can_adopt' => $canAdopt,
        ];
    }

    /**
     * Entscheidung zu geänderten Wünschen: `adopt` übernimmt die Wunschsumme als Bedarf (nur unverbindliche Positionen),
     * `keep` behält Menge und Beschaffung und hält die Abweichung als bewusst fest.
     *
     * @return array<string, mixed>
     */
    public function decideSourceChange(Department $department, User $user, string $lineId, string $decision): array
    {
        $this->assertCanManageProcurement($department, $user);
        $line = $this->findLineInDepartment($department, $lineId);
        $links = $this->loadWishLinksForLine($line);
        $sum = count($this->loadVehiclesForLine($line));
        foreach ($links as $link) {
            $sum += $link->getWishLine()->getQuantity();
        }
        $charges = $this->coverageTotalsByLineId($department)['charges'][$line->getId()] ?? [];
        $change = self::sourceChange($line, $sum, $links, $charges);
        if ($change === null || $change['decision_required'] !== true) {
            throw new \InvalidArgumentException('Keine Änderung der Wünsche zu entscheiden');
        }

        if ($decision === 'adopt') {
            if ($change['can_adopt'] !== true) {
                throw new \InvalidArgumentException('Position ist verbindlich oder eingefroren: Menge zuerst an Bestellung/Zusage anpassen, dann «Beibehalten» wählen');
            }
            $line->setQuantity(max(1, $sum));
        } elseif ($decision !== 'keep') {
            throw new \InvalidArgumentException('Ungültige Entscheidung');
        }
        $line->setSourceQuantityAck($sum);
        $line->touchUpdatedAt();
        $this->entityManager->flush();

        return $this->lineToArray($line);
    }

    /**
     * @return array<string, mixed>
     */
    private function wishLinkToSourceArray(ActivityGrossanlassProcurementLineWish $link): array
    {
        $base = $this->wishToPoolArray($link->getWishLine());
        $base['received_quantity'] = $link->getReceivedQuantity();

        return $base;
    }

    /**
     * @return list<ActivityGrossanlassProcurementLineWish>
     */
    private function loadWishLinksForLine(ActivityGrossanlassProcurementLine $line): array
    {
        $links = $this->entityManager->getRepository(ActivityGrossanlassProcurementLineWish::class)
            ->findBy(['procurementLineId' => $line->getId()]);

        return array_values(array_filter($links, static fn ($l) => $l instanceof ActivityGrossanlassProcurementLineWish));
    }

    /**
     * @return list<ActivityGrossanlassProcurementQuote>
     */
    private function loadQuotesForLine(ActivityGrossanlassProcurementLine $line): array
    {
        $quotes = $this->entityManager->getRepository(ActivityGrossanlassProcurementQuote::class)
            ->findBy(['procurementLineId' => $line->getId()], ['amountChf' => 'ASC', 'createdAt' => 'ASC']);

        return array_values(array_filter($quotes, static fn ($q) => $q instanceof ActivityGrossanlassProcurementQuote));
    }

    private function findSelectedQuote(ActivityGrossanlassProcurementLine $line): ?ActivityGrossanlassProcurementQuote
    {
        foreach ($this->loadQuotesForLine($line) as $quote) {
            if ($quote->isSelected()) {
                return $quote;
            }
        }

        return null;
    }

    /**
     * Erste aktive Bestellung (Kompatibilität für Leser mit nur einer Bestellung).
     */
    private function findOrderForLine(ActivityGrossanlassProcurementLine $line): ?ActivityGrossanlassProcurementOrder
    {
        return $this->movements->activeOrders($line)[0] ?? null;
    }

    private function findOrderInLine(ActivityGrossanlassProcurementLine $line, string $orderId): ActivityGrossanlassProcurementOrder
    {
        $order = $this->entityManager->getRepository(ActivityGrossanlassProcurementOrder::class)->find($orderId);
        if (!$order instanceof ActivityGrossanlassProcurementOrder || $order->getProcurementLineId() !== $line->getId()) {
            throw new \InvalidArgumentException('Bestellung nicht gefunden');
        }

        return $order;
    }

    private function findQuoteInLine(ActivityGrossanlassProcurementLine $line, string $quoteId): ActivityGrossanlassProcurementQuote
    {
        $quote = $this->entityManager->getRepository(ActivityGrossanlassProcurementQuote::class)->find($quoteId);
        if ($quote === null || $quote->getProcurementLineId() !== $line->getId()) {
            throw new \InvalidArgumentException('Offerte nicht gefunden');
        }

        return $quote;
    }

    private function requireLineForProcurement(
        Department $department,
        User $user,
        string $lineId,
    ): ActivityGrossanlassProcurementLine {
        $this->access->assertGrossanlassDepartment($department);
        $line = $this->findLineInDepartment($department, $lineId);
        if (!$this->access->canEditQuotesForLine($user, $department, $line)) {
            throw new \RuntimeException('Keine Berechtigung für diese Beschaffungsposition');
        }

        return $line;
    }

    private function assertLineAllowsQuoteEdit(ActivityGrossanlassProcurementLine $line): void
    {
        if (!in_array($line->getStatus(), [
            ActivityGrossanlassProcurementLine::STATUS_BEDARF,
            ActivityGrossanlassProcurementLine::STATUS_OFFERTE,
            ActivityGrossanlassProcurementLine::STATUS_BUDGETIERT,
            ActivityGrossanlassProcurementLine::STATUS_BESTELLT,
            ActivityGrossanlassProcurementLine::STATUS_TEILWEISE,
        ], true)) {
            throw new \InvalidArgumentException('Offerten können in diesem Status nicht mehr bearbeitet werden');
        }
    }

    private function syncLineStatusAfterQuoteChange(ActivityGrossanlassProcurementLine $line): void
    {
        $quotes = $this->loadQuotesForLine($line);
        if ($quotes === []) {
            if ($line->getStatus() === ActivityGrossanlassProcurementLine::STATUS_OFFERTE) {
                $line->setStatus(ActivityGrossanlassProcurementLine::STATUS_BEDARF);
                $line->touchUpdatedAt();
            }
            $this->entityManager->flush();
        }
    }

    private function parseAmountChf(mixed $value): float
    {
        if ($value === null || $value === '') {
            throw new \InvalidArgumentException('Betrag ist erforderlich');
        }
        if (is_string($value)) {
            $value = str_replace(["'", '’', ' '], '', $value);
            $value = str_replace(',', '.', $value);
        }
        if (!is_numeric($value)) {
            throw new \InvalidArgumentException('Ungültiger Betrag');
        }
        $amount = (float) $value;
        if ($amount < 0) {
            throw new \InvalidArgumentException('Betrag darf nicht negativ sein');
        }

        return $amount;
    }

    private function parseOptionalAmountChf(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return number_format($this->parseAmountChf($value), 2, '.', '');
    }

    private function decimalToFloat(?string $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        return round((float) $value, 2);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function applyQuoteSchedule(ActivityGrossanlassProcurementQuote $quote, array $data): void
    {
        if (array_key_exists('delivery_at', $data)) {
            $quote->setDeliveryAt($this->parseOptionalDateTime($data['delivery_at'], 'Ungültiger Liefertermin'));
        }
        if (array_key_exists('lead_days', $data)) {
            $quote->setLeadDays($this->parseOptionalLeadDays($data['lead_days']));
        }
        if (array_key_exists('inbound_mode', $data)) {
            $mode = strtolower(trim((string) ($data['inbound_mode'] ?? '')));
            $quote->setInboundMode(in_array($mode, ['pickup', 'delivery'], true) ? $mode : null);
        }
        if (array_key_exists('return_needed', $data)) {
            $quote->setReturnNeeded(filter_var($data['return_needed'], FILTER_VALIDATE_BOOLEAN));
        }
        if (array_key_exists('return_at', $data)) {
            $quote->setReturnAt($quote->isReturnNeeded()
                ? $this->parseOptionalDateTime($data['return_at'], 'Ungültiger Rückgabetermin')
                : null);
        }
        if (!$quote->isReturnNeeded()) {
            $quote->setReturnAt(null);
        }
    }

    private function parseOptionalDateTime(mixed $value, string $invalidMessage): ?\DateTime
    {
        if ($value === null || $value === '') {
            return null;
        }
        try {
            return new \DateTime((string) $value);
        } catch (\Exception) {
            throw new \InvalidArgumentException($invalidMessage);
        }
    }

    private function parseOptionalLeadDays(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_numeric($value)) {
            throw new \InvalidArgumentException('Ungültige Lieferzeit');
        }
        $days = (int) $value;
        if ($days < 0) {
            throw new \InvalidArgumentException('Lieferzeit darf nicht negativ sein');
        }

        return $days;
    }

    /**
     * @return array<string, mixed>
     */
    /**
     * Verknüpft die Offerte mit der Anfrage, auf die sie antwortet (`inquiry_id`, leer = keine).
     *
     * @param array<string, mixed> $data
     */
    private function applyQuoteInquiry(ActivityGrossanlassProcurementQuote $quote, Department $department, array $data): void
    {
        if (!array_key_exists('inquiry_id', $data)) {
            return;
        }
        $inquiryId = trim((string) ($data['inquiry_id'] ?? ''));
        if ($inquiryId === '') {
            $quote->setInquiry(null);

            return;
        }
        $inquiry = $this->entityManager->getRepository(DepartmentGrossanlassInquiry::class)->find($inquiryId);
        if (!$inquiry instanceof DepartmentGrossanlassInquiry || $inquiry->getDepartmentId() !== $department->getId()) {
            throw new \InvalidArgumentException('Anfrage nicht gefunden');
        }
        $quote->setInquiry($inquiry);
    }

    private function quoteToArray(ActivityGrossanlassProcurementQuote $quote, ?Department $department = null): array
    {
        $departmentId = $department?->getId() ?? $quote->getProcurementLine()->getDepartmentId();
        $pdfFilename = $quote->getPdfFilename();
        $supplierAddress = $quote->getSupplierAddress();

        return [
            'id' => $quote->getId(),
            'procurement_line_id' => $quote->getProcurementLineId(),
            'supplier' => $quote->getSupplier(),
            'supplier_address_id' => $quote->getSupplierAddressId(),
            'inquiry_id' => $quote->getInquiryId(),
            'supplier_address' => $supplierAddress !== null ? $this->supplierAddressSummary($supplierAddress) : null,
            'amount_chf' => (float) $quote->getAmountChf(),
            'notes' => $quote->getNotes(),
            'delivery_at' => $quote->getDeliveryAt()?->format(\DateTimeInterface::ATOM),
            'lead_days' => $quote->getLeadDays(),
            'inbound_mode' => $quote->getInboundMode(),
            'return_needed' => $quote->isReturnNeeded(),
            'return_at' => $quote->getReturnAt()?->format(\DateTimeInterface::ATOM),
            'selected' => $quote->isSelected(),
            'pdf_filename' => $pdfFilename,
            'pdf_url' => ($pdfFilename !== null && $pdfFilename !== '' && $departmentId !== null)
                ? $this->quoteStorage->buildPdfUrl($departmentId, $quote->getId(), $pdfFilename)
                : null,
            'created_at' => $quote->getCreatedAt()->format(\DateTimeInterface::ATOM),
            'updated_at' => $quote->getUpdatedAt()->format(\DateTimeInterface::ATOM),
        ];
    }

    private function findSupplierAddressInDepartment(Department $department, string $addressId): Address
    {
        $address = $this->entityManager->getRepository(Address::class)->find($addressId);
        if (!$address instanceof Address) {
            throw new \InvalidArgumentException('Kontakt nicht gefunden');
        }
        if ($address->getDepartmentId() !== $department->getId()) {
            throw new \InvalidArgumentException('Kontakt gehört nicht zu dieser Abteilung');
        }
        if ($address->getDeletedAt() !== null) {
            throw new \InvalidArgumentException('Kontakt ist gelöscht');
        }

        return $address;
    }

    private function supplierDisplayName(Address $address): string
    {
        $company = trim((string) ($address->getCompany() ?? ''));
        if ($company !== '') {
            return $company;
        }
        $name = trim((string) ($address->getName() ?? ''));
        if ($name !== '') {
            return $name;
        }

        return trim($address->getStreetLine() ?: $address->getCity() ?: 'Lieferant');
    }

    /**
     * @return array<string, mixed>
     */
    private function supplierAddressSummary(Address $address): array
    {
        return [
            'id' => $address->getId(),
            'type' => $address->getType(),
            'name' => $address->getName(),
            'company' => $address->getCompany(),
            'email' => $address->getEmail(),
            'phone' => $address->getPhone(),
            'city_line' => $address->getCityLine(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function orderToArray(ActivityGrossanlassProcurementOrder $order): array
    {
        $line = $order->getProcurementLine();
        $quote = $order->getQuote();
        $charge = $this->movements->buyChargeForOrder($order);
        $ordered = $order->isCancelled() || $order->isPendingApproval() ? 0 : ($charge instanceof DepartmentGrossanlassCommitment ? $charge->getQuantity() : ($order->getQuantity() ?? $line->getQuantity()));
        $received = $charge instanceof DepartmentGrossanlassCommitment ? $this->movements->receivedQuantity($charge) : 0;

        return [
            'id' => $order->getId(),
            'procurement_line_id' => $order->getProcurementLineId(),
            'status' => $order->getStatus(),
            'basis_kind' => $order->getBasisKind(),
            'no_quote_reason' => $order->getNoQuoteReason(),
            'approval_status' => $order->isPendingApproval() ? 'pending' : 'approved',
            'approved_by_user_id' => $order->getApprovedByUserId(),
            'approved_at' => $order->getApprovedAt()?->format(\DateTimeInterface::ATOM),
            'quote_id' => $order->getQuoteId(),
            'supplier' => $quote?->getSupplier() ?? $order->getSupplier(),
            'ordered_at' => $order->getOrderedAt()->format(\DateTimeInterface::ATOM),
            'cost_chf' => (float) $order->getCostChf(),
            'order_ref' => $order->getOrderRef(),
            'quantity' => $order->getQuantity(),
            'ordered_quantity' => $ordered,
            'received_quantity' => $received,
            'missing_quantity' => max(0, $ordered - $received),
            'commitment_id' => $charge?->getId(),
            'inbound_mode' => $order->getInboundMode() ?? $quote?->getInboundMode(),
            'return_needed' => $order->getReturnNeeded() ?? $quote?->isReturnNeeded() ?? false,
            'delivery_at' => $order->getDeliveryAt()?->format(\DateTimeInterface::ATOM),
            'notes' => $order->getNotes(),
            'cancelled_at' => $order->getCancelledAt()?->format(\DateTimeInterface::ATOM),
            'cancel_reason' => $order->getCancelReason(),
            'created_at' => $order->getCreatedAt()->format(\DateTimeInterface::ATOM),
            'updated_at' => $order->getUpdatedAt()->format(\DateTimeInterface::ATOM),
        ];
    }
}
