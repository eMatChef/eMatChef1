<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Department;
use App\Entity\User;
use App\Service\Grossanlass\GrossanlassOfferService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Verwaltung des Weiterverkaufs-Shops eines Anlasses (Angebote, Reservierungen). */
#[Route('/api/departments/{departmentId}/grossanlass/shop', name: 'api_grossanlass_shop_')]
final class GrossanlassShopController extends AbstractController
{
    public function __construct(
        private readonly GrossanlassOfferService $offers,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    #[Route('/offers', name: 'list', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function list(string $departmentId): JsonResponse
    {
        return $this->handle($departmentId, fn (Department $d, User $u) => $this->offers->list($d, $u));
    }

    #[Route('/preview', name: 'preview', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function preview(string $departmentId): JsonResponse
    {
        return $this->handle($departmentId, fn (Department $d, User $u) => $this->offers->preview($d, $u));
    }

    #[Route('/offers', name: 'create', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function create(string $departmentId, Request $request): JsonResponse
    {
        $data = $this->body($request);

        return $this->handle($departmentId, fn (Department $d, User $u) => $this->offers->save($d, $u, null, $data), 201);
    }

    #[Route('/offers/{offerId}', name: 'update', methods: ['PATCH'])]
    #[IsGranted('ROLE_USER')]
    public function update(string $departmentId, string $offerId, Request $request): JsonResponse
    {
        $data = $this->body($request);

        return $this->handle($departmentId, fn (Department $d, User $u) => $this->offers->save($d, $u, $offerId, $data));
    }

    #[Route('/offers/{offerId}/publish', name: 'publish', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function publish(string $departmentId, string $offerId): JsonResponse
    {
        return $this->handle($departmentId, fn (Department $d, User $u) => $this->offers->setStatus($d, $u, $offerId, 'published'));
    }

    #[Route('/offers/{offerId}/close', name: 'close', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function close(string $departmentId, string $offerId): JsonResponse
    {
        return $this->handle($departmentId, fn (Department $d, User $u) => $this->offers->setStatus($d, $u, $offerId, 'closed'));
    }

    #[Route('/offers/{offerId}/reservations', name: 'reservations', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function reservations(string $departmentId, string $offerId): JsonResponse
    {
        return $this->handle($departmentId, fn (Department $d, User $u) => $this->offers->reservations($d, $u, $offerId));
    }

    #[Route('/reservations/{reservationId}/confirm', name: 'reservation_confirm', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function confirm(string $departmentId, string $reservationId): JsonResponse
    {
        return $this->handle($departmentId, fn (Department $d, User $u) => $this->offers->decide($d, $u, $reservationId, true));
    }

    #[Route('/reservations/{reservationId}/hand-over', name: 'reservation_hand_over', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function handOver(string $departmentId, string $reservationId): JsonResponse
    {
        return $this->handle($departmentId, fn (Department $d, User $u) => $this->offers->handOver($d, $u, $reservationId));
    }

    #[Route('/reservations/{reservationId}/reject', name: 'reservation_reject', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function reject(string $departmentId, string $reservationId): JsonResponse
    {
        return $this->handle($departmentId, fn (Department $d, User $u) => $this->offers->decide($d, $u, $reservationId, false));
    }

    /** @return array<string, mixed> */
    private function body(Request $request): array
    {
        $data = json_decode($request->getContent(), true);

        return is_array($data) ? $data : [];
    }

    private function handle(string $departmentId, callable $fn, int $okStatus = 200): JsonResponse
    {
        $department = $this->entityManager->getRepository(Department::class)->find($departmentId);
        if (!$department instanceof Department || !$department->isGrossanlass()) {
            return new JsonResponse(['error' => 'Kein Grossanlass-Department'], 404);
        }
        $user = $this->getUser();
        if (!$user instanceof User) {
            return new JsonResponse(['error' => 'Nicht authentifiziert'], 401);
        }
        try {
            return new JsonResponse($fn($department, $user), $okStatus);
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 400);
        } catch (\RuntimeException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 403);
        }
    }
}
