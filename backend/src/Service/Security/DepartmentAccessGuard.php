<?php

declare(strict_types=1);

namespace App\Service\Security;

use App\Entity\Membership;
use App\Entity\User;
use App\Security\Permission\DepartmentPermission;
use App\Security\Permission\DepartmentPermissionMatrix;
use App\Service\Admin\AdminCapabilityChecker;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * Mandantentrennung für Department-Daten: Zugriff nur mit Mitgliedschaft im Department oder mit Verwaltungszuständigkeit
 * (Superadmin, Orgchef/Suborgchef im Scope-Baum). Eine Mitgliedschaft in Department A öffnet nie Department B, und eine
 * Verwaltungsrolle ersetzt keine operative Rolle; rollenspezifische Rechte prüfen die Aufrufer zusätzlich.
 */
final class DepartmentAccessGuard
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly AdminCapabilityChecker $adminCapabilities,
    ) {
    }

    public function canAccess(?User $user, ?string $departmentId): bool
    {
        if (!$user instanceof User || $departmentId === null || $departmentId === '') {
            return false;
        }
        if ($this->adminCapabilities->canAdministerDepartment($user, $departmentId)) {
            return true;
        }

        return $this->entityManager->getRepository(Membership::class)
            ->findOneBy(['userId' => $user->getId(), 'departmentId' => $departmentId]) instanceof Membership;
    }

    /**
     * Schreibzugriff auf Department-Einstellungen, Kategorien und eigene Vorlagen: Verwaltungszuständige im Baum oder
     * Mitglieder mit dem Recht `department.manage` (Department: dep-mw, dep-dc; GA: ga-mw, ga-cmw, ga-dc). Alle anderen lesen nur.
     */
    public function canManage(?User $user, ?string $departmentId): bool
    {
        if (!$user instanceof User || $departmentId === null || $departmentId === '') {
            return false;
        }
        if ($this->adminCapabilities->canAdministerDepartment($user, $departmentId)) {
            return true;
        }
        $membership = $this->entityManager->getRepository(Membership::class)
            ->findOneBy(['userId' => $user->getId(), 'departmentId' => $departmentId]);
        if (!$membership instanceof Membership) {
            return false;
        }

        return DepartmentPermissionMatrix::allows(strtolower(trim((string) $membership->getRole())), DepartmentPermission::DEPARTMENT_MANAGE);
    }

    public function denyManage(?User $user, ?string $departmentId): ?JsonResponse
    {
        if (!$user instanceof User) {
            return new JsonResponse(['error' => 'Nicht authentifiziert'], 401);
        }
        if ($this->canManage($user, $departmentId)) {
            return null;
        }

        return new JsonResponse([
            'error' => $this->canAccess($user, $departmentId)
                ? 'Keine Berechtigung, diese Daten des Departments zu ändern'
                : 'Kein Zugriff auf dieses Department',
        ], 403);
    }

    public function deny(?User $user, ?string $departmentId): ?JsonResponse
    {
        if (!$user instanceof User) {
            return new JsonResponse(['error' => 'Nicht authentifiziert'], 401);
        }

        return $this->canAccess($user, $departmentId)
            ? null
            : new JsonResponse(['error' => 'Kein Zugriff auf dieses Department'], 403);
    }
}
