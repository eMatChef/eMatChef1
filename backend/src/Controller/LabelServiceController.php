<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\LabelOrder;
use App\Entity\User;
use App\Service\Label\LabelItemService;
use App\Service\Label\LabelOrderService;
use App\Service\Label\LabelOverviewService;
use App\Service\Pdf\PdfResponseFactory;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Etikettenservice: Produkte pflegen, Aufträge annehmen, zuweisen, drucken, versenden. Superadmin und Personen mit `ROLE_LABELSERVICE`;
 * mit `ROLE_LABELPRINTER` nur drucken und versenden, was ihnen zugewiesen ist.
 */
#[Route('/api/label-service', name: 'api_label_service_')]
#[IsGranted('ROLE_USER')]
final class LabelServiceController extends AbstractController
{
    private const MAX_IDS = 100;

    public function __construct(
        private readonly LabelOrderService $orders,
        private readonly LabelItemService $items,
        private readonly LabelOverviewService $overview,
        private readonly PdfResponseFactory $pdfResponses,
    ) {
    }

    /** Neue bzw. zugewiesene Bestellungen für den Hinweis im Menü. */
    #[Route('/count', name: 'count', methods: ['GET'])]
    public function count(#[CurrentUser] User $user): Response
    {
        return $this->run($user, fn (): array => ['count' => $this->orders->countOpen($user)], static fn (): array => []);
    }

    /** Query: tab = new|print|ship|shipped|done, q = Department oder Bestellnummer, unpaid = 1, assigned = me|none, offset, limit */
    #[Route('', name: 'overview', methods: ['GET'])]
    public function overview(Request $request, #[CurrentUser] User $user): Response
    {
        $query = $request->query;

        return $this->run($user, fn (): array => $this->orders->overview(
            $user,
            $query->getString('tab', 'new'),
            $query->getString('q'),
            $query->getBoolean('unpaid'),
            $query->getInt('offset'),
            $query->getInt('limit', 25),
            $query->getString('assigned'),
        ), static fn (): array => []);
    }

    /** Ein- oder ausschalten, nur Superadmin. Body: {"enabled": bool, "note"?: string} */
    #[Route('/settings', name: 'settings', methods: ['PUT'])]
    public function settings(Request $request, #[CurrentUser] User $user): Response
    {
        return $this->run($user, function () use ($request, $user): array {
            if (!\in_array('ROLE_SUPERADMIN', $user->getRoles(), true)) {
                throw new AccessDeniedHttpException('Nur der Superadmin schaltet den Etikettenservice ein oder aus');
            }
            $data = $this->body($request);
            if (!\is_bool($data['enabled'] ?? null)) {
                throw new BadRequestHttpException('enabled ist nötig');
            }
            $this->orders->setEnabled($data['enabled'], \is_string($data['note'] ?? null) ? $data['note'] : '', $user);

            return $this->orders->service();
        });
    }

    /** Body: {"name": string, "size": string, "template"?: string, "prices": [{"quantity": int, "price_cents": int}], "shipping_cents": int, "active": bool} */
    #[Route('/products', name: 'product_create', methods: ['POST'])]
    #[Route('/products/{id}', name: 'product_update', methods: ['PUT'])]
    public function saveProduct(Request $request, #[CurrentUser] User $user, ?string $id = null): Response
    {
        return $this->run($user, fn (): array => $this->orders->saveProduct($id, $this->body($request))->toArray());
    }

    /** Body: {"ids": [string]}, alle vom selben Department */
    #[Route('/orders/accept', name: 'accept', methods: ['POST'])]
    public function accept(Request $request, #[CurrentUser] User $user): Response
    {
        return $this->run($user, fn (): array => $this->rows($this->orders->accept($this->ids($request), $user), $user));
    }

    /** Body: {"ids": [string], "user_id": string|null}, alle vom selben Department; null nimmt die Zuweisung zurück */
    #[Route('/orders/assign', name: 'assign', methods: ['POST'])]
    public function assign(Request $request, #[CurrentUser] User $user): Response
    {
        return $this->run($user, function () use ($request, $user): array {
            $userId = $this->body($request)['user_id'] ?? null;
            if ($userId !== null && !\is_string($userId)) {
                throw new BadRequestHttpException('user_id muss ein Text oder null sein');
            }

            return $this->rows($this->orders->assign($this->ids($request), $userId, $user), $user);
        });
    }

    /** Body: {"ids": [string]} */
    #[Route('/orders/printed', name: 'printed', methods: ['POST'])]
    public function printed(Request $request, #[CurrentUser] User $user): Response
    {
        return $this->run($user, fn (): array => $this->rows($this->orders->markPrinted($this->ids($request), $user), $user), fn (): array => $this->ids($request));
    }

    /** Body: {"ids": [string], "mixed_addresses"?: bool} */
    #[Route('/orders/ship', name: 'ship', methods: ['POST'])]
    public function ship(Request $request, #[CurrentUser] User $user): Response
    {
        return $this->run($user, fn (): array => $this->rows($this->orders->ship($this->ids($request), ($this->body($request)['mixed_addresses'] ?? false) === true, $user), $user), fn (): array => $this->ids($request));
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

    /** Body: {"ids": [string], "reprint"?: bool}. POST, weil die Codes danach als gedruckt gelten. */
    #[Route('/orders/print', name: 'print', methods: ['POST'])]
    public function print(Request $request, #[CurrentUser] User $user): Response
    {
        return $this->run($user, fn (): Response => $this->pdfResponses->create(
            $this->orders->print($this->ids($request), ($this->body($request)['reprint'] ?? false) === true, $user),
            'etiketten.pdf',
        ), fn (): array => $this->ids($request));
    }

    /** Body: {"ids": [string]}. Texte und Codes beschrifteter Etiketten; das PDF entsteht im Browser aus denselben Vorlagen wie im Department. */
    #[Route('/orders/labels', name: 'labels', methods: ['POST'])]
    public function labels(Request $request, #[CurrentUser] User $user): Response
    {
        return $this->run($user, fn (): array => ['labels' => $this->items->printData($this->ids($request))], fn (): array => $this->ids($request));
    }

    /** Codes und Stand, ohne Angaben zum Material des Departments. Query: q, offset */
    #[Route('/orders/{id}/codes', name: 'codes', methods: ['GET'])]
    public function codes(string $id, Request $request, #[CurrentUser] User $user): Response
    {
        return $this->run($user, fn (): array => $this->overview->orderCodes($id, null, $request->query->getString('q'), $request->query->getInt('offset')), static fn (): array => [$id]);
    }

    /** Body: {"code": string} */
    #[Route('/orders/{id}/misprint', name: 'misprint', methods: ['POST'])]
    public function misprint(string $id, Request $request, #[CurrentUser] User $user): Response
    {
        return $this->run($user, function () use ($id, $request, $user): array {
            $code = $this->body($request)['code'] ?? null;
            $this->orders->replaceMisprint($id, \is_string($code) ? $code : '', $user);

            return ['success' => true];
        }, static fn (): array => [$id]);
    }

    /** @return list<string> */
    private function ids(Request $request): array
    {
        $ids = $this->body($request)['ids'] ?? null;
        $ids = \is_array($ids) ? array_values(array_unique(array_filter($ids, \is_string(...)))) : [];
        if ($ids === [] || \count($ids) > self::MAX_IDS) {
            throw new BadRequestHttpException(sprintf('ids: 1 bis %d Bestellungen', self::MAX_IDS));
        }

        return $ids;
    }

    /**
     * @param list<LabelOrder> $orders
     * @return array<string, mixed>
     */
    private function rows(array $orders, User $user): array
    {
        return ['orders' => array_map(static fn (LabelOrder $order): array => LabelOrderService::row($order, $user), $orders)];
    }

    /** @return array<array-key, mixed> */
    private function body(Request $request): array
    {
        $data = json_decode($request->getContent(), true);

        return \is_array($data) ? $data : [];
    }

    /**
     * @param \Closure(): (array<string, mixed>|Response) $action
     * @param (\Closure(): list<string>)|null $printerIds Mit der Freigabe «Nur zugewiesene Aufträge» erlaubt, wenn alle diese Bestellungen zugewiesen sind; null = nie
     */
    private function run(User $user, \Closure $action, ?\Closure $printerIds = null): Response
    {
        if (!($printerIds === null ? LabelOrderService::canServe($user) : LabelOrderService::canPrint($user))) {
            return new JsonResponse(['error' => 'Der Etikettenservice ist für dieses Konto nicht freigeschaltet'], 403);
        }
        try {
            if ($printerIds !== null) {
                $this->orders->assertVisible($printerIds(), $user);
            }
            $result = $action();
        } catch (HttpExceptionInterface $e) {
            return new JsonResponse(['error' => $e->getMessage()], $e->getStatusCode());
        }

        return $result instanceof Response ? $result : new JsonResponse($result);
    }
}
