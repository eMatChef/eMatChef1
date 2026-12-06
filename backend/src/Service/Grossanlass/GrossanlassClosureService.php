<?php

declare(strict_types=1);

namespace App\Service\Grossanlass;

use App\Entity\Department;
use App\Entity\DepartmentGrossanlassApiKey;
use App\Entity\DepartmentGrossanlassChargeMovement;
use App\Entity\DepartmentGrossanlassClosureApproval;
use App\Entity\DepartmentGrossanlassCommitment;
use App\Entity\DepartmentGrossanlassHelperAccess;
use App\Entity\DepartmentGrossanlassOffer;
use App\Entity\Membership;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Abschluss und Archivierung eines Grossanlasses (Entscheid PO, 2026-10-27): Prüfliste, Freigabe durch `mw`, `dc` und den
 * Rollenchef von `lw`, Restbestand an die Organisation, Archiv (schreibgeschützt), Zugänge beenden. Ein abgeschlossener
 * Anlass wird nicht wieder geöffnet. Der PDF-Export ist ausgelassen, bis der PO den Umfang festlegt (offene Frage 1).
 */
final class GrossanlassClosureService
{
    /** Bewegungen, die Material aus dem Bestand nehmen (alles ausser Eingang und dessen Gegenbuchung). */
    private const OUTGOING = [
        DepartmentGrossanlassChargeMovement::KIND_RETURNED_TO_STORE,
        DepartmentGrossanlassChargeMovement::KIND_RETURNED_TO_OWNER,
        DepartmentGrossanlassChargeMovement::KIND_SOLD_HANDOVER,
        DepartmentGrossanlassChargeMovement::KIND_DISPOSED,
        DepartmentGrossanlassChargeMovement::KIND_CONSUMED,
        DepartmentGrossanlassChargeMovement::KIND_LOST,
        DepartmentGrossanlassChargeMovement::KIND_HANDED_TO_ORGANISATION,
    ];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly GrossanlassAccessService $access,
        private readonly GrossanlassGmailAccountService $mailboxes,
    ) {
    }

    /** Wer den Abschluss sehen und die Prüfliste lesen darf. */
    public function canSee(User $user, Department $department): bool
    {
        $role = $this->access->membershipRole($user, $department) ?? '';

        return GrossanlassAccessRoles::isOneOf($role, ['mw', 'cmw', 'dc', 'lw', 'clw', 'hv', 'subhv']);
    }

    /**
     * Die Stelle, für die der Benutzer freigeben darf: `mw`, `dc` oder `lw` (nur der Rollenchef), sonst null.
     */
    public function approvalRole(User $user, Department $department): ?string
    {
        $membership = $this->entityManager->getRepository(Membership::class)->findOneBy(['userId' => $user->getId(), 'departmentId' => $department->getId()]);
        if (!$membership instanceof Membership) {
            return null;
        }
        $role = GrossanlassAccessRoles::normalize((string) ($membership->getRole() ?? ''));

        return match (true) {
            $role === 'mw' => 'mw',
            $role === 'dc' => 'dc',
            $role === 'lw' && $membership->isRoleChief() => 'lw',
            default => null,
        };
    }

    /** @return array<string, mixed> */
    public function status(Department $department, User $user): array
    {
        $this->assertGrossanlass($department);
        if (!$this->canSee($user, $department)) {
            throw new \RuntimeException('Keine Berechtigung für den Abschluss');
        }
        $approvals = [];
        foreach ($this->approvals($department) as $row) {
            $approvals[$row->getRole()] = ['user_id' => $row->getUserId(), 'approved_at' => $row->getApprovedAt()->format(\DateTimeInterface::ATOM)];
        }
        $checklist = $this->checklist($department);

        return [
            'archived' => $department->isArchived(),
            'archived_at' => $department->getArchivedAt()?->format(\DateTimeInterface::ATOM),
            'archive_reason' => $department->getArchiveReason(),
            'checklist' => $checklist['items'],
            'not_checked' => $checklist['not_checked'],
            'open_count' => $checklist['open_count'],
            'approvals' => $approvals,
            'missing_approvals' => array_values(array_diff(DepartmentGrossanlassClosureApproval::ROLES, array_keys($approvals))),
            'my_approval_role' => $this->approvalRole($user, $department),
            'can_close' => $this->approvalRole($user, $department) !== null && !$department->isArchived(),
        ];
    }

    /**
     * Prüfliste der offenen Punkte. Verkäufe und Zahlungen werden noch nicht geprüft (siehe `not_checked`).
     *
     * @return array{items: list<array<string, mixed>>, not_checked: list<string>, open_count: int}
     */
    public function checklist(Department $department): array
    {
        $onHand = $this->onHand($department);
        $sums = ['own' => ['charges' => 0, 'units' => 0], 'loan' => ['charges' => 0, 'units' => 0]];
        foreach ($onHand as $row) {
            if ($row['qty'] <= 0) {
                continue;
            }
            $bucket = $row['owner_kind'] === DepartmentGrossanlassCommitment::OWNER_GROSSANLASS ? 'own' : 'loan';
            ++$sums[$bucket]['charges'];
            $sums[$bucket]['units'] += $row['qty'];
        }
        $own = $sums['own'];
        $loan = $sums['loan'];
        $conn = $this->entityManager->getConnection();
        $openOrders = (int) $conn->fetchOne(
            "SELECT COUNT(*) FROM activity_grossanlass_procurement_order o
             JOIN activity_grossanlass_procurement_line l ON l.id = o.procurement_line_id
             WHERE l.department_id = ? AND o.status = 'confirmed'
               AND (o.approval_status = 'pending' OR COALESCE((
                    SELECT SUM(CASE WHEN m.kind = 'receipt_reversed' THEN -m.quantity ELSE m.quantity END)
                    FROM department_grossanlass_charge_movement m
                    JOIN department_grossanlass_commitment c ON c.id = m.commitment_id
                    WHERE c.order_id = o.id AND m.kind IN ('received', 'receipt_reversed')), 0) < COALESCE(o.quantity, l.quantity))",
            [$department->getId()],
        );
        $openEinsaetze = (int) $conn->fetchOne(
            "SELECT COUNT(*) FROM department_grossanlass_einsatz WHERE department_id = ? AND kind = 'einsatz' AND status IN ('planned', 'pending', 'issued')",
            [$department->getId()],
        );

        // Verkäufe: Reservierungen im Shop, die noch nicht übergeben sind (reserviert oder bestätigt, nicht verfallen).
        $openSales = (int) $conn->fetchOne(
            "SELECT COUNT(*) FROM department_grossanlass_offer_reservation r
             JOIN department_grossanlass_offer o ON o.id = r.offer_id
             WHERE o.department_id = ? AND (r.status = 'confirmed' OR (r.status = 'reserved' AND r.expires_at > now()))",
            [$department->getId()],
        );

        $items = [
            ['id' => 'material_on_hand', 'count' => $own['charges'], 'units' => $own['units'], 'open' => $own['charges'] > 0, 'resolvable' => true],
            ['id' => 'loan_on_hand', 'count' => $loan['charges'], 'units' => $loan['units'], 'open' => $loan['charges'] > 0, 'resolvable' => false],
            ['id' => 'open_orders', 'count' => $openOrders, 'units' => null, 'open' => $openOrders > 0, 'resolvable' => false],
            ['id' => 'open_sales', 'count' => $openSales, 'units' => null, 'open' => $openSales > 0, 'resolvable' => false],
            ['id' => 'open_einsaetze', 'count' => $openEinsaetze, 'units' => null, 'open' => $openEinsaetze > 0, 'resolvable' => false],
        ];

        return [
            'items' => $items,
            'not_checked' => ['payments'],
            'open_count' => count(array_filter($items, static fn (array $i): bool => $i['open'])),
        ];
    }

    /** Freigabe des Abschlusses durch die eigene Stelle (mehrfaches Freigeben ändert nichts). */
    public function approve(Department $department, User $user): array
    {
        $this->assertOpen($department);
        $role = $this->approvalRole($user, $department);
        if ($role === null) {
            throw new \RuntimeException('Den Abschluss geben ga-mw, ga-dc und der Rollenchef von ga-lw frei');
        }
        $existing = $this->entityManager->getRepository(DepartmentGrossanlassClosureApproval::class)->findOneBy(['departmentId' => $department->getId(), 'role' => $role]);
        if (!$existing instanceof DepartmentGrossanlassClosureApproval) {
            $this->entityManager->persist(new DepartmentGrossanlassClosureApproval($department->getId(), $role, $user->getId()));
            $this->entityManager->flush();
        }

        return $this->status($department, $user);
    }

    /** Zieht die eigene Freigabe zurück (solange nicht archiviert). */
    public function withdraw(Department $department, User $user): array
    {
        $this->assertOpen($department);
        $role = $this->approvalRole($user, $department);
        if ($role === null) {
            throw new \RuntimeException('Den Abschluss geben ga-mw, ga-dc und der Rollenchef von ga-lw frei');
        }
        foreach ($this->entityManager->getRepository(DepartmentGrossanlassClosureApproval::class)->findBy(['departmentId' => $department->getId(), 'role' => $role]) as $row) {
            $this->entityManager->remove($row);
        }
        $this->entityManager->flush();

        return $this->status($department, $user);
    }

    /**
     * Restbestand des Anlasses an die Organisation übergeben: je Charge im Eigentum des Anlasses eine Bewegung
     * «an Organisation übergeben» über die Menge, die noch da ist.
     *
     * @return array{handed_over: int, units: int}
     */
    public function handOverRemainingStock(Department $department, User $user): array
    {
        $this->assertOpen($department);
        if ($this->approvalRole($user, $department) === null) {
            throw new \RuntimeException('Den Restbestand übergeben ga-mw, ga-dc und der Rollenchef von ga-lw');
        }
        $handed = 0;
        $units = 0;
        foreach ($this->onHand($department) as $row) {
            if ($row['qty'] <= 0 || $row['owner_kind'] !== DepartmentGrossanlassCommitment::OWNER_GROSSANLASS) {
                continue;
            }
            $commitment = $this->entityManager->find(DepartmentGrossanlassCommitment::class, $row['id']);
            if (!$commitment instanceof DepartmentGrossanlassCommitment) {
                continue;
            }
            $movement = new DepartmentGrossanlassChargeMovement();
            $movement->setCommitment($commitment);
            $movement->setKind(DepartmentGrossanlassChargeMovement::KIND_HANDED_TO_ORGANISATION);
            $movement->setQuantity($row['qty']);
            $movement->setCreatedByUser($user);
            $movement->setNote('Restbestand beim Abschluss an die Organisation übergeben');
            $this->entityManager->persist($movement);
            ++$handed;
            $units += $row['qty'];
        }
        $this->entityManager->flush();

        return ['handed_over' => $handed, 'units' => $units];
    }

    /**
     * Archivieren: nur mit den Freigaben aller drei Stellen; offene Punkte der Prüfliste nur mit Begründung. Danach
     * schreibgeschützt (Sperre im Request), Zugänge beendet. Wird nicht wieder geöffnet.
     *
     * @return array<string, mixed>
     */
    public function archive(Department $department, User $user, ?string $reason): array
    {
        $this->assertOpen($department);
        if ($this->approvalRole($user, $department) === null) {
            throw new \RuntimeException('Den Abschluss geben ga-mw, ga-dc und der Rollenchef von ga-lw frei');
        }
        $have = array_map(static fn (DepartmentGrossanlassClosureApproval $a): string => $a->getRole(), $this->approvals($department));
        $missing = array_values(array_diff(DepartmentGrossanlassClosureApproval::ROLES, $have));
        if ($missing !== []) {
            throw new \InvalidArgumentException('Es fehlen Freigaben: ' . implode(', ', $missing));
        }
        $checklist = $this->checklist($department);
        $reason = trim((string) $reason);
        if ($checklist['open_count'] > 0 && $reason === '') {
            throw new \InvalidArgumentException('Es sind noch Punkte offen: ohne Begründung kann nicht archiviert werden');
        }

        $this->entityManager->wrapInTransaction(function () use ($department, $user, $reason): void {
            $department->archive(new \DateTime(), $user, $reason === '' ? null : $reason);
            $this->endAccess($department);
        });

        return $this->status($department, $user);
    }

    /** Beendet die Zugänge: Helferlinks, Fremdtool-Schlüssel, Shop-Angebote und Postfächer. */
    private function endAccess(Department $department): void
    {
        foreach ($this->entityManager->getRepository(DepartmentGrossanlassHelperAccess::class)->findBy(['departmentId' => $department->getId(), 'revokedAt' => null]) as $row) {
            $row->revoke();
        }
        foreach ($this->entityManager->getRepository(DepartmentGrossanlassApiKey::class)->findBy(['departmentId' => $department->getId(), 'revokedAt' => null]) as $row) {
            $row->revoke();
        }
        foreach ($this->entityManager->getRepository(DepartmentGrossanlassOffer::class)->findBy(['departmentId' => $department->getId(), 'status' => [DepartmentGrossanlassOffer::STATUS_DRAFT, DepartmentGrossanlassOffer::STATUS_PUBLISHED]]) as $offer) {
            $offer->setStatus(DepartmentGrossanlassOffer::STATUS_CLOSED);
        }
        $this->entityManager->flush();
        $this->mailboxes->disconnectAll($department);
    }

    /** @return list<DepartmentGrossanlassClosureApproval> */
    private function approvals(Department $department): array
    {
        return array_values($this->entityManager->getRepository(DepartmentGrossanlassClosureApproval::class)->findBy(['departmentId' => $department->getId()]));
    }

    /**
     * Menge pro Charge, die noch beim Anlass ist: erhalten minus alles, was ausgebucht wurde.
     *
     * @return list<array{id: string, owner_kind: string, qty: int}>
     */
    private function onHand(Department $department): array
    {
        $rows = $this->entityManager->getConnection()->fetchAllAssociative(
            "SELECT c.id, c.owner_kind,
                    COALESCE(SUM(CASE WHEN m.kind = 'received' THEN m.quantity WHEN m.kind = 'receipt_reversed' THEN -m.quantity
                                      WHEN m.kind IN ('" . implode("','", self::OUTGOING) . "') THEN -m.quantity ELSE 0 END), 0) AS qty
             FROM department_grossanlass_commitment c
             LEFT JOIN department_grossanlass_charge_movement m ON m.commitment_id = c.id
             WHERE c.department_id = ?
             GROUP BY c.id, c.owner_kind",
            [$department->getId()],
        );

        return array_map(static fn (array $r): array => ['id' => (string) $r['id'], 'owner_kind' => (string) $r['owner_kind'], 'qty' => (int) $r['qty']], $rows);
    }

    private function assertGrossanlass(Department $department): void
    {
        $this->access->assertGrossanlassDepartment($department);
    }

    private function assertOpen(Department $department): void
    {
        $this->assertGrossanlass($department);
        if ($department->isArchived()) {
            throw new \InvalidArgumentException('Der Anlass ist abgeschlossen und wird nicht wieder geöffnet');
        }
    }
}
