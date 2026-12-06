<?php

declare(strict_types=1);

namespace App\Controller\Public;

use App\Service\Grossanlass\GrossanlassHelperAccessService;
use App\Service\Grossanlass\GrossanlassStaffingConflict;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Öffentlicher Einmalzugang für Helfer ohne Login (Link per Mail, 24 Stunden). Je IP-Adresse ratenbegrenzt; jede Antwort
 * ohne gültigen Link ist dieselbe 404, damit Tokens nicht erraten oder unterschieden werden können.
 */
#[AsController]
#[Route('/api/public/ga-helper/{token}', name: 'api_public_ga_helper_', requirements: ['token' => '[A-Za-z0-9_-]{20,128}'])]
final class PublicHelperAccessController
{
    public function __construct(
        private readonly GrossanlassHelperAccessService $access,
        #[Autowire(service: 'limiter.helper_access')]
        private readonly RateLimiterFactory $helperAccessLimiter,
    ) {
    }

    #[Route('', name: 'overview', methods: ['GET'])]
    public function overview(Request $request, string $token): JsonResponse
    {
        return $this->run($request, $token, fn ($access) => $this->access->overview($access));
    }

    #[Route('/availability', name: 'availability_add', methods: ['POST'])]
    public function addAvailability(Request $request, string $token): JsonResponse
    {
        $data = json_decode($request->getContent(), true);
        $data = is_array($data) ? $data : [];

        return $this->run($request, $token, fn ($access) => $this->access->addAvailability($access, $data['starts_at'] ?? null, $data['ends_at'] ?? null), 201);
    }

    #[Route('/availability/{availabilityId}', name: 'availability_delete', methods: ['DELETE'])]
    public function removeAvailability(Request $request, string $token, string $availabilityId): JsonResponse
    {
        return $this->run($request, $token, function ($access) use ($availabilityId): array {
            $this->access->removeAvailability($access, $availabilityId);

            return ['deleted' => true];
        });
    }

    private function run(Request $request, string $token, callable $fn, int $okStatus = 200): JsonResponse
    {
        $limit = $this->helperAccessLimiter->create($request->getClientIp() ?? 'unknown')->consume();
        if (!$limit->isAccepted()) {
            return new JsonResponse(['error' => 'Zu viele Abfragen. Bitte kurz warten.'], 429, ['Retry-After' => (string) max(1, $limit->getRetryAfter()->getTimestamp() - time())]);
        }
        $headers = ['Cache-Control' => 'no-store'];
        try {
            $access = $this->access->resolve($token);
        } catch (\RuntimeException) {
            return new JsonResponse(['error' => 'Der Link ist ungültig oder abgelaufen'], 404, $headers);
        }
        try {
            return new JsonResponse($fn($access), $okStatus, $headers);
        } catch (GrossanlassStaffingConflict $e) {
            return new JsonResponse($e->toPayload(), 409, $headers);
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 400, $headers);
        }
    }
}
