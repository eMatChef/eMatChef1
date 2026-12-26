<?php

declare(strict_types=1);

namespace App\Service\Media;

use App\Entity\AccountingAcquisitionFollowUp;
use App\Entity\AccountingBooking;
use App\Entity\ActivityGrossanlassProcurementQuote;
use App\Entity\DepartmentGrossanlassMap;
use App\Entity\DepartmentGrossanlassUserCard;
use App\Entity\ActivityIssueReport;
use App\Entity\ActivityJsOrder;
use App\Entity\Department;
use App\Entity\Membership;
use App\Entity\RepairOrder;
use App\Entity\User;
use App\Security\Permission\DepartmentPermission;
use App\Security\Permission\DepartmentPermissionMatrix;
use App\Service\Admin\AdminCapabilityChecker;
use App\Service\ActivityAccessService;
use App\Service\Grossanlass\GrossanlassAccessService;
use App\Service\Issue\IssuePhotoAccessService;
use App\Service\Material\MaterialPhotoAccessService;
use App\Service\Supplier\SupplierCompanyAccessService;
use App\Service\Workshop\RepairOrderService;
use App\Service\Workshop\WorkshopPhotoAccessService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class MediaFileAccessService
{


    public function __construct(
        private EntityManagerInterface $entityManager,
        private MaterialPhotoAccessService $materialPhotoAccess,
        private WorkshopPhotoAccessService $workshopPhotoAccess,
        private IssuePhotoAccessService $issuePhotoAccess,
        private ActivityAccessService $activityAccess,
        private GrossanlassAccessService $grossanlassAccess,
        private AdminCapabilityChecker $adminCapabilities,
        private RepairOrderService $repairOrders,
        private SupplierCompanyAccessService $supplierAccess,
    ) {
    }

    public function assertCanView(User $user, string $context, string $departmentId, string $contextId): void
    {
        match ($context) {
            MediaStorageService::CONTEXT_MATERIAL_ITEM => $this->assertMaterial($user, $departmentId, $contextId),
            MediaStorageService::CONTEXT_WORKSHOP_TICKET => $this->assertWorkshop($user, $departmentId, $contextId),
            MediaStorageService::CONTEXT_ISSUE_REPORT => $this->assertIssue($user, $departmentId, $contextId),
            MediaStorageService::CONTEXT_ACCOUNTING_BOOKING => $this->assertAccountingBooking($user, $departmentId, $contextId),
            MediaStorageService::CONTEXT_ACCOUNTING_FOLLOW_UP => $this->assertAccountingFollowUp($user, $departmentId, $contextId),
            MediaStorageService::CONTEXT_ACTIVITY_JS_ORDER => $this->assertJsOrder($user, $departmentId, $contextId),
            MediaStorageService::CONTEXT_GROSSANLASS_PROCUREMENT_QUOTE => $this->assertGrossanlassQuote($user, $departmentId, $contextId),
            MediaStorageService::CONTEXT_GROSSANLASS_USER_CARD => $this->assertGrossanlassUserCard($user, $departmentId, $contextId),
            MediaStorageService::CONTEXT_GROSSANLASS_MAIL_ATTACHMENT => $this->assertGrossanlassMailAttachment($user, $departmentId),
            MediaStorageService::CONTEXT_GROSSANLASS_MAP => $this->assertGrossanlassMap($user, $departmentId, $contextId),
            MediaStorageService::CONTEXT_GROSSANLASS_REPORT => $this->assertGrossanlassReport($user, $departmentId, $contextId),
            MediaStorageService::CONTEXT_USER_DRIVE_LICENSE => $this->assertOwnDriveLicense($user, $contextId),
            MediaStorageService::CONTEXT_REPAIR_ORDER => $this->assertRepairOrder($user, $departmentId, $contextId),
            default => throw new \InvalidArgumentException('Ungültiger Medien-Kontext'),
        };
    }

    /** Rechnung am Reparaturauftrag: Werkstatt des Vereins oder Mitglied der beauftragten Firma. */
    private function assertRepairOrder(User $user, string $departmentId, string $orderId): void
    {
        $order = $this->entityManager->find(RepairOrder::class, $orderId);
        if (!$order instanceof RepairOrder || $order->getDepartment()->getId() !== $departmentId) {
            throw new \InvalidArgumentException('Datei nicht gefunden');
        }
        if ($this->repairOrders->canManage($user, $departmentId)) {
            return;
        }
        $companyId = $order->getSupplierCompany()?->getId();
        if ($companyId !== null && !$order->isDraft()) {
            $this->supplierAccess->requireRepairsAccess($user, $companyId);

            return;
        }
        throw new AccessDeniedHttpException('Kein Zugriff auf diese Datei');
    }

    private function assertMaterial(User $user, string $departmentId, string $materialId): void
    {
        $material = $this->materialPhotoAccess->requireMaterialById($materialId);
        if ($material->getDepartmentId() !== $departmentId) {
            throw new \InvalidArgumentException('Datei nicht gefunden');
        }
        $this->materialPhotoAccess->assertCanViewPhoto($user, $material);
    }

    private function assertWorkshop(User $user, string $departmentId, string $ticketId): void
    {
        $ticket = $this->workshopPhotoAccess->requireTicketById($ticketId);
        if ($ticket->getDepartmentId() !== $departmentId) {
            throw new \InvalidArgumentException('Datei nicht gefunden');
        }
        $this->workshopPhotoAccess->assertCanViewTicketPhotos($user, $ticket);
    }

    private function assertIssue(User $user, string $departmentId, string $issueId): void
    {
        $report = $this->entityManager->getRepository(ActivityIssueReport::class)->find($issueId);
        if (!$report instanceof ActivityIssueReport) {
            throw new \InvalidArgumentException('Datei nicht gefunden');
        }
        $activity = $report->getActivity();
        if ($activity->getDepartmentId() !== $departmentId) {
            throw new \InvalidArgumentException('Datei nicht gefunden');
        }
        $this->issuePhotoAccess->assertCanViewPhoto($user, $activity, $report);
    }

    private function assertAccountingBooking(User $user, string $departmentId, string $bookingId): void
    {
        $this->assertAccountingMwOrDc($user, $departmentId);
        $booking = $this->entityManager->find(AccountingBooking::class, $bookingId);
        if (!$booking instanceof AccountingBooking || $booking->getDepartment()->getId() !== $departmentId) {
            throw new \InvalidArgumentException('Datei nicht gefunden');
        }
    }

    private function assertAccountingFollowUp(User $user, string $departmentId, string $followUpId): void
    {
        $this->assertAccountingMwOrDc($user, $departmentId);
        $followUp = $this->entityManager->find(AccountingAcquisitionFollowUp::class, $followUpId);
        if (!$followUp instanceof AccountingAcquisitionFollowUp || $followUp->getDepartment()->getId() !== $departmentId) {
            throw new \InvalidArgumentException('Datei nicht gefunden');
        }
    }

    private function assertJsOrder(User $user, string $departmentId, string $orderId): void
    {
        $order = $this->entityManager->find(ActivityJsOrder::class, $orderId);
        if (!$order instanceof ActivityJsOrder) {
            throw new \InvalidArgumentException('Datei nicht gefunden');
        }
        $activity = $order->getActivity();
        if ($activity->getDepartmentId() !== $departmentId) {
            throw new \InvalidArgumentException('Datei nicht gefunden');
        }
        if (!$this->activityAccess->canUserViewActivity($user, $activity)) {
            throw new AccessDeniedHttpException('Kein Zugriff auf diese Datei');
        }
    }

    private function assertGrossanlassQuote(User $user, string $departmentId, string $quoteId): void
    {
        $department = $this->entityManager->find(Department::class, $departmentId);
        if (!$department instanceof Department) {
            throw new \InvalidArgumentException('Datei nicht gefunden');
        }
        $this->grossanlassAccess->assertGrossanlassDepartment($department);
        if (!$this->grossanlassAccess->canManageProcurement($user, $department)) {
            throw new AccessDeniedHttpException('Kein Zugriff auf diese Datei');
        }
        $quote = $this->entityManager->find(ActivityGrossanlassProcurementQuote::class, $quoteId);
        if (!$quote instanceof ActivityGrossanlassProcurementQuote) {
            throw new \InvalidArgumentException('Datei nicht gefunden');
        }
        if ($quote->getProcurementLine()->getDepartmentId() !== $departmentId) {
            throw new \InvalidArgumentException('Datei nicht gefunden');
        }
    }

    /** Berichte: Abschluss und Zwischenstand nur für die Freigabestellen, Einzelaufträge für die Anlassübersicht (Serie `auftrag-…`). */
    private function assertGrossanlassReport(User $user, string $departmentId, string $series): void
    {
        $department = $this->entityManager->find(Department::class, $departmentId);
        if (!$department instanceof Department) {
            throw new \InvalidArgumentException('Datei nicht gefunden');
        }
        $this->grossanlassAccess->assertGrossanlassDepartment($department);
        $allowed = str_starts_with($series, 'auftrag-')
            ? $this->grossanlassAccess->canSeeAnlassOverview($user, $department)
            : $this->grossanlassAccess->canApproveClosure($user, $department);
        if (!$allowed) {
            throw new AccessDeniedHttpException('Kein Zugriff auf diese Datei');
        }
    }

    private function assertGrossanlassMap(User $user, string $departmentId, string $mapId): void
    {
        $department = $this->entityManager->find(Department::class, $departmentId);
        if (!$department instanceof Department) {
            throw new \InvalidArgumentException('Datei nicht gefunden');
        }
        $this->grossanlassAccess->assertGrossanlassDepartment($department);
        $map = $this->entityManager->find(DepartmentGrossanlassMap::class, $mapId);
        if (!$map instanceof DepartmentGrossanlassMap || $map->getDepartmentId() !== $departmentId) {
            throw new \InvalidArgumentException('Datei nicht gefunden');
        }
        if ($this->grossanlassAccess->canSeeAnlassOverview($user, $department)
            || $this->grossanlassAccess->canSubmitEinsatz($user, $department)
            || $this->grossanlassAccess->canOperateAusgabe($user, $department)
            || $this->grossanlassAccess->membershipRole($user, $department) !== null
        ) {
            return;
        }
        throw new AccessDeniedHttpException('Kein Zugriff auf diese Datei');
    }

    private function assertGrossanlassMailAttachment(User $user, string $departmentId): void
    {
        $department = $this->entityManager->find(Department::class, $departmentId);
        if (!$department instanceof Department) {
            throw new \InvalidArgumentException('Datei nicht gefunden');
        }
        $this->grossanlassAccess->assertGrossanlassDepartment($department);
        if (!$this->grossanlassAccess->canWorkMailbox($user, $department)
            && !$this->grossanlassAccess->canManageProcurement($user, $department)
        ) {
            throw new AccessDeniedHttpException('Kein Zugriff auf diese Datei');
        }
    }

    private function assertGrossanlassUserCard(User $user, string $departmentId, string $subjectUserId): void
    {
        $department = $this->entityManager->find(Department::class, $departmentId);
        if (!$department instanceof Department) {
            throw new \InvalidArgumentException('Datei nicht gefunden');
        }
        $this->grossanlassAccess->assertGrossanlassDepartment($department);
        if (!$this->grossanlassAccess->canSeeAnlassOverview($user, $department)
            && !$this->grossanlassAccess->canVerifyDriveCard($user, $department)
        ) {
            throw new AccessDeniedHttpException('Kein Zugriff auf diese Datei');
        }
        $card = $this->entityManager->getRepository(DepartmentGrossanlassUserCard::class)->find([
            'departmentId' => $departmentId,
            'userId' => $subjectUserId,
        ]);
        if (!$card instanceof DepartmentGrossanlassUserCard) {
            throw new \InvalidArgumentException('Datei nicht gefunden');
        }
    }

    public function assertCanBrowseDepartmentMedia(User $user, string $departmentId): void
    {
        if ($this->adminCapabilities->canAdministerDepartment($user, $departmentId)) {
            return;
        }

        $membership = $this->entityManager->getRepository(Membership::class)
            ->findOneBy(['userId' => $user->getId(), 'departmentId' => $departmentId]);
        if (!$membership instanceof Membership) {
            throw new AccessDeniedHttpException('Kein Zugriff auf die Mediathek');
        }

        $role = strtolower(trim((string) ($membership->getRole() ?? '')));
        if (\in_array($role, DepartmentPermissionMatrix::BASIC_MEMBER_ROLES, true)) {
            throw new AccessDeniedHttpException('Kein Zugriff auf die Mediathek');
        }
    }

    /** Buchhaltung nur über die Mitgliedschaft, auch für Superadmin und Orgchef/Suborgchef (Entscheid PO, 2026-10-27). */
    private function assertAccountingMwOrDc(User $user, string $departmentId): void
    {
        $membership = $this->entityManager->getRepository(Membership::class)
            ->findOneBy(['userId' => $user->getId(), 'departmentId' => $departmentId]);
        if (!$membership instanceof Membership) {
            throw new AccessDeniedHttpException('Kein Zugriff auf diese Datei');
        }
        $role = strtolower(trim((string) ($membership->getRole() ?? '')));
        if (!DepartmentPermissionMatrix::allows($role, DepartmentPermission::ACCOUNTING_MANAGE)) {
            throw new AccessDeniedHttpException('Kein Zugriff auf diese Datei');
        }
    }

    private function assertOwnDriveLicense(User $user, string $contextId): void
    {
        if ($user->getId() === $contextId) {
            return;
        }
        if ($this->adminCapabilities->isSuperAdmin($user)) {
            return;
        }
        // Orgchef/Suborgchef nur für Personen mit Mitgliedschaft in ihrem Verwaltungsbereich
        if ($this->adminCapabilities->hasGlobalAdminRole($user)) {
            foreach ($this->entityManager->getRepository(Membership::class)->findBy(['userId' => $contextId]) as $membership) {
                if ($this->adminCapabilities->canAdministerDepartment($user, $membership->getDepartmentId())) {
                    return;
                }
            }
        }

        throw new AccessDeniedHttpException('Kein Zugriff auf diese Datei');
    }
}
