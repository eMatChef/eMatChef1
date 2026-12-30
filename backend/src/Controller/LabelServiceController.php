<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Service\Label\LabelOrderService;
use App\Service\Pdf\PdfResponseFactory;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Etikettenservice: Produkte pflegen, Aufträge annehmen, drucken, versenden. Nur Superadmin und Personen mit `ROLE_LABELSERVICE`. */
#[Route('/api/label-service', name: 'api_label_service_')]
#[IsGranted('ROLE_USER')]
final class LabelServiceController extends AbstractController
{
    public function __construct(
        private readonly LabelOrderService $orders,
        private readonly PdfResponseFactory $pdfResponses,
    ) {
    }

    /** Neue Bestellungen für den Hinweis im Menü. */
    #[Route('/count', name: 'count', methods: ['GET'])]
    public function count(#[CurrentUser] User $user): Response
    {
        return $this->run($user, fn (): array => ['submitted' => $this->orders->countSubmitted()]);
    }

    /** Query: tab = new|print|ship|shipped|done, q = Department oder Bestellnummer, unpaid = 1, offset, limit */
    #[Route('', name: 'overview', methods: ['GET'])]
    public function overview(Request $request, #[CurrentUser] User $user): Response
    {
        $query = $request->query;

        return $this->run($user, fn (): array => $this->orders->overview(
            $query->getString('tab', 'new'),
            $query->getString('q'),
            $query->getBoolean('unpaid'),
            $query->getInt('offset'),
            $query->getInt('limit', 25),
        ));
    }

    /** Body: {"name": string, "size": string, "prices": [{"quantity": int, "price_cents": int}], "shipping_cents": int, "active": bool} */
    #[Route('/products', name: 'product_create', methods: ['POST'])]
    #[Route('/products/{id}', name: 'product_update', methods: ['PUT'])]
    public function saveProduct(Request $request, #[CurrentUser] User $user, ?string $id = null): Response
    {
        return $this->run($user, fn (): array => $this->orders->saveProduct($id, $this->body($request))->toArray());
    }

    #[Route('/orders/{id}/accept', name: 'accept', methods: ['POST'])]
    public function accept(string $id, #[CurrentUser] User $user): Response
    {
        return $this->run($user, fn (): array => $this->orders->accept($id, $user)->toArray());
    }

    #[Route('/orders/{id}/printed', name: 'printed', methods: ['POST'])]
    public function printed(string $id, #[CurrentUser] User $user): Response
    {
        return $this->run($user, fn (): array => $this->orders->markPrinted($id, $user)->toArray());
    }

    #[Route('/orders/{id}/ship', name: 'ship', methods: ['POST'])]
    public function ship(string $id, #[CurrentUser] User $user): Response
    {
        return $this->run($user, fn (): array => $this->orders->ship($id, $user)->toArray());
    }

    #[Route('/orders/{id}/cancel', name: 'cancel', methods: ['POST'])]
    public function cancel(string $id, #[CurrentUser] User $user): Response
    {
        return $this->run($user, fn (): array => $this->orders->cancel($id, null, $user)->toArray());
    }

    /** Body: {"paid": bool} */
    #[Route('/orders/{id}/paid', name: 'paid', methods: ['POST'])]
    public function paid(string $id, Request $request, #[CurrentUser] User $user): Response
    {
        return $this->run($user, fn (): array => $this->orders->setPaid($id, ($this->body($request)['paid'] ?? null) === true, $user)->toArray());
    }

    /** Body: {"reprint"?: bool}. POST, weil die Codes danach als gedruckt gelten. */
    #[Route('/orders/{id}/print', name: 'print', methods: ['POST'])]
    public function print(string $id, Request $request, #[CurrentUser] User $user): Response
    {
        return $this->run($user, fn (): Response => $this->pdfResponses->create(
            $this->orders->print($id, ($this->body($request)['reprint'] ?? false) === true, $user),
            'etiketten-' . $id . '.pdf',
        ));
    }

    /** Body: {"code": string} */
    #[Route('/orders/{id}/misprint', name: 'misprint', methods: ['POST'])]
    public function misprint(string $id, Request $request, #[CurrentUser] User $user): Response
    {
        return $this->run($user, function () use ($id, $request, $user): array {
            $code = $this->body($request)['code'] ?? null;
            $this->orders->replaceMisprint($id, \is_string($code) ? $code : '', $user);

            return ['success' => true];
        });
    }

    /** @return array<array-key, mixed> */
    private function body(Request $request): array
    {
        $data = json_decode($request->getContent(), true);

        return \is_array($data) ? $data : [];
    }

    /** @param \Closure(): (array<string, mixed>|Response) $action */
    private function run(User $user, \Closure $action): Response
    {
        if (!LabelOrderService::canServe($user)) {
            return new JsonResponse(['error' => 'Der Etikettenservice ist für dieses Konto nicht freigeschaltet'], 403);
        }
        try {
            $result = $action();
        } catch (HttpExceptionInterface $e) {
            return new JsonResponse(['error' => $e->getMessage()], $e->getStatusCode());
        }

        return $result instanceof Response ? $result : new JsonResponse($result);
    }
}
