<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Department;
use App\Entity\User;
use App\Service\Admin\AdminCapabilityChecker;
use App\Service\AuditLogger;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Department deaktivieren, reaktivieren und löschen (Entscheid PO 2026-12-07, erweitert 2026-12-15).
 * Deaktivieren und Reaktivieren: Superadmin überall, Org- und Suborgchef im eigenen Department-Baum
 * (`departments.edit` + AdminCapabilityChecker::canAdministerDepartment). Löschen bleibt beim Superadmin.
 * Löschen geht nur bei deaktiviertem Department ohne Mitgliedschaften, Unter-Departments und Lieferungen;
 * alles andere am Department (Material, Aktivitäten, Gruppen, ...) löscht die DB per ON DELETE CASCADE mit.
 */
#[Route('/api/departments/{id}', name: 'api_department_lifecycle_')]
#[IsGranted('ROLE_USER')]
final class DepartmentLifecycleController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly AuditLogger $auditLogger,
        private readonly AdminCapabilityChecker $adminCapabilityChecker,
    ) {
    }

    #[Route('/archive', name: 'archive', methods: ['POST'])]
    public function archive(string $id): JsonResponse
    {
        return $this->setArchived($id, true);
    }

    #[Route('/unarchive', name: 'unarchive', methods: ['POST'])]
    public function unarchive(string $id): JsonResponse
    {
        return $this->setArchived($id, false);
    }

    #[Route('/delete-check', name: 'delete_check', methods: ['GET'])]
    public function deleteCheck(string $id): JsonResponse
    {
        if (!$this->canArchive($id)) {
            return new JsonResponse(['error' => 'Zugriff verweigert'], 403);
        }
        $department = $this->entityManager->getRepository(Department::class)->find($id);
        if (!$department instanceof Department) {
            return new JsonResponse(['error' => 'Department nicht gefunden'], 404);
        }

        return new JsonResponse($this->deletionState($department));
    }

    #[Route('', name: 'delete', methods: ['DELETE'])]
    #[IsGranted('ROLE_SUPERADMIN')]
    public function delete(string $id, Request $request): JsonResponse
    {
        $department = $this->entityManager->getRepository(Department::class)->find($id);
        if (!$department instanceof Department) {
            return new JsonResponse(['error' => 'Department nicht gefunden'], 404);
        }
        $state = $this->deletionState($department);
        if (!$state['can_delete']) {
            return new JsonResponse(['error' => 'Department kann nicht gelöscht werden', 'blockers' => $state['blockers']], 409);
        }
        $body = json_decode($request->getContent(), true);
        if (!\is_array($body) || trim((string) ($body['confirm_name'] ?? '')) !== $department->getName()) {
            return new JsonResponse(['error' => 'Zur Bestätigung den Namen des Departments eingeben'], 400);
        }

        $user = $this->getUser();
        $name = $department->getName();
        $connection = $this->entityManager->getConnection();
        $connection->beginTransaction();
        try {
            $connection->executeStatement('DELETE FROM department WHERE id = ?', [$id]);
            $this->auditLogger->log('department', $id, 'department_deleted', $user instanceof User ? $user : null, null, null, [
                'name' => $name,
                'counts' => $state['counts'],
            ]);
            $this->entityManager->flush();
            $connection->commit();
        } catch (ForeignKeyConstraintViolationException) {
            $connection->rollBack();

            return new JsonResponse(['error' => 'Department wird noch von anderen Daten verwendet und kann nicht gelöscht werden'], 409);
        }
        $this->entityManager->clear();

        return new JsonResponse(['deleted' => true]);
    }

    private function setArchived(string $id, bool $archived): JsonResponse
    {
        if (!$this->canArchive($id)) {
            return new JsonResponse(['error' => 'Zugriff verweigert'], 403);
        }
        $department = $this->entityManager->getRepository(Department::class)->find($id);
        if (!$department instanceof Department) {
            return new JsonResponse(['error' => 'Department nicht gefunden'], 404);
        }
        // Ein Grossanlass wird über seinen Abschluss archiviert, nicht hier.
        if ($department->isGrossanlass()) {
            return new JsonResponse(['error' => 'Grossanlässe werden über den Abschluss archiviert'], 400);
        }
        $user = $this->getUser();
        $archived ? $department->archive(new \DateTime(), $user instanceof User ? $user : null, null) : $department->unarchive();
        $this->auditLogger->log('department', $id, $archived ? 'department_archived' : 'department_unarchived', $user instanceof User ? $user : null, null, $department);
        $this->entityManager->flush();

        return new JsonResponse(['id' => $id, 'archived' => $department->isArchived()]);
    }

    /** Superadmin überall; Org-/Suborgchef mit `departments.edit` nur im eigenen Department-Baum. */
    private function canArchive(string $departmentId): bool
    {
        $user = $this->getUser();

        return $user instanceof User
            && $this->adminCapabilityChecker->can($user, 'departments.edit')
            && $this->adminCapabilityChecker->canAdministerDepartment($user, $departmentId);
    }

    /**
     * @return array{archived: bool, can_delete: bool, blockers: list<string>, counts: array<string, int>}
     */
    private function deletionState(Department $department): array
    {
        $connection = $this->entityManager->getConnection();
        $count = static fn (string $sql): int => (int) $connection->fetchOne($sql, [$department->getId()]);
        $counts = [
            'members' => $count('SELECT COUNT(*) FROM membership WHERE department_id = ?'),
            'sub_departments' => $count('SELECT COUNT(*) FROM department WHERE parent_id = ?'),
            'deliveries' => $count('SELECT COUNT(*) FROM supplier_delivery WHERE department_id = ?'),
            'materials' => $count('SELECT COUNT(*) FROM material_item WHERE department_id = ?'),
            'activities' => $count('SELECT COUNT(*) FROM activity WHERE department_id = ?'),
            'groups' => $count('SELECT COUNT(*) FROM "group" WHERE department_id = ?'),
        ];
        $blockers = [];
        if (!$department->isArchived()) {
            $blockers[] = 'not_archived';
        }
        foreach (['members', 'sub_departments', 'deliveries'] as $key) {
            if ($counts[$key] > 0) {
                $blockers[] = $key;
            }
        }

        return ['archived' => $department->isArchived(), 'can_delete' => $blockers === [], 'blockers' => $blockers, 'counts' => $counts];
    }
}
