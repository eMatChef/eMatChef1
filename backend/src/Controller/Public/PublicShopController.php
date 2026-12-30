<?php

declare(strict_types=1);

namespace App\Controller\Public;

use App\Service\Grossanlass\GrossanlassOfferService;
use App\Service\Shop\ShopCartService;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Öffentlicher Weiterverkaufs-Shop: Angebote ansehen und reservieren. Ohne Anmeldung, je IP-Adresse ratenbegrenzt; ausserhalb
 * des Shop-Fensters oder bei nicht öffentlichen Angeboten bleibt die Liste leer («Das Angebotsfenster ist geschlossen»).
 */
#[AsController]
#[Route('/api/public/ga-shop', name: 'api_public_ga_shop_')]
final class PublicShopController
{
    public function __construct(
        private readonly GrossanlassOfferService $offers,
        private readonly ShopCartService $cart,
        #[Autowire(service: 'limiter.ga_shop')]
        private readonly RateLimiterFactory $gaShopLimiter,
    ) {
    }

    /** Startseite des Shop-Hosts: die gerade offenen Shops. */
    #[Route('', name: 'open_shops', methods: ['GET'])]
    public function openShops(Request $request): JsonResponse
    {
        return $this->run($request, fn (): array => $this->offers->openShops());
    }

    #[Route('/offer/{code}', name: 'offer_by_code', requirements: ['code' => '[0-9A-Za-z]{18}'], methods: ['GET'])]
    public function offerByCode(Request $request, string $code): JsonResponse
    {
        return $this->run($request, fn (): array => $this->offers->publicOfferByCode(strtoupper($code)));
    }

    #[Route('/{departmentId}', name: 'offers', requirements: ['departmentId' => '[A-Za-z0-9]{10,32}'], methods: ['GET'])]
    public function offers(Request $request, string $departmentId): JsonResponse
    {
        return $this->run($request, fn (): array => $this->offers->publicOffers($departmentId));
    }

    /** Warenkorb des Browsers mit heutigen Preisen und Mengen. Body: {"items": [{"shop_id", "offer_id", "quantity"}]} */
    #[Route('/cart', name: 'cart', methods: ['POST'])]
    public function cart(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);

        return $this->run($request, fn (): array => ['shops' => $this->cart->shops(ShopCartService::browserLines($data['items'] ?? null), null)]);
    }

    /** Verbindlich reservieren, je Anlass ein Vorgang. Body: wie cart, dazu {@see ShopCartService::checkout()} */
    #[Route('/checkout', name: 'checkout', methods: ['POST'])]
    public function checkout(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);
        $data = \is_array($data) ? $data : [];
        $items = \is_array($data['items'] ?? null) ? $data['items'] : [];

        // Jede Position zählt wie eine einzelne Reservierung.
        return $this->run($request, fn (): array => ['results' => $this->cart->checkout($data, null, null, ShopCartService::browserLines($items))], max(1, min(\count($items), ShopCartService::MAX_BROWSER_ITEMS)));
    }

    private function run(Request $request, callable $fn, int $tokens = 1): JsonResponse
    {
        $limit = $this->gaShopLimiter->create($request->getClientIp() ?? 'unknown')->consume($tokens);
        if (!$limit->isAccepted()) {
            return new JsonResponse(['error' => 'Zu viele Abfragen. Bitte kurz warten.'], 429, ['Retry-After' => (string) max(1, $limit->getRetryAfter()->getTimestamp() - time())]);
        }
        try {
            return new JsonResponse($fn(), 200, ['Cache-Control' => 'no-store']);
        } catch (HttpExceptionInterface $e) {
            return new JsonResponse(['error' => $e->getMessage()], $e->getStatusCode(), ['Cache-Control' => 'no-store']);
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 400, ['Cache-Control' => 'no-store']);
        }
    }
}
