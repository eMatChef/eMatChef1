<?php

declare(strict_types=1);

namespace App\Service\Security;

use App\Entity\Department;
use App\Entity\Membership;
use App\Entity\User;
use App\Security\Permission\DepartmentPermissionMatrix;
use App\Service\Admin\AdminCapabilityChecker;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * Zentrale Prüfstelle für Department-Rechte (Matrix: {@see DepartmentPermissionMatrix}). Superadmin darf alles,
 * Admin im Scope nur, wo die Matrix es vorsieht; sonst zählt die Mitgliedschaftsrolle im Department.
 */
final class DepartmentPermissionChecker
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly AdminCapabilityChecker $adminCapabilities,
    ) {
    }

    public function can(?User $user, ?string $departmentId, string $permission): bool
    {
        if (!$user instanceof User || $departmentId === null || $departmentId === '') {
            return false;
        }
        if ($this->adminCapabilities->isSuperAdmin($user)) {
            return true;
        }
        if (DepartmentPermissionMatrix::adminScopeGrants($permission)
            && $this->adminCapabilities->canAdministerDepartment($user, $departmentId)) {
            return true;
        }
        $department = $this->entityManager->getRepository(Department::class)->find($departmentId);
        $role = $this->membershipRole($user, $departmentId);
        if (!$department instanceof Department || $role === null) {
            return false;
        }

        return DepartmentPermissionMatrix::allows($role, $permission)
            && str_starts_with($role, $department->isGrossanlass() ? 'ga-' : 'dep-');
    }

    public function deny(?User $user, ?string $departmentId, string $permission): ?JsonResponse
    {
        if (!$user instanceof User) {
            return new JsonResponse(['error' => 'Nicht authentifiziert'], 401);
        }
        if ($this->can($user, $departmentId, $permission)) {
            return null;
        }

        return new JsonResponse([
            'error' => $this->hasMembership($user, $departmentId)
                ? 'Keine Berechtigung für diese Aktion'
                : 'Kein Zugriff auf dieses Department',
        ], 403);
    }

    public function membershipRole(User $user, string $departmentId): ?string
    {
        $membership = $this->entityManager->getRepository(Membership::class)
            ->findOneBy(['userId' => $user->getId(), 'departmentId' => $departmentId]);

        return $membership instanceof Membership ? strtolower(trim((string) $membership->getRole())) : null;
    }

    private function hasMembership(User $user, ?string $departmentId): bool
    {
        return $departmentId !== null && $departmentId !== '' && $this->membershipRole($user, $departmentId) !== null;
    }
}
