<?php

declare(strict_types=1);

namespace App\Controller\Public;

use App\Entity\RepairOrder;
use App\Entity\SupplierApiKey;
use App\Service\Supplier\SupplierApiKeyService;
use App\Service\Supplier\SupplierRepairTemplateService;
use App\Service\Supplier\SupplierRepairTicketService;
use App\Service\Workshop\RepairOrderService;
use App\Service\Workshop\WorkshopTicketCompletionException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Firmen-API für Firmen mit eigenem Tool (docs/supplier/firmen-api.md): dieselben Regeln und Daten wie im Firmenportal, Anmeldung
 * mit dem Zugriffsschlüssel der Firma (`X-Api-Key`). Ratenbegrenzt je IP-Adresse.
 */
#[AsController]
#[Route('/api/public/company/v1', name: 'api_public_company_')]
final class PublicSupplierApiController
{
    public function __construct(
        private readonly SupplierApiKeyService $keys,
        private readonly RepairOrderService $orders,
        private readonly SupplierRepairTicketService $tickets,
        private readonly SupplierRepairTemplateService $templates,
        private readonly EntityManagerInterface $entityManager,
        #[Autowire(service: 'limiter.company_api')]
        private readonly RateLimiterFactory $companyApiLimiter,
    ) {
    }

    #[Route('/repair-orders', name: 'orders', methods: ['GET'])]
    public function orders(Request $request): JsonResponse
    {
        return $this->run($request, fn (SupplierApiKey $key, string $companyId): array => [
            'repair_orders' => array_map(fn (RepairOrder $o): array => $this->orders->serialize($o, 'supplier'), $this->orders->listForSupplier($companyId)),
        ]);
    }

    #[Route('/repair-orders/{orderId}', name: 'order', methods: ['GET'])]
    public function order(Request $request, string $orderId): JsonResponse
    {
        return $this->run($request, fn (SupplierApiKey $key, string $companyId): array => $this->orderResult($this->orders->requireForSupplier($companyId, $orderId)));
    }

    /** Body: estimated_total (über dem Kostendach → quote_needed), final_amount */
    #[Route('/repair-orders/{orderId}', name: 'order_update', methods: ['PATCH'])]
    public function updateOrder(Request $request, string $orderId): JsonResponse
    {
        return $this->run($request, fn (SupplierApiKey $key, string $companyId): array => $this->orderResult(
            $this->orders->supplierUpdate($this->orders->requireForSupplier($companyId, $orderId), $this->body($request)),
        ));
    }

    /** Body: {status: received|in_progress|shipped, final_amount?} */
    #[Route('/repair-orders/{orderId}/transition', name: 'order_transition', methods: ['POST'])]
    public function transitionOrder(Request $request, string $orderId): JsonResponse
    {
        return $this->run($request, function (SupplierApiKey $key, string $companyId) use ($request, $orderId): array {
            $data = $this->body($request);

            return $this->orderResult($this->orders->supplierTransition($this->orders->requireForSupplier($companyId, $orderId), $this->status($data), $data));
        });
    }

    /** Rechnung als PDF (multipart, Feld invoice) */
    #[Route('/repair-orders/{orderId}/invoice', name: 'order_invoice', methods: ['POST'])]
    public function invoice(Request $request, string $orderId): JsonResponse
    {
        return $this->run($request, function (SupplierApiKey $key, string $companyId) use ($request, $orderId): array {
            $file = $request->files->get('invoice');
            if (!$file instanceof UploadedFile) {
                throw new \InvalidArgumentException('invoice ist erforderlich');
            }

            return $this->orderResult($this->orders->attachInvoice($this->orders->requireForSupplier($companyId, $orderId), $key->getCreatedBy(), $file));
        });
    }

    #[Route('/tickets', name: 'tickets', methods: ['GET'])]
    public function tickets(Request $request): JsonResponse
    {
        $status = trim((string) $request->query->get('status', ''));

        return $this->run($request, fn (SupplierApiKey $key, string $companyId): array => ['tickets' => $this->tickets->listTickets($companyId, $status !== '' ? $status : null)]);
    }

    #[Route('/tickets/{ticketId}', name: 'ticket', methods: ['GET'])]
    public function ticket(Request $request, string $ticketId): JsonResponse
    {
        return $this->run($request, fn (SupplierApiKey $key, string $companyId): array => ['ticket' => $this->requireTicket($companyId, $ticketId)]);
    }

    /** Body: estimated_cost, actual_cost, resolution_notes */
    #[Route('/tickets/{ticketId}', name: 'ticket_update', methods: ['PATCH'])]
    public function updateTicket(Request $request, string $ticketId): JsonResponse
    {
        return $this->run($request, function (SupplierApiKey $key, string $companyId) use ($request, $ticketId): array {
            $this->requireTicket($companyId, $ticketId);

            return ['ticket' => $this->tickets->updateTicket($companyId, $ticketId, $this->ticketData($request, ['estimated_cost', 'actual_cost', 'resolution_notes']))];
        });
    }

