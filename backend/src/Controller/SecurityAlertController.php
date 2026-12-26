<?php

declare(strict_types=1);

namespace App\Controller;

use App\Service\Auth\SecurityNotificationService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * «Das war ich nicht» aus einer Sicherheitsmail: öffentlich, der signierte Link (Mail-ID + User, 7 Tage) ist die Berechtigung.
 * Beendet sofort alle Sitzungen und vertrauten Geräte; danach meldet sich der User neu an und ändert das Passwort.
 */
final class SecurityAlertController extends AbstractController
{
    public function __construct(private readonly SecurityNotificationService $notifications)
    {
    }

    #[Route('/api/auth/security-alert/report', name: 'api_auth_security_alert_report', methods: ['POST'])]
    public function report(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);
        $token = \is_array($data) && \is_string($data['token'] ?? null) ? $data['token'] : '';
        if ($token === '' || !$this->notifications->report($token)) {
            return new JsonResponse(['error' => 'invalid_or_expired'], 400);
        }

        $response = new JsonResponse(['ok' => true]);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }
}
