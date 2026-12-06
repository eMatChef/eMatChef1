<?php

declare(strict_types=1);

namespace App\Controller\Public;

use App\Service\Grossanlass\GrossanlassOfferService;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;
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

    #[Route('/{departmentId}/offers/{offerId}/reserve', name: 'reserve', requirements: ['departmentId' => '[A-Za-z0-9]{10,32}', 'offerId' => '[A-Za-z0-9]{10,32}'], methods: ['POST'])]
    public function reserve(Request $request, string $departmentId, string $offerId): JsonResponse
    {
        $data = json_decode($request->getContent(), true);
        $data = is_array($data) ? $data : [];

        return $this->run($request, fn (): array => $this->offers->reserve($departmentId, $offerId, $data), 201);
    }

    private function run(Request $request, callable $fn, int $okStatus = 200): JsonResponse
    {
        $limit = $this->gaShopLimiter->create($request->getClientIp() ?? 'unknown')->consume();
        if (!$limit->isAccepted()) {
            return new JsonResponse(['error' => 'Zu viele Abfragen. Bitte kurz warten.'], 429, ['Retry-After' => (string) max(1, $limit->getRetryAfter()->getTimestamp() - time())]);
        }
        try {
            return new JsonResponse($fn(), $okStatus, ['Cache-Control' => 'no-store']);
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 400, ['Cache-Control' => 'no-store']);
        }
    }
}
