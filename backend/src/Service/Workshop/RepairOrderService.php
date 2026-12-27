<?php

declare(strict_types=1);

namespace App\Service\Workshop;

use App\Entity\Department;
use App\Entity\Membership;
use App\Entity\RepairOrder;
use App\Entity\SupplierCompany;
use App\Entity\User;
use App\Entity\WorkshopTicket;
use App\Entity\WorkshopTicketHistory;
use App\Security\Permission\DepartmentPermission;
use App\Security\Permission\DepartmentPermissionMatrix;
use App\Service\Admin\AdminCapabilityChecker;
use App\Service\Media\MediaStorageService;
use App\Service\Supplier\SupplierFavoriteService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Reparaturauftrag mit mehreren Tickets (docs/supplier/reparaturen-firmen.md, 4.3). Die Tickets behalten ihren eigenen
 * Ablauf (Firma schliesst jedes Ticket mit Betrag ab, das schreibt die Reparaturhistorie); der Auftrag bündelt Lieferung,
 * Kostendach, Status und Rechnung.
 */
class RepairOrderService
{
    private const EXTERNAL_STRATEGIES = [WorkshopTicket::STRATEGY_EXTERNAL_REPAIR, WorkshopTicket::STRATEGY_EXTERNAL_CLEANING];
    private const UNSENT_PHASES = [null, WorkshopTicket::PHASE_PLANNING, WorkshopTicket::PHASE_READY];

    public function __construct(
        private EntityManagerInterface $entityManager,
        private AdminCapabilityChecker $adminCapabilities,
        private SupplierFavoriteService $favorites,
        private WorkshopSendToSupplierService $sendToSupplier,
        private MediaStorageService $mediaStorage,
    ) {
    }

    /** Werkstatt verwalten (mw/dc) oder Department-Admin. */
    public function canManage(User $user, string $departmentId): bool
    {
        if ($this->adminCapabilities->canAdministerDepartment($user, $departmentId)) {
            return true;
        }
        $membership = $this->entityManager->getRepository(Membership::class)
            ->findOneBy(['userId' => $user->getId(), 'departmentId' => $departmentId]);

        return $membership instanceof Membership
            && DepartmentPermissionMatrix::allows(strtolower(trim((string) $membership->getRole())), DepartmentPermission::WORKSHOP_MANAGE);
    }

    /** @return list<RepairOrder> */
    public function listForDepartment(string $departmentId): array
    {
        return $this->entityManager->getRepository(RepairOrder::class)
            ->findBy(['department' => $departmentId], ['createdAt' => 'DESC']);
    }

