<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Security\Permission\DepartmentPermission;
use App\Service\Label\LabelItemService;
use App\Service\Label\LabelOrderService;
use App\Service\Security\DepartmentPermissionChecker;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Bereich «eMatChef» im Shop: Etiketten bestellen, Stand und Vorrat sehen, Eingang bestätigen (Recht `supplier_shop.use`). */
#[Route('/api/departments/{departmentId}/label-shop', name: 'api_department_label_shop_')]
#[IsGranted('ROLE_USER')]
final class DepartmentLabelShopController extends AbstractController
{
    public function __construct(
        private readonly LabelOrderService $orders,
        private readonly LabelItemService $items,
        private readonly DepartmentPermissionChecker $permissions,
    ) {
    }

    #[Route('', name: 'show', methods: ['GET'])]
    public function show(string $departmentId, #[CurrentUser] User $user): JsonResponse
    {
        return $this->permissions->deny($user, $departmentId, DepartmentPermission::SUPPLIER_SHOP_USE)
            ?? new JsonResponse($this->orders->shop($departmentId));
    }

    /** Body: {"product_id": string, "quantity": int, "address": string, "total_cents": int, "copies"?: int} */
    #[Route('/orders', name: 'order', methods: ['POST'])]
    public function order(string $departmentId, Request $request, #[CurrentUser] User $user): JsonResponse
    {
        $data = json_decode($request->getContent(), true);
        if (!\is_array($data) || !\is_string($data['product_id'] ?? null) || !\is_int($data['quantity'] ?? null) || !\is_string($data['address'] ?? null) || !\is_int($data['total_cents'] ?? null) || !\is_int($data['copies'] ?? 1)) {
            return new JsonResponse(['error' => 'product_id, quantity, address und total_cents sind nötig'], 400);
        }

        return $this->run($user, $departmentId, fn (): array => $this->orders->order($departmentId, $data['product_id'], $data['quantity'], $data['address'], $data['total_cents'], $user, $data['copies'] ?? 1)->toArray(), 201);
    }

    #[Route('/orders/{id}/received', name: 'received', methods: ['POST'])]
    public function received(string $departmentId, string $id, #[CurrentUser] User $user): JsonResponse
    {
        return $this->run($user, $departmentId, fn (): array => $this->orders->receive($id, $departmentId, $user)->toArray());
    }

    #[Route('/orders/{id}/cancel', name: 'cancel', methods: ['POST'])]
    public function cancel(string $departmentId, string $id, #[CurrentUser] User $user): JsonResponse
    {
        return $this->run($user, $departmentId, fn (): array => $this->orders->cancel($id, $departmentId, $user)->toArray());
    }

    /** Objekte des Departments, die ein beschriftetes Etikett tragen können. */
    #[Route('/objects', name: 'objects', methods: ['GET'])]
    public function objects(string $departmentId, #[CurrentUser] User $user): JsonResponse
    {
        return $this->run($user, $departmentId, fn (): array => ['objects' => $this->items->objects($departmentId)]);
    }

    /** Body: {"items": [{"entity_type": string, "entity_id": string}], "origin": "none"|"self"|"delivered"} */
    #[Route('/objects/origin', name: 'origin', methods: ['POST'])]
    public function origin(string $departmentId, Request $request, #[CurrentUser] User $user): JsonResponse
    {
        $data = json_decode($request->getContent(), true);
        if (!\is_array($data) || !\is_array($data['items'] ?? null) || !\is_string($data['origin'] ?? null)) {
            return new JsonResponse(['error' => 'items und origin sind nötig'], 400);
        }

        return $this->run($user, $departmentId, function () use ($departmentId, $data, $user): array {
            $this->items->setOrigin($departmentId, $data['items'], $data['origin'], $user);

            return ['success' => true];
        });
    }

    #[Route('/cart', name: 'cart', methods: ['GET'])]
    public function cart(string $departmentId, #[CurrentUser] User $user): JsonResponse
    {
        return $this->run($user, $departmentId, fn (): array => $this->items->cart($departmentId));
    }

    /** Body: {"items": [{"entity_type": string, "entity_id": string, "product_id": string, "copies": int}]} */
    #[Route('/cart', name: 'cart_add', methods: ['POST'])]
    public function addToCart(string $departmentId, Request $request, #[CurrentUser] User $user): JsonResponse
    {
        $data = json_decode($request->getContent(), true);

        return $this->run($user, $departmentId, function () use ($departmentId, $data): array {
            $this->items->addToCart($departmentId, \is_array($data) && \is_array($data['items'] ?? null) ? $data['items'] : []);

            return $this->items->cart($departmentId);
        });
    }

    /** Body: {"ids": [string]}; ohne `ids` wird der Warenkorb geleert */
    #[Route('/cart', name: 'cart_remove', methods: ['DELETE'])]
    public function removeFromCart(string $departmentId, Request $request, #[CurrentUser] User $user): JsonResponse
    {
        $ids = json_decode($request->getContent(), true)['ids'] ?? null;

        return $this->run($user, $departmentId, function () use ($departmentId, $ids): array {
            $this->items->removeFromCart($departmentId, \is_array($ids) ? array_values(array_filter($ids, \is_string(...))) : null);

            return $this->items->cart($departmentId);
        });
    }

    /** Body: {"address": string, "total_cents": int} */
    #[Route('/cart/order', name: 'cart_order', methods: ['POST'])]
    public function orderCart(string $departmentId, Request $request, #[CurrentUser] User $user): JsonResponse
    {
        $data = json_decode($request->getContent(), true);
        if (!\is_array($data) || !\is_string($data['address'] ?? null) || !\is_int($data['total_cents'] ?? null)) {
            return new JsonResponse(['error' => 'address und total_cents sind nötig'], 400);
        }

        return $this->run($user, $departmentId, fn (): array => $this->items->order($departmentId, $data['address'], $data['total_cents'], $user)->toArray(), 201);
    }

    /** @param \Closure(): array<string, mixed> $action */
    private function run(User $user, string $departmentId, \Closure $action, int $status = 200): JsonResponse
    {
        $denied = $this->permissions->deny($user, $departmentId, DepartmentPermission::SUPPLIER_SHOP_USE);
        if ($denied !== null) {
            return $denied;
        }
        try {
            return new JsonResponse($action(), $status);
        } catch (HttpExceptionInterface $e) {
            return new JsonResponse(['error' => $e->getMessage()], $e->getStatusCode());
        }
    }
}
