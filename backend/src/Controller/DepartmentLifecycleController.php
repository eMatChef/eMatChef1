<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Department;
use App\Entity\User;
use App\Service\Admin\AdminCapabilityChecker;
use App\Service\AuditLogger;
use App\Service\Department\DepartmentLifecycleService;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Lebenszyklus eines Departments (Entscheide PO 2026-12-07, 2026-12-15, 2026-12-18; knowledge/03_department/10_Abschluss.md).
 * Deaktivieren, Reaktivieren, Löschen und Zusammenführen: Superadmin überall, Org- und Suborgchef im eigenen
 * Department-Baum (`departments.edit` + AdminCapabilityChecker::canAdministerDepartment), beim Zusammenführen für Quelle
 * und Ziel. Löschen erst 12 Monate nach dem Deaktivieren und ohne Unter-Departments und Lieferungen; Mitgliedschaften
 * und alles weitere am Department löscht die DB per ON DELETE CASCADE mit. Logik in DepartmentLifecycleService.
 */
#[Route('/api/departments/{id}', name: 'api_department_lifecycle_')]
#[IsGranted('ROLE_USER')]
final class DepartmentLifecycleController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly AuditLogger $auditLogger,
        private readonly AdminCapabilityChecker $adminCapabilityChecker,
        private readonly DepartmentLifecycleService $lifecycleService,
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
        if (!$this->canAdminister($id)) {
            return new JsonResponse(['error' => 'Zugriff verweigert'], 403);
        }
        $department = $this->entityManager->getRepository(Department::class)->find($id);
        if (!$department instanceof Department) {
            return new JsonResponse(['error' => 'Department nicht gefunden'], 404);
        }

        return new JsonResponse($this->lifecycleService->deletionState($department));
    }

    #[Route('', name: 'delete', methods: ['DELETE'])]
    public function delete(string $id, Request $request): JsonResponse
    {
        if (!$this->canAdminister($id)) {
            return new JsonResponse(['error' => 'Zugriff verweigert'], 403);
        }
        $department = $this->entityManager->getRepository(Department::class)->find($id);
        if (!$department instanceof Department) {
            return new JsonResponse(['error' => 'Department nicht gefunden'], 404);
        }
        $state = $this->lifecycleService->deletionState($department);
        if (!$state['can_delete']) {
            return new JsonResponse(['error' => 'Department kann nicht gelöscht werden', 'blockers' => $state['blockers']], 409);
        }
        $body = json_decode($request->getContent(), true);
        if (!\is_array($body) || trim((string) ($body['confirm_name'] ?? '')) !== $department->getName()) {
            return new JsonResponse(['error' => 'Zur Bestätigung den Namen des Departments eingeben'], 400);
        }

        try {
            $this->lifecycleService->delete($department, $this->currentUser(), $state['counts']);
        } catch (ForeignKeyConstraintViolationException) {
            return new JsonResponse(['error' => 'Department wird noch von anderen Daten verwendet und kann nicht gelöscht werden'], 409);
        }

        return new JsonResponse(['deleted' => true]);
    }

    #[Route('/merge-check', name: 'merge_check', methods: ['GET'])]
    public function mergeCheck(string $id, Request $request): JsonResponse
    {
        $pair = $this->mergePair($id, (string) $request->query->get('target', ''));
        if ($pair instanceof JsonResponse) {
            return $pair;
        }

        return new JsonResponse($this->lifecycleService->mergeState($pair[0], $pair[1]));
    }

    #[Route('/merge', name: 'merge', methods: ['POST'])]
    public function merge(string $id, Request $request): JsonResponse
    {
        $body = json_decode($request->getContent(), true);
        $body = \is_array($body) ? $body : [];
        $pair = $this->mergePair($id, (string) ($body['target_id'] ?? ''));
        if ($pair instanceof JsonResponse) {
            return $pair;
        }
        [$source, $target] = $pair;
        $state = $this->lifecycleService->mergeState($source, $target);
        if (!$state['can_merge']) {
            return new JsonResponse(['error' => 'Department kann nicht zusammengeführt werden', 'blockers' => $state['blockers']], 409);
        }
        if (trim((string) ($body['confirm_name'] ?? '')) !== $target->getName()) {
            return new JsonResponse(['error' => 'Zur Bestätigung den Namen des Ziel-Departments eingeben'], 400);
        }
        $targetId = $target->getId();

        try {
            $this->lifecycleService->merge($source, $target, $this->currentUser());
        } catch (ForeignKeyConstraintViolationException|UniqueConstraintViolationException) {
            return new JsonResponse(['error' => 'Zusammenführen nicht möglich: Daten der beiden Departments widersprechen sich. Es wurde nichts geändert.'], 409);
        }

        return new JsonResponse(['merged' => true, 'source_id' => $id, 'target_id' => $targetId]);
    }

    /** @return array{0: Department, 1: Department}|JsonResponse */
    private function mergePair(string $sourceId, string $targetId): array|JsonResponse
    {
        if ($targetId === '') {
            return new JsonResponse(['error' => 'Ziel-Department fehlt'], 400);
        }
        if (!$this->canAdminister($sourceId) || !$this->canAdminister($targetId)) {
            return new JsonResponse(['error' => 'Zugriff verweigert'], 403);
        }
        $repository = $this->entityManager->getRepository(Department::class);
        $source = $repository->find($sourceId);
        $target = $repository->find($targetId);
        if (!$source instanceof Department || !$target instanceof Department) {
            return new JsonResponse(['error' => 'Department nicht gefunden'], 404);
        }

        return [$source, $target];
    }

    private function setArchived(string $id, bool $archived): JsonResponse
    {
        if (!$this->canAdminister($id)) {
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
        $user = $this->currentUser();
        $archived ? $department->archive(new \DateTime(), $user, null) : $department->unarchive();
        $this->auditLogger->log('department', $id, $archived ? 'department_archived' : 'department_unarchived', $user, null, $department);
        $this->entityManager->flush();

        return new JsonResponse(['id' => $id, 'archived' => $department->isArchived()]);
    }

    /** Superadmin überall; Org-/Suborgchef mit `departments.edit` nur im eigenen Department-Baum. */
    private function canAdminister(string $departmentId): bool
    {
        $user = $this->getUser();

        return $user instanceof User
            && $this->adminCapabilityChecker->can($user, 'departments.edit')
            && $this->adminCapabilityChecker->canAdministerDepartment($user, $departmentId);
    }

    private function currentUser(): ?User
    {
        $user = $this->getUser();

        return $user instanceof User ? $user : null;
    }
}
