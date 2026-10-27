<?php

declare(strict_types=1);

namespace App\Service\Material;

use App\Entity\MaterialItem;
use App\Entity\Membership;
use App\Entity\User;
use App\Security\Permission\DepartmentPermission;
use App\Security\Permission\DepartmentPermissionMatrix;
use App\Service\Admin\AdminCapabilityChecker;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Zugriff auf Material-Fotos: Department-Mitglied lesen; MW/DC schreiben.
 */
class MaterialPhotoAccessService
{

    public function __construct(
        private EntityManagerInterface $entityManager,
        private AdminCapabilityChecker $adminCapabilities,
    ) {
    }

    public function assertCanViewPhoto(User $user, MaterialItem $material): void
    {
        if ($this->canViewPhoto($user, $material)) {
            return;
        }

        throw new AccessDeniedHttpException('Kein Zugriff auf diese Fotos');
    }

    public function assertCanUploadPhoto(User $user, MaterialItem $material): void
    {
        if ($this->canUploadPhoto($user, $material)) {
            return;
        }

        throw new AccessDeniedHttpException('Kein Zugriff zum Hochladen von Fotos');
    }

    public function canViewPhoto(User $user, MaterialItem $material): bool
    {
        if ($this->adminCapabilities->canAdministerDepartment($user, $material->getDepartmentId())) {
            return true;
        }

        $membership = $this->entityManager->getRepository(Membership::class)
            ->findOneBy(['userId' => $user->getId(), 'departmentId' => $material->getDepartmentId()]);

        return $membership instanceof Membership;
    }

    public function canUploadPhoto(User $user, MaterialItem $material): bool
    {
        if ($this->adminCapabilities->canAdministerDepartment($user, $material->getDepartmentId())) {
            return true;
        }

        $membership = $this->entityManager->getRepository(Membership::class)
            ->findOneBy(['userId' => $user->getId(), 'departmentId' => $material->getDepartmentId()]);
        if (!$membership instanceof Membership) {
            return false;
        }

        $role = strtolower(trim((string) ($membership->getRole() ?? '')));

        return DepartmentPermissionMatrix::allows($role, DepartmentPermission::MATERIAL_PHOTOS_MANAGE);
    }

    public function requireMaterialById(string $materialId): MaterialItem
    {
        $material = $this->entityManager->getRepository(MaterialItem::class)->find($materialId);
        if (!$material instanceof MaterialItem || $material->getDeletedAt() !== null) {
            throw new \InvalidArgumentException('Material nicht gefunden');
        }

        return $material;
    }
}
