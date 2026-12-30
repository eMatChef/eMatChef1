<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Security\Permission\DepartmentPermission;
use App\Service\Security\DepartmentPermissionChecker;
use App\Service\Shop\ShopCartService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Warenkorb und Checkout eines Departments im Shop (Recht `supplier_shop.use`). Beschriftete Etiketten kommen über
 * {@see DepartmentLabelShopController} in denselben Warenkorb; ohne Department siehe {@see GrossanlassShopMemberController}.
 */
#[AsController]
#[Route('/api/departments/{departmentId}/shop-cart', name: 'api_department_shop_cart_')]
#[IsGranted('ROLE_USER')]
final class DepartmentShopCartController
{
    public function __construct(
        private readonly ShopCartService $cart,
        private readonly DepartmentPermissionChecker $permissions,
    ) {
    }

    #[Route('', name: 'show', methods: ['GET'])]
    public function show(string $departmentId, #[CurrentUser] User $user): JsonResponse
    {
        return $this->run($user, $departmentId, static fn (): array => []);
    }

    /** Body: {"items": [{"kind": "label"|"offer"|"article", "ref_id": string, "quantity": int, "copies"?: int}]} */
    #[Route('', name: 'put', methods: ['POST'])]
    public function put(string $departmentId, Request $request, #[CurrentUser] User $user): JsonResponse
    {
        $items = json_decode($request->getContent(), true)['items'] ?? null;

        return $this->run($user, $departmentId, function () use ($departmentId, $items, $user): array {
            $this->cart->put($departmentId, \is_array($items) ? $items : [], $user);

            return [];
        });
    }

    /** Body: {"ids": [string]} */
    #[Route('', name: 'remove', methods: ['DELETE'])]
    public function remove(string $departmentId, Request $request, #[CurrentUser] User $user): JsonResponse
    {
        $ids = json_decode($request->getContent(), true)['ids'] ?? null;

        return $this->run($user, $departmentId, function () use ($departmentId, $ids): array {
            $this->cart->remove($departmentId, \is_array($ids) ? array_values(array_filter($ids, \is_string(...))) : []);

            return [];
        });
    }

    /** Body: siehe {@see ShopCartService::checkout()}; Antwort: Warenkorb nach dem Absenden und `results` je Anbieter */
    #[Route('/checkout', name: 'checkout', methods: ['POST'])]
    public function checkout(string $departmentId, Request $request, #[CurrentUser] User $user): JsonResponse
    {
        $data = json_decode($request->getContent(), true);

        return $this->run($user, $departmentId, fn (): array => ['results' => $this->cart->checkout(\is_array($data) ? $data : [], $departmentId, $user)]);
    }

    /** @param \Closure(): array<string, mixed> $action Antwort ist immer der ganze Warenkorb */
    private function run(User $user, string $departmentId, \Closure $action): JsonResponse
    {
        $denied = $this->permissions->deny($user, $departmentId, DepartmentPermission::SUPPLIER_SHOP_USE);
        if ($denied !== null) {
            return $denied;
        }
        try {
            return new JsonResponse($action() + $this->cart->cart($departmentId, $user), 200, ['Cache-Control' => 'no-store']);
        } catch (HttpExceptionInterface $e) {
            return new JsonResponse(['error' => $e->getMessage()], $e->getStatusCode());
        }
    }
}
