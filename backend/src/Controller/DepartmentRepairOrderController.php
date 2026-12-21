<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Department;
use App\Entity\RepairOrder;
use App\Entity\User;
use App\Service\Workshop\RepairOrderService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Reparaturaufträge des Vereins (Werkstatt verwalten, mw/dc). */
#[Route('/api/departments/{departmentId}/repair-orders', name: 'api_department_repair_orders_')]
#[IsGranted('ROLE_USER')]
class DepartmentRepairOrderController extends AbstractController
{
    public function __construct(
        private RepairOrderService $orders,
        private EntityManagerInterface $entityManager,
    ) {
    }

    #[Route('', name: 'list', methods: ['GET'])]
    public function list(string $departmentId): JsonResponse
    {
        return $this->guard($departmentId, fn (): JsonResponse => new JsonResponse([
            'repair_orders' => array_map(
                fn (RepairOrder $o): array => $this->orders->serialize($o, 'department'),
                $this->orders->listForDepartment($departmentId),
            ),
        ]));
    }

    #[Route('', name: 'create', methods: ['POST'])]
    public function create(string $departmentId, Request $request): JsonResponse
    {
        return $this->guard($departmentId, function (User $user) use ($departmentId, $request): JsonResponse {
            $department = $this->entityManager->find(Department::class, $departmentId);
            if (!$department instanceof Department) {
                return new JsonResponse(['error' => 'Department nicht gefunden'], 404);
            }
            $order = $this->orders->create($department, $user, $this->body($request));

            return new JsonResponse(['repair_order' => $this->orders->serialize($order, 'department')], 201);
        });
    }

    #[Route('/{orderId}', name: 'update', methods: ['PATCH'])]
    public function update(string $departmentId, string $orderId, Request $request): JsonResponse
    {
        return $this->guard($departmentId, function () use ($departmentId, $orderId, $request): JsonResponse {
            $order = $this->orders->updateDraft($this->orders->requireForDepartment($departmentId, $orderId), $this->body($request));

            return new JsonResponse(['repair_order' => $this->orders->serialize($order, 'department')]);
        });
    }

    /** Body: {status: submitted|cancelled|in_progress (Freigabe)|completed (zurückerhalten)} */
    #[Route('/{orderId}/transition', name: 'transition', methods: ['POST'])]
    public function transition(string $departmentId, string $orderId, Request $request): JsonResponse
    {
        return $this->guard($departmentId, function (User $user) use ($departmentId, $orderId, $request): JsonResponse {
            $order = $this->orders->requireForDepartment($departmentId, $orderId);
            $this->orders->departmentTransition($order, (string) ($this->body($request)['status'] ?? ''), $user);

            return new JsonResponse(['repair_order' => $this->orders->serialize($order, 'department')]);
        });
    }

    /** @param callable(User): JsonResponse $action */
    private function guard(string $departmentId, callable $action): JsonResponse
    {
        $user = $this->getUser();
        if (!$user instanceof User || !$this->orders->canManage($user, $departmentId)) {
            return new JsonResponse(['error' => 'Keine Berechtigung'], 403);
        }
        try {
            return $action($user);
        } catch (\OutOfBoundsException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 404);
        } catch (\DomainException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 422);
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 400);
        }
    }

    /** @return array<string, mixed> */
    private function body(Request $request): array
    {
        $data = json_decode($request->getContent(), true);

        return \is_array($data) ? $data : [];
    }
}