    /** @return list<RepairOrder> Entwürfe sieht die Firma nicht. */
    public function listForSupplier(string $companyId): array
    {
        return $this->entityManager->createQueryBuilder()
            ->select('o')
            ->from(RepairOrder::class, 'o')
            ->where('o.supplierCompany = :company')
            ->andWhere('o.status <> :draft')
            ->setParameter('company', $companyId)
            ->setParameter('draft', RepairOrder::STATUS_DRAFT)
            ->orderBy('o.updatedAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    public function requireForDepartment(string $departmentId, string $orderId): RepairOrder
    {
        $order = $this->entityManager->find(RepairOrder::class, $orderId);
        if (!$order instanceof RepairOrder || $order->getDepartment()->getId() !== $departmentId) {
            throw new \OutOfBoundsException('Auftrag nicht gefunden');
        }

        return $order;
    }

    public function requireForSupplier(string $companyId, string $orderId): RepairOrder
    {
        $order = $this->entityManager->find(RepairOrder::class, $orderId);
        if (!$order instanceof RepairOrder || $order->getSupplierCompany()?->getId() !== $companyId || $order->isDraft()) {
            throw new \OutOfBoundsException('Auftrag nicht gefunden');
        }

        return $order;
    }

    /** @param array<string, mixed> $data */
    public function create(Department $department, User $user, array $data): RepairOrder
    {
        $company = $this->resolveCompany($data['supplier_company_id'] ?? null, (string) $department->getId());
        $order = new RepairOrder($department, $company, $user);
        $this->entityManager->persist($order);
        $this->applyDraftFields($order, $data);
        $this->entityManager->flush();

        return $order;
    }

    /** @param array<string, mixed> $data */
    public function updateDraft(RepairOrder $order, array $data): RepairOrder
    {
        if (!$order->isDraft()) {
            throw new \DomainException('Nur Entwürfe können bearbeitet werden');
        }
        if (\array_key_exists('supplier_company_id', $data)) {
            $order->setSupplierCompany($this->resolveCompany($data['supplier_company_id'], (string) $order->getDepartment()->getId()));
        }
        $this->applyDraftFields($order, $data);
        $order->touch();
        $this->entityManager->flush();

        return $order;
    }

    public function departmentTransition(RepairOrder $order, string $to, User $user): RepairOrder
    {
        if ($to === RepairOrder::STATUS_SUBMITTED) {
            $this->submit($order, $user);
        } else {
            $order->transition('department', $to);
            if ($to === RepairOrder::STATUS_CANCELLED) {
                // Tickets gehen zurück in die Werkstatt; bereits gesendete bleiben der Firma zugewiesen.
                foreach ($order->getTickets()->toArray() as $ticket) {
                    $ticket->setRepairOrder(null);
                    $this->history($ticket, $user, ['repair_order_id' => ['old' => $order->getId(), 'new' => null]]);
                }
            }
        }
        $this->entityManager->flush();

        return $order;
    }

    /** @param array<string, mixed> $data */
    public function supplierTransition(RepairOrder $order, string $to, array $data): RepairOrder
    {
        if ($to === RepairOrder::STATUS_SHIPPED) {
            if (\array_key_exists('final_amount', $data)) {
                $order->setFinalAmount($this->amount($data['final_amount'], 'final_amount'));
            }
            if ($order->getFinalAmount() === null) {
                throw new \DomainException('Schlussbetrag ist für den Versand erforderlich');
            }
            foreach ($order->getTickets() as $ticket) {
                if (!\in_array($ticket->getStatus(), [WorkshopTicket::STATUS_COMPLETED, WorkshopTicket::STATUS_CANCELLED], true)) {
                    throw new \DomainException('Zuerst alle Tickets des Auftrags abschliessen');
                }
            }
        }
        $order->transition('supplier', $to);
        $this->entityManager->flush();

        return $order;
    }

    /** @param array<string, mixed> $data */
    public function supplierUpdate(RepairOrder $order, array $data): RepairOrder
    {
        if (!$order->isOpen()) {
            throw new \DomainException('Der Auftrag ist abgeschlossen');
        }
        if (\array_key_exists('estimated_total', $data)) {
            $order->applyEstimate($this->amount($data['estimated_total'], 'estimated_total'));
        }
        if (\array_key_exists('final_amount', $data)) {
            $order->setFinalAmount($this->amount($data['final_amount'], 'final_amount'));
            $order->touch();
        }
        $this->entityManager->flush();

        return $order;
    }

    public function attachInvoice(RepairOrder $order, User $user, UploadedFile $file): RepairOrder
    {
        if (\in_array($order->getStatus(), [RepairOrder::STATUS_SUBMITTED, RepairOrder::STATUS_CANCELLED], true)) {
            throw new \DomainException('Rechnung erst nach Annahme des Auftrags');
        }
        $old = $order->getInvoice();
        $order->setInvoice($this->mediaStorage->storeAttachment(
            MediaStorageService::CONTEXT_REPAIR_ORDER,
            (string) $order->getId(),
            (string) $order->getDepartment()->getId(),
            $user,
            $file,
            ['pdf' => true],
        ));
        $order->touch();
        $this->entityManager->flush();
        if (\is_string($old['filename'] ?? null)) {
            try {
                @unlink($this->mediaStorage->resolveStoredFilePath(MediaStorageService::CONTEXT_REPAIR_ORDER, (string) $order->getDepartment()->getId(), (string) $order->getId(), $old['filename']));
            } catch (\InvalidArgumentException) {
                // alte Datei schon weg
            }
        }

        return $order;
    }

    /**
     * @param 'department'|'supplier' $side
     *
     * @return array<string, mixed>
     */
    public function serialize(RepairOrder $order, string $side): array
    {
        $company = $order->getSupplierCompany();
        $contact = $order->getCreatedBy();
        $invoice = $order->getInvoice();
        $transitions = $side === 'supplier' ? RepairOrder::SUPPLIER_TRANSITIONS : RepairOrder::DEPARTMENT_TRANSITIONS;

        return [
            'id' => $order->getId(),
            'status' => $order->getStatus(),
            'allowed_transitions' => $transitions[$order->getStatus()] ?? [],
            'department' => ['id' => $order->getDepartment()->getId(), 'name' => $order->getDepartment()->getName()],
            'supplier_company' => $company ? ['id' => $company->getId(), 'name' => $company->getName()] : null,
            'contact' => $contact ? ['name' => $this->displayName($contact), 'email' => $contact->getProfile()?->getEmail()] : null,
            'delivery_method' => $order->getDeliveryMethod(),
            'return_address' => $order->getReturnAddress(),
            'cost_cap' => $order->getCostCap(),
            'note' => $order->getNote(),
            'estimated_total' => $order->getEstimatedTotal(),
            'final_amount' => $order->getFinalAmount(),
            'invoice' => \is_array($invoice) ? [
                'url' => $invoice['url'] ?? null,
                'original_filename' => $invoice['original_filename'] ?? null,
                'uploaded_at' => $invoice['uploaded_at'] ?? null,
            ] : null,
            'submitted_at' => $order->getSubmittedAt()?->format(\DateTimeInterface::ATOM),
            'completed_at' => $order->getCompletedAt()?->format(\DateTimeInterface::ATOM),
            'created_at' => $order->getCreatedAt()->format(\DateTimeInterface::ATOM),
            'updated_at' => $order->getUpdatedAt()->format(\DateTimeInterface::ATOM),
            'tickets' => array_map(fn (WorkshopTicket $t): array => [
                'id' => $t->getId(),
                'title' => $t->getTitle(),
                'strategy' => $t->getStrategy(),
                'status' => $t->getStatus(),
                'phase' => $t->getPhase(),
                'estimated_cost' => $t->getEstimatedCost(),
                'actual_cost' => $t->getActualCost(),
                'material_item' => ['id' => $t->getMaterialItem()->getId(), 'name' => $t->getMaterialItem()->getName()],
                'serial_number' => $t->getMaterialBatch()?->getSerialNumber(),
                'combo_parts' => $t->getComboPartsSummary(),
            ], array_values($order->getTickets()->toArray())),
        ];
    }

    private function submit(RepairOrder $order, User $user): void
    {
        $company = $order->getSupplierCompany();
        if (!$company instanceof SupplierCompany) {
            throw new \DomainException('Bitte eine Firma wählen');
        }
        $this->assertCompanyAccepts($company, (string) $order->getDepartment()->getId());
        if ($order->getTickets()->isEmpty()) {
            throw new \DomainException('Der Auftrag enthält kein Ticket');
        }
        $order->transition('department', RepairOrder::STATUS_SUBMITTED);
        foreach ($order->getTickets() as $ticket) {
            $ticket->setAssignedToSupplierCompany($company);
            try {
                $changes = $this->sendToSupplier->send($ticket);
            } catch (WorkshopTicketCompletionException $e) {
                throw new \DomainException(sprintf('Ticket «%s»: %s', $ticket->getTitle(), $e->getMessage()));
            }
            $changes['repair_order_id'] = $order->getId();
            $this->history($ticket, $user, array_filter($changes, static fn ($v) => $v !== null));
        }
    }

    /** @param array<string, mixed> $data */
    private function applyDraftFields(RepairOrder $order, array $data): void
    {
        if (\array_key_exists('delivery_method', $data)) {
            $method = $this->text($data['delivery_method']);
            if ($method !== null && !\in_array($method, RepairOrder::DELIVERY_METHODS, true)) {
                throw new \InvalidArgumentException('delivery_method ist ungültig');
            }
            $order->setDeliveryMethod($method);
        }
        if (\array_key_exists('return_address', $data)) {
            $order->setReturnAddress($this->text($data['return_address']));
        }
        if (\array_key_exists('cost_cap', $data)) {
            $order->setCostCap($this->amount($data['cost_cap'], 'cost_cap'));
        }
        if (\array_key_exists('note', $data)) {
            $order->setNote($this->text($data['note']));
        }
        if (\array_key_exists('ticket_ids', $data)) {
            $this->setTickets($order, \is_array($data['ticket_ids']) ? $data['ticket_ids'] : []);
        }
    }

    /** @param array<mixed> $ticketIds */
    private function setTickets(RepairOrder $order, array $ticketIds): void
    {
        $ids = array_values(array_unique(array_map('strval', $ticketIds)));
        $departmentId = (string) $order->getDepartment()->getId();
        $tickets = [];
        foreach ($ids as $id) {
            $ticket = $this->entityManager->find(WorkshopTicket::class, $id);
            if (!$ticket instanceof WorkshopTicket || $ticket->getDepartmentId() !== $departmentId) {
                throw new \InvalidArgumentException('Ticket nicht gefunden: ' . $id);
            }
            $other = $ticket->getRepairOrder();
            if ($other !== null && $other !== $order) {
                throw new \InvalidArgumentException(sprintf('Ticket «%s» ist schon in einem anderen Auftrag', $ticket->getTitle()));
            }
            if (!\in_array($ticket->getStrategy(), self::EXTERNAL_STRATEGIES, true)
                || !\in_array($ticket->getPhase(), self::UNSENT_PHASES, true)
                || \in_array($ticket->getStatus(), [WorkshopTicket::STATUS_COMPLETED, WorkshopTicket::STATUS_CANCELLED], true)
            ) {
                throw new \InvalidArgumentException(sprintf('Ticket «%s» kann nicht in einen Auftrag (nur externe, noch nicht gesendete Tickets)', $ticket->getTitle()));
            }
            $tickets[] = $ticket;
        }
        foreach ($order->getTickets()->toArray() as $ticket) {
            if (!\in_array($ticket, $tickets, true)) {
                $ticket->setRepairOrder(null);
            }
        }
        foreach ($tickets as $ticket) {
            $ticket->setRepairOrder($order);
        }
    }

    private function resolveCompany(mixed $companyId, string $departmentId): ?SupplierCompany
    {
        $id = $this->text($companyId);
        if ($id === null) {
            return null;
        }
        $company = $this->entityManager->find(SupplierCompany::class, $id);
        if (!$company instanceof SupplierCompany) {
            throw new \InvalidArgumentException('Firma nicht gefunden');
        }
        $this->assertCompanyAccepts($company, $departmentId);

        return $company;
    }

    private function assertCompanyAccepts(SupplierCompany $company, string $departmentId): void
    {
        if (!$company->isActive() || !$company->hasCapability(SupplierCompany::CAPABILITY_REPAIRS)) {
            throw new \DomainException('Diese Firma nimmt keine Reparaturaufträge an');
        }
        if (!$this->favorites->acceptsOrdersFrom($company, $departmentId)) {
            throw new \DomainException('Diese Firma nimmt nur Aufträge von ihren Favoriten an');
        }
    }

    private function amount(mixed $value, string $field): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_numeric($value) || (float) $value < 0 || (float) $value >= 1e8) {
            throw new \InvalidArgumentException($field . ' muss ein Betrag ≥ 0 sein');
        }

        return number_format((float) $value, 2, '.', '');
    }

    private function text(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $s = trim((string) $value);

        return $s === '' ? null : $s;
    }

    private function displayName(User $user): string
    {
        $profile = $user->getProfile();
        $name = trim((string) $profile?->getDisplayName());

        return $name !== '' ? $name : (string) $profile?->getEmail();
    }

    /** @param array<string, mixed> $changes */
    private function history(WorkshopTicket $ticket, User $user, array $changes): void
    {
        $history = new WorkshopTicketHistory();
        $history->setWorkshopTicket($ticket);
        $history->setAction(WorkshopTicketHistory::ACTION_UPDATED);
        $history->setSnapshot([
            'status' => $ticket->getStatus(),
            'phase' => $ticket->getPhase(),
            'title' => $ticket->getTitle(),
            'assigned_to_supplier_company_id' => $ticket->getAssignedToSupplierCompanyId(),
        ]);
        $history->setChanges($changes);
        $history->setUser($user);
        $this->entityManager->persist($history);
    }
}
