<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\RepairOrder;
use App\Entity\User;
use App\Security\Voter\SupplierCompanyVoter;
use App\Service\Supplier\SupplierCompanyAccessService;
use App\Service\Workshop\RepairOrderService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Reparaturaufträge im Firmenportal (Capability repairs). */
#[Route('/api/supplier-companies/{companyId}/repair-orders', name: 'api_supplier_repair_orders_')]
#[IsGranted('ROLE_USER')]
#[IsGranted(SupplierCompanyVoter::ACCESS, subject: 'companyId')]
class SupplierRepairOrderController extends AbstractController
{
    public function __construct(
        private RepairOrderService $orders,
        private SupplierCompanyAccessService $accessService,
    ) {
    }

    #[Route('', name: 'list', methods: ['GET'])]
    public function list(string $companyId): JsonResponse
    {
        return $this->guard($companyId, fn (): JsonResponse => new JsonResponse([
            'repair_orders' => array_map(
                fn (RepairOrder $o): array => $this->orders->serialize($o, 'supplier'),
                $this->orders->listForSupplier($companyId),
            ),
        ]));
    }

    /** Body: estimated_total (über dem Kostendach → quote_needed), final_amount */
    #[Route('/{orderId}', name: 'update', methods: ['PATCH'])]
    public function update(string $companyId, string $orderId, Request $request): JsonResponse
    {
        return $this->guard($companyId, function () use ($companyId, $orderId, $request): JsonResponse {
            $order = $this->orders->supplierUpdate($this->orders->requireForSupplier($companyId, $orderId), $this->body($request));

            return new JsonResponse(['repair_order' => $this->orders->serialize($order, 'supplier')]);
        });
    }

    /** Body: {status: received|in_progress|shipped, final_amount?} */
    #[Route('/{orderId}/transition', name: 'transition', methods: ['POST'])]
    public function transition(string $companyId, string $orderId, Request $request): JsonResponse
    {
        return $this->guard($companyId, function () use ($companyId, $orderId, $request): JsonResponse {
            $data = $this->body($request);
            $order = $this->orders->supplierTransition(
                $this->orders->requireForSupplier($companyId, $orderId),
                (string) ($data['status'] ?? ''),
                $data,
            );

            return new JsonResponse(['repair_order' => $this->orders->serialize($order, 'supplier')]);
        });
    }

    /** Rechnung als PDF (Feld invoice). */
    #[Route('/{orderId}/invoice', name: 'invoice', methods: ['POST'])]
    public function invoice(string $companyId, string $orderId, Request $request): JsonResponse
    {
        return $this->guard($companyId, function (User $user) use ($companyId, $orderId, $request): JsonResponse {
            $file = $request->files->get('invoice');
            if (!$file instanceof UploadedFile) {
                return new JsonResponse(['error' => 'invoice ist erforderlich'], 400);
            }
            $order = $this->orders->attachInvoice($this->orders->requireForSupplier($companyId, $orderId), $user, $file);

            return new JsonResponse(['repair_order' => $this->orders->serialize($order, 'supplier')]);
        });
    }

    /** @param callable(User): JsonResponse $action */
    private function guard(string $companyId, callable $action): JsonResponse
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            return new JsonResponse(['error' => 'Zugriff verweigert'], 403);
        }
        try {
            $this->accessService->requireRepairsAccess($user, $companyId);

            return $action($user);
        } catch (AccessDeniedHttpException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 403);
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
