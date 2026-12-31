<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Department;
use App\Entity\User;
use App\Service\Grossanlass\GrossanlassTeardownService;
use App\Service\GroupAccessService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/departments/{departmentId}/grossanlass/teardown', name: 'api_grossanlass_teardown_')]
class GrossanlassTeardownController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly GrossanlassTeardownService $teardown,
        private readonly GroupAccessService $groupAccess,
    ) {
    }

    #[Route('', name: 'list', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function list(string $departmentId): JsonResponse
    {
        return $this->handle($departmentId, fn (Department $d, User $u): array => $this->teardown->overview($d, $u));
    }

    #[Route('/{commitmentId}', name: 'book', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function book(string $departmentId, string $commitmentId, Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);

        return $this->handle($departmentId, fn (Department $d, User $u): array => $this->teardown->book($d, $u, $commitmentId, is_array($data) ? $data : []));
    }

    /** @param callable(Department, User): array<string, mixed> $fn */
    private function handle(string $departmentId, callable $fn): JsonResponse
    {
        $department = $this->entityManager->getRepository(Department::class)->find($departmentId);
        if ($department === null) {
            return new JsonResponse(['error' => 'Department nicht gefunden'], 404);
        }
        $user = $this->getUser();
        if (!$user instanceof User) {
            return new JsonResponse(['error' => 'Nicht authentifiziert'], 401);
        }
        if (!$this->groupAccess->userHasDepartmentMembership($user->getId(), $departmentId)) {
            return new JsonResponse(['error' => 'Kein Zugriff auf diese Abteilung'], 403);
        }
        try {
            return new JsonResponse($fn($department, $user));
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 400);
        } catch (\RuntimeException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 403);
        }
    }
}
