<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Security\Permission\DepartmentPermission;
use App\Service\Security\DepartmentPermissionChecker;
use App\Service\Supplier\SupplierCompanyAccessService;
use App\Service\Supplier\SupplierOrderService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Bestellanfragen an Lieferantenfirmen: Das Department (Recht `supplier_shop.use`) und die Firma (Zugriff auf ihren Katalog) sehen
 * nur die eigenen. Jede Antwort ist die ganze Liste. Gesendet wird eine Anfrage im Checkout ({@see DepartmentShopCartController}).
 */
#[AsController]
#[IsGranted('ROLE_USER')]
final class SupplierOrderController
{
    public function __construct(
        private readonly SupplierOrderService $orders,
        private readonly DepartmentPermissionChecker $permissions,
        private readonly SupplierCompanyAccessService $companies,
    ) {
    }

    #[Route('/api/departments/{departmentId}/supplier-orders', name: 'api_department_supplier_orders', methods: ['GET'])]
    public function departmentList(string $departmentId, #[CurrentUser] User $user): JsonResponse
    {
        return $this->department($user, $departmentId, static fn () => null);
    }

    /** Body: {"total_cents": int} = angezeigtes Total */
    #[Route('/api/departments/{departmentId}/supplier-orders/{orderId}/accept', name: 'api_department_supplier_orders_accept', methods: ['POST'])]
    public function accept(string $departmentId, string $orderId, Request $request, #[CurrentUser] User $user): JsonResponse
    {
        return $this->department($user, $departmentId, fn () => $this->orders->accept($departmentId, $orderId, self::body($request)['total_cents'] ?? null));
    }

    #[Route('/api/departments/{departmentId}/supplier-orders/{orderId}/cancel', name: 'api_department_supplier_orders_cancel', methods: ['POST'])]
    public function cancel(string $departmentId, string $orderId, #[CurrentUser] User $user): JsonResponse
    {
        return $this->department($user, $departmentId, fn () => $this->orders->cancel($departmentId, $orderId));
    }

    #[Route('/api/supplier-companies/{companyId}/orders', name: 'api_supplier_orders', methods: ['GET'])]
    public function companyList(string $companyId, #[CurrentUser] User $user): JsonResponse
    {
        return $this->company($user, $companyId, static fn () => null);
    }

    /** Body: {"prices": [int], "shipping_cents": int, "reply"?: string}, Preise in Rappen je Position in der Reihenfolge der Anfrage */
    #[Route('/api/supplier-companies/{companyId}/orders/{orderId}/confirm', name: 'api_supplier_orders_confirm', methods: ['POST'])]
    public function confirm(string $companyId, string $orderId, Request $request, #[CurrentUser] User $user): JsonResponse
    {
        return $this->company($user, $companyId, fn () => $this->orders->confirm($companyId, $orderId, self::body($request)));
    }

    /** Body: {"reply"?: string} */
    #[Route('/api/supplier-companies/{companyId}/orders/{orderId}/decline', name: 'api_supplier_orders_decline', methods: ['POST'])]
    public function decline(string $companyId, string $orderId, Request $request, #[CurrentUser] User $user): JsonResponse
    {
        return $this->company($user, $companyId, fn () => $this->orders->decline($companyId, $orderId, self::body($request)['reply'] ?? null));
    }

    /** @param \Closure(): mixed $action */
    private function department(User $user, string $departmentId, \Closure $action): JsonResponse
    {
        return $this->permissions->deny($user, $departmentId, DepartmentPermission::SUPPLIER_SHOP_USE)
            ?? $this->run($action, fn (): array => $this->orders->forDepartment($departmentId));
    }

    /** @param \Closure(): mixed $action */
    private function company(User $user, string $companyId, \Closure $action): JsonResponse
    {
        return $this->run(function () use ($user, $companyId, $action): void {
            $this->companies->requireCatalogAccess($user, $companyId);
            $action();
        }, fn (): array => $this->orders->forCompany($companyId));
    }

    /**
     * @param \Closure(): mixed $action
     * @param \Closure(): list<array<string, mixed>> $list
     */
    private function run(\Closure $action, \Closure $list): JsonResponse
    {
        try {
            $action();

            return new JsonResponse(['orders' => $list()], 200, ['Cache-Control' => 'no-store']);
        } catch (HttpExceptionInterface $e) {
            return new JsonResponse(['error' => $e->getMessage()], $e->getStatusCode());
        }
    }

    /** @return array<array-key, mixed> */
    private static function body(Request $request): array
    {
        $data = json_decode($request->getContent(), true);

        return \is_array($data) ? $data : [];
    }
}
