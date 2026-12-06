<?php

declare(strict_types=1);

namespace App\Controller\Public;

use App\Service\Grossanlass\GrossanlassApiKeyService;
use App\Service\Grossanlass\GrossanlassStaffingConflict;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Schnittstelle für Fremdtools: Verfügbarkeit der Helfer eines Anlasses lesen und erfassen. Authentifizierung nur mit dem
 * Anlass-Schlüssel (`X-Api-Key`); der Schlüssel hat kein anderes Recht. Ratenbegrenzt je IP-Adresse.
 */
#[AsController]
#[Route('/api/public/ga-api', name: 'api_public_ga_api_')]
final class PublicGrossanlassApiController
{
    public function __construct(
        private readonly GrossanlassApiKeyService $keys,
        #[Autowire(service: 'limiter.ga_api')]
        private readonly RateLimiterFactory $gaApiLimiter,
    ) {
    }

    #[Route('/helpers', name: 'helpers', methods: ['GET'])]
    public function helpers(Request $request): JsonResponse
    {
        return $this->run($request, fn ($key) => $this->keys->helpersWithAvailability($key));
    }

    #[Route('/helpers/{helperId}/availability', name: 'availability_add', methods: ['POST'])]
    public function addAvailability(Request $request, string $helperId): JsonResponse
    {
        $data = json_decode($request->getContent(), true);
        $data = is_array($data) ? $data : [];

        return $this->run($request, fn ($key) => $this->keys->addAvailability($key, $helperId, $data['starts_at'] ?? null, $data['ends_at'] ?? null), 201);
    }

    #[Route('/availability/{availabilityId}', name: 'availability_delete', methods: ['DELETE'])]
    public function removeAvailability(Request $request, string $availabilityId): JsonResponse
    {
        return $this->run($request, function ($key) use ($availabilityId): array {
            $this->keys->removeAvailability($key, $availabilityId);

            return ['deleted' => true];
        });
    }

    private function run(Request $request, callable $fn, int $okStatus = 200): JsonResponse
    {
        $limit = $this->gaApiLimiter->create($request->getClientIp() ?? 'unknown')->consume();
        if (!$limit->isAccepted()) {
            return new JsonResponse(['error' => 'Zu viele Abfragen.'], 429, ['Retry-After' => (string) max(1, $limit->getRetryAfter()->getTimestamp() - time())]);
        }
        $headers = ['Cache-Control' => 'no-store'];
        try {
            $key = $this->keys->resolve((string) $request->headers->get('X-Api-Key', ''));
        } catch (\RuntimeException) {
            return new JsonResponse(['error' => 'Ungültiger Schlüssel'], 401, $headers);
        }
        try {
            return new JsonResponse($fn($key), $okStatus, $headers);
        } catch (GrossanlassStaffingConflict $e) {
            return new JsonResponse($e->toPayload(), 409, $headers);
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 400, $headers);
        }
    }
}
