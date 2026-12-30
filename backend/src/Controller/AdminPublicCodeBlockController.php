<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Service\Public\PublicCodeBlockService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Etikettencodes auf Vorrat: Superadmin reserviert Blöcke für ein Department und gibt sie frei. */
#[Route('/api/admin/public-code-blocks', name: 'api_admin_public_code_blocks_')]
#[IsGranted('ROLE_SUPERADMIN')]
final class AdminPublicCodeBlockController extends AbstractController
{
    public function __construct(private readonly PublicCodeBlockService $blocks)
    {
    }

    #[Route('', name: 'list', methods: ['GET'])]
    public function list(): JsonResponse
    {
        return new JsonResponse($this->blocks->list());
    }

    /** Body: {"department_id": string, "label": string, "quantity": int} */
    #[Route('', name: 'reserve', methods: ['POST'])]
    public function reserve(Request $request, #[CurrentUser] User $user): JsonResponse
    {
        $data = json_decode($request->getContent(), true);
        if (!\is_array($data) || !\is_string($data['department_id'] ?? null) || !\is_string($data['label'] ?? null) || !\is_int($data['quantity'] ?? null)) {
            return new JsonResponse(['error' => 'department_id, label und quantity (Zahl) sind nötig'], 400);
        }
        try {
            $block = $this->blocks->reserve($data['department_id'], $data['label'], $data['quantity'], $user);
        } catch (HttpExceptionInterface $e) {
            return new JsonResponse(['error' => $e->getMessage()], $e->getStatusCode());
        }

        return new JsonResponse(['id' => $block->getId()], 201);
    }

    #[Route('/{id}/release', name: 'release', methods: ['POST'])]
    public function release(string $id, #[CurrentUser] User $user): JsonResponse
    {
        try {
            $block = $this->blocks->release($id, $user);
        } catch (HttpExceptionInterface $e) {
            return new JsonResponse(['error' => $e->getMessage()], $e->getStatusCode());
        }

        return new JsonResponse(['id' => $block->getId()]);
    }
}
