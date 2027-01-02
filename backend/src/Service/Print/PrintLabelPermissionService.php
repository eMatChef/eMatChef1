<?php

declare(strict_types=1);

namespace App\Service\Print;

use App\Entity\Activity;
use App\Entity\Department;
use App\Entity\Membership;
use App\Entity\User;
use App\Entity\WorkshopTicket;
use App\Security\Permission\DepartmentPermission;
use App\Service\ActivityAccessService;
use App\Service\Admin\AdminCapabilityChecker;
use App\Service\Security\DepartmentPermissionChecker;
use Doctrine\ORM\EntityManagerInterface;

/** Wer Etiketten und Blätter aus Listen und dem Druckkorb drucken darf (Issue #581). */
final class PrintLabelPermissionService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private DepartmentPermissionChecker $permissions,
        private ActivityAccessService $activityAccess,
        private AdminCapabilityChecker $adminCapabilities,
    ) {
    }

    public function canManageMaterialLabels(?User $user, string $departmentId): bool
    {
        return $this->permissions->can($user, $departmentId, DepartmentPermission::MATERIAL_MANAGE);
    }

    public function canManageWorkshopLabels(?User $user, WorkshopTicket $ticket): bool
    {
        if ($this->adminCapabilities->canAdministerDepartment($user, $ticket->getDepartmentId())) {
            return true;
        }

        return $this->permissions->can($user, $ticket->getDepartmentId(), DepartmentPermission::WORKSHOP_MANAGE);
    }

    public function canPrintActivityLabel(?User $user, Activity $activity): bool
    {
        if (!$user instanceof User) {
            return false;
        }
        if ($this->canManageMaterialLabels($user, $activity->getDepartmentId())) {
            return true;
        }

        $responsibleId = $activity->getResponsibleUserId();

        return $responsibleId !== null && $responsibleId === $user->getId()
            && $this->isDepartmentMember($user, $activity->getDepartmentId());
    }

    public function canViewActivitySheet(?User $user, Activity $activity): bool
    {
        return $user instanceof User && $this->activityAccess->canUserViewActivity($user, $activity);
    }

    public function canViewWorkshopSheet(?User $user, WorkshopTicket $ticket): bool
    {
        if (!$user instanceof User) {
            return false;
        }
        if ($this->adminCapabilities->canAdministerDepartment($user, $ticket->getDepartmentId())) {
            return true;
        }

        return $this->isDepartmentMember($user, $ticket->getDepartmentId());
    }

    public function assertCanWritePrintCartItem(?User $user, string $departmentId, string $entityType, ?string $entityId = null): bool
    {
        if (!$this->isDepartmentMember($user, $departmentId)) {
            return false;
        }
        $type = strtolower($entityType);
        if ($type === 'activity' && $entityId !== null) {
            $activity = $this->entityManager->find(Activity::class, $entityId);

            return $activity instanceof Activity
                && $activity->getDepartmentId() === $departmentId
                && $this->canPrintActivityLabel($user, $activity);
        }

        return $this->canManageMaterialLabels($user, $departmentId);
    }

    private function isDepartmentMember(?User $user, string $departmentId): bool
    {
        if (!$user instanceof User) {
            return false;
        }
        if ($this->adminCapabilities->canAdministerDepartment($user, $departmentId)) {
            return true;
        }
        $dept = $this->entityManager->find(Department::class, $departmentId);
        if ($dept === null) {
            return false;
        }
        $membership = $this->entityManager->getRepository(Membership::class)->findOneBy([
            'userId' => $user->getId(),
            'departmentId' => $departmentId,
        ]);

        return $membership !== null;
    }
}
