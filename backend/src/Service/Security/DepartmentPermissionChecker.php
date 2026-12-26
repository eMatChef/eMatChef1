<?php

declare(strict_types=1);

namespace App\Service\Security;

use App\Entity\Department;
use App\Entity\GroupMembership;
use App\Entity\Membership;
use App\Entity\User;
use App\Security\Permission\DepartmentPermission;
use App\Security\Permission\DepartmentPermissionMatrix;
use App\Security\Permission\GrossanlassPermission;
use App\Service\Admin\AdminCapabilityChecker;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * Zentrale Prüfstelle für Department-Rechte (Matrix: {@see DepartmentPermissionMatrix}). Superadmin, Orgchef und
 * Suborgchef haben im Scope nur die Struktur- und Mitgliederrechte der Matrix (`admin`); alles andere kommt aus der
 * Mitgliedschaftsrolle im Department (Entscheid PO, 2026-10-27/2026-12-18).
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

    /**
     * Alle Rechte der Person im Department (sortiert), wie {@see can()} sie je Schlüssel gewährt; im Grossanlass dazu die
     * `ga.*`-Schlüssel der Mitgliedsrolle ({@see GrossanlassPermission}). Für Anzeige und Menü (GET /api/auth/session).
     *
     * @return list<string>
     */
    public function grantedFor(User $user, string $departmentId): array
    {
        $department = $this->entityManager->getRepository(Department::class)->find($departmentId);
        if (!$department instanceof Department) {
            return [];
        }

        return $this->grantedForRole($user, $department, $this->membershipRole($user, $departmentId));
    }

    /**
     * Wie {@see grantedFor()}, mit bereits geladener Mitgliedsrolle (null = keine Mitgliedschaft), ohne weitere Abfrage
     * der Mitgliedschaft.
     *
     * @return list<string>
     */
    public function grantedForRole(User $user, Department $department, ?string $role): array
    {
        $role = $role !== null ? strtolower(trim($role)) : null;
        $admin = $this->adminCapabilities->canAdministerDepartment($user, $department->getId());
        $prefix = $department->isGrossanlass() ? 'ga-' : 'dep-';
        $memberRole = $role !== null && str_starts_with($role, $prefix) ? $role : null;

        $granted = array_filter(
            DepartmentPermission::all(),
            static fn (string $permission): bool => ($admin && DepartmentPermissionMatrix::adminScopeGrants($permission))
                || DepartmentPermissionMatrix::allows($memberRole, $permission),
        );
        if ($department->isGrossanlass() && $memberRole !== null) {
            $granted = [...$granted, ...GrossanlassPermission::grantedFor($memberRole)];
            if ($this->isProcurementDelegate($user, (string) $department->getId())) {
                $granted[] = GrossanlassPermission::PROCUREMENT_DELEGATE;
            }
        }
        sort($granted);

        return $granted;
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

    /** Gleiche Quelle wie `GrossanlassAccessService::resolveProcurementGroupScope`: Ressort-Mitgliedschaft mit `can_procure`. */
    private function isProcurementDelegate(User $user, string $departmentId): bool
    {
        $memberships = $this->entityManager->getRepository(GroupMembership::class)
            ->findBy(['userId' => $user->getId(), 'canProcure' => true]);
        foreach ($memberships as $membership) {
            if ($membership instanceof GroupMembership && $membership->getGroup()->getDepartmentId() === $departmentId) {
                return true;
            }
        }

        return false;
    }

    private function hasMembership(User $user, ?string $departmentId): bool
    {
        return $departmentId !== null && $departmentId !== '' && $this->membershipRole($user, $departmentId) !== null;
    }
}