    /** Body: {status, estimated_cost?, actual_cost?, resolution_action?, resolution_notes?} */
    #[Route('/tickets/{ticketId}/transition', name: 'ticket_transition', methods: ['POST'])]
    public function transitionTicket(Request $request, string $ticketId): JsonResponse
    {
        return $this->run($request, function (SupplierApiKey $key, string $companyId) use ($request, $ticketId): array {
            $this->requireTicket($companyId, $ticketId);
            $data = $this->ticketData($request, ['status', 'estimated_cost', 'actual_cost', 'resolution_action', 'resolution_notes']);

            return ['ticket' => $this->tickets->transitionTicket($companyId, $ticketId, ['status' => $this->status($data)] + $data, $key->getCreatedBy())];
        });
    }

    /** Vorlagen der Firma mit Listenpreisen */
    #[Route('/repair-templates', name: 'templates', methods: ['GET'])]
    public function templates(Request $request): JsonResponse
    {
        return $this->run($request, fn (SupplierApiKey $key, string $companyId): array => ['repair_templates' => $this->templates->listMergedForCompany($companyId)]);
    }

    /** Eigene Vorlage anlegen; Preise danach mit PATCH setzen */
    #[Route('/repair-templates', name: 'template_create', methods: ['POST'])]
    public function createTemplate(Request $request): JsonResponse
    {
        return $this->run($request, function (SupplierApiKey $key) use ($request): array {
            $row = $this->templates->createOwnTemplate($key->getSupplierCompany(), $this->body($request));
            $this->entityManager->flush();

            return ['repair_template' => $this->templates->serialize($row)];
        }, 201);
    }

    /** Body: prices_json, services_json, flat_rate_chf, is_active; bei eigenen Vorlagen auch name, manufacturer, structure_json, … */
    #[Route('/repair-templates/{templateKey}', name: 'template_update', methods: ['PATCH'])]
    public function updateTemplate(Request $request, string $templateKey): JsonResponse
    {
        return $this->run($request, function (SupplierApiKey $key) use ($request, $templateKey): array {
            $row = $this->templates->update($key->getSupplierCompany(), $templateKey, $this->body($request));
            $this->entityManager->flush();

            return ['repair_template' => $this->templates->serialize($row)];
        });
    }

    /** @param callable(SupplierApiKey, string): array<string, mixed> $action */
    private function run(Request $request, callable $action, int $okStatus = 200): JsonResponse
    {
        $headers = ['Cache-Control' => 'no-store'];
        $limit = $this->companyApiLimiter->create($request->getClientIp() ?? 'unknown')->consume();
        if (!$limit->isAccepted()) {
            return new JsonResponse(['error' => 'Zu viele Abfragen'], 429, $headers + ['Retry-After' => (string) max(1, $limit->getRetryAfter()->getTimestamp() - time())]);
        }
        $key = $this->keys->resolve((string) $request->headers->get('X-Api-Key', ''));
        if ($key === null) {
            return new JsonResponse(['error' => 'Ungültiger Schlüssel'], 401, $headers);
        }
        try {
            return new JsonResponse($action($key, (string) $key->getSupplierCompany()->getId()), $okStatus, $headers);
        } catch (AccessDeniedHttpException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 403, $headers);
        } catch (\OutOfBoundsException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 404, $headers);
        } catch (WorkshopTicketCompletionException|\DomainException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 422, $headers);
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 400, $headers);
        }
    }

    /** @return array<string, mixed> */
    private function orderResult(RepairOrder $order): array
    {
        return ['repair_order' => $this->orders->serialize($order, 'supplier')];
    }

    /** @return array<string, mixed> */
    private function requireTicket(string $companyId, string $ticketId): array
    {
        try {
            return $this->tickets->getTicket($companyId, $ticketId);
        } catch (\InvalidArgumentException $e) {
            throw new \OutOfBoundsException($e->getMessage(), 0, $e);
        }
    }

    /** @return array<string, mixed> */
    private function body(Request $request): array
    {
        $data = json_decode($request->getContent(), true);
        if (!\is_array($data)) {
            throw new \InvalidArgumentException('Ungültiges JSON');
        }

        return $data;
    }

    /** @param array<string, mixed> $data */
    private function status(array $data): string
    {
        return \is_string($data['status'] ?? null) ? $data['status'] : '';
    }

    /**
     * Nur dokumentierte Felder; Beträge als Zahl ≥ 0 (der Ticket-Service prüft Beträge nicht).
     *
     * @param list<string> $fields
     *
     * @return array<string, mixed>
     */
    private function ticketData(Request $request, array $fields): array
    {
        $data = array_intersect_key($this->body($request), array_flip($fields));
        foreach ($data as $field => $value) {
            if ($value === null) {
                continue;
            }
            $valid = \in_array($field, ['estimated_cost', 'actual_cost'], true)
                ? is_numeric($value) && (float) $value >= 0 && (float) $value < 1e8
                : \is_string($value);
            if (!$valid) {
                throw new \InvalidArgumentException($field . ' ist ungültig');
            }
        }

        return $data;
    }
}
