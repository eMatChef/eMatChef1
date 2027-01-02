<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Service\Public\QrResolver;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Eine Auflösung für alle Kanäle (Handykamera, App-Scanner, Handeingabe). Öffentlich erreichbar, mit
 * Ratenbegrenzung je IP-Adresse, angemeldet je Person (ein Lager teilt sich eine IP-Adresse); ist ein Benutzer angemeldet,
 * liefert sie die interne Ansicht und Korrekturvorschläge.
 */
#[AsController]
#[Route('/api/qr', name: 'api_qr_')]
final class QrResolveController
{
    public function __construct(
        private readonly QrResolver $resolver,
        private readonly RateLimiterFactory $qrResolveLimiter,
        private readonly RateLimiterFactory $qrResolveUserLimiter,
    ) {
    }

    #[Route('/{code}', name: 'resolve', requirements: ['code' => '[^/]+'], methods: ['GET'])]
    public function resolve(Request $request, string $code, #[CurrentUser] ?User $user = null): JsonResponse
    {
        $limiter = $user instanceof User
            ? $this->qrResolveUserLimiter->create((string) $user->getId())
            : $this->qrResolveLimiter->create($request->getClientIp() ?? 'unknown');
        $limit = $limiter->consume();
        if (!$limit->isAccepted()) {
            $retryAfter = max(1, $limit->getRetryAfter()->getTimestamp() - time());

            return new JsonResponse(
                ['state' => 'rate_limited', 'message' => 'Zu viele Abfragen. Bitte kurz warten.'],
                429,
                ['Retry-After' => (string) $retryAfter, 'Cache-Control' => 'no-store'],
            );
        }

        $result = $this->resolver->resolve($code, $user);

        return new JsonResponse($result->toArray(), $result->httpStatus(), ['Cache-Control' => 'private, no-store']);
    }
}
