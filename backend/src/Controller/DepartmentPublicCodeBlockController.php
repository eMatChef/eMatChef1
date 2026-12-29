<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\MaterialBatch;
use App\Entity\User;
use App\Security\Permission\DepartmentPermission;
use App\Service\Public\PublicCodeBlockService;
use App\Service\Security\DepartmentPermissionChecker;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Etikettencodes auf Vorrat im Department (Recht `material.manage`): Vorrat ansehen, Code einer Charge zuordnen. */
#[Route('/api/departments/{departmentId}/public-code-blocks', name: 'api_department_public_code_blocks_')]
#[IsGranted('ROLE_USER')]
final class DepartmentPublicCodeBlockController extends AbstractController
{
    public function __construct(
        private readonly PublicCodeBlockService $blocks,
        private readonly DepartmentPermissionChecker $permissions,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    #[Route('', name: 'list', methods: ['GET'])]
    public function list(string $departmentId, #[CurrentUser] User $user): JsonResponse
    {
        return $this->permissions->deny($user, $departmentId, DepartmentPermission::MATERIAL_MANAGE)
            ?? new JsonResponse($this->blocks->list($departmentId));
    }

    /** Body: {"code": string, "batch_id": string, "replace_existing"?: bool} */
    #[Route('/assign', name: 'assign', methods: ['POST'])]
    public function assign(string $departmentId, Request $request, #[CurrentUser] User $user): JsonResponse
    {
        $denied = $this->permissions->deny($user, $departmentId, DepartmentPermission::MATERIAL_MANAGE);
        if ($denied !== null) {
            return $denied;
        }
        $data = json_decode($request->getContent(), true);
        if (!\is_array($data) || !\is_string($data['code'] ?? null) || !\is_string($data['batch_id'] ?? null)) {
            return new JsonResponse(['error' => 'code und batch_id sind nötig'], 400);
        }
        $batch = $this->entityManager->find(MaterialBatch::class, $data['batch_id']);
        if (!$batch instanceof MaterialBatch || $batch->getMaterialItem()->getDepartmentId() !== $departmentId) {
            return new JsonResponse(['error' => 'Charge nicht gefunden'], 404);
        }
        try {
            $entry = $this->blocks->assignToBatch($data['code'], $batch, $user, ($data['replace_existing'] ?? false) === true);
        } catch (HttpExceptionInterface $e) {
            return new JsonResponse(['error' => $e->getMessage()], $e->getStatusCode());
        }

        return new JsonResponse(['code' => $entry->getPublicCode(), 'batch_id' => $batch->getId()]);
    }
}
