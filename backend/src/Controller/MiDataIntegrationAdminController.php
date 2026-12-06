<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Service\Auth\AdminMfaGuard;
use App\Service\Auth\CurrentAuthSession;
use App\Service\Auth\HitobitoOAuthClient;
use App\Service\Auth\MiDataOAuthSettings;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * MiData-Login (OIDC) durch den Superadmin konfigurieren.
 *
 * Ändern (PUT/DELETE) verlangt bei jeder Änderung den zweiten Faktor neu: Die zentrale Sperre (AdminMfaPolicy,
 * /api/admin/integrations/*) prüft Superadmin, TOTP und MFA-Sitzung; hier gilt zusätzlich, dass der Step-up höchstens
 * STEP_UP_SECONDS alt ist, und er wird nach der Änderung verbraucht. Das Client-Secret wird nie zurückgegeben.
 */
#[Route('/api/admin/integrations/midata', name: 'api_admin_integrations_midata_')]
#[IsGranted('ROLE_SUPERADMIN')]
final class MiDataIntegrationAdminController extends AbstractController
{
    /** Step-up muss unmittelbar vor der Änderung erfolgt sein (nicht nur innerhalb der allgemeinen 10 Minuten). */
    public const STEP_UP_SECONDS = 120;

    public function __construct(
        private readonly MiDataOAuthSettings $settings,
        private readonly HitobitoOAuthClient $oauthClient,
        private readonly CurrentAuthSession $currentSession,
        private readonly EntityManagerInterface $entityManager,
    ) {}

    #[Route('', name: 'get', methods: ['GET'])]
    public function get(): JsonResponse
    {
        return $this->respond();
    }

    /**
     * Body: {"enabled": bool, "issuer": string, "client_id": string, "client_secret"?: string|null, "redirect_uri": string}
     * client_secret fehlt oder null = bisheriges Secret behalten; "" = Secret entfernen.
     */
    #[Route('', name: 'put', methods: ['PUT'])]
    public function put(Request $request): JsonResponse
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->noStore(new JsonResponse(['error' => 'Nicht authentifiziert'], 401));
        }
        $stepUpDenied = $this->requireFreshStepUp();
        if ($stepUpDenied !== null) {
            return $stepUpDenied;
        }
        $data = json_decode($request->getContent(), true);
        if (!\is_array($data)) {
            return $this->noStore(new JsonResponse(['error' => 'Ungültiger JSON-Body'], 400));
        }
        $secret = $data['client_secret'] ?? null;
        if ($secret !== null && !\is_string($secret)) {
            return $this->noStore(new JsonResponse(['error' => 'client_secret muss ein Text sein'], 400));
        }

        try {
            $this->settings->save(
                (bool) ($data['enabled'] ?? false),
                \is_string($data['issuer'] ?? null) ? $data['issuer'] : '',
                \is_string($data['client_id'] ?? null) ? $data['client_id'] : '',
                $secret,
                \is_string($data['redirect_uri'] ?? null) ? $data['redirect_uri'] : '',
                $user,
            );
        } catch (\InvalidArgumentException $exception) {
            return $this->noStore(new JsonResponse(['error' => 'invalid', 'message' => $exception->getMessage()], 422));
        }
        $this->consumeStepUp();

        return $this->respond();
    }

    /** Gespeicherte Konfiguration löschen: danach gelten wieder die MIDATA_OAUTH_*-Umgebungsvariablen. */
    #[Route('', name: 'delete', methods: ['DELETE'])]
    public function delete(): JsonResponse
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->noStore(new JsonResponse(['error' => 'Nicht authentifiziert'], 401));
        }
        $stepUpDenied = $this->requireFreshStepUp();
        if ($stepUpDenied !== null) {
            return $stepUpDenied;
        }
        $this->settings->deleteStored($user);
        $this->consumeStepUp();

        return $this->respond();
    }

    /** Verbindungstest gegen die wirksame Konfiguration (nur lesend, ohne Step-up). */
    #[Route('/test', name: 'test', methods: ['GET'])]
    public function test(): JsonResponse
    {
        return $this->noStore(new JsonResponse($this->oauthClient->diagnose()));
    }

    private function requireFreshStepUp(): ?JsonResponse
    {
        $session = $this->currentSession->getAuthenticated();
        if ($session !== null && $session->hasFreshStepUp(self::STEP_UP_SECONDS)) {
            return null;
        }

        // Gleiches Format wie AdminMfaGuardSubscriber: das Frontend öffnet den Step-up-Dialog und wiederholt die Anfrage.
        return $this->noStore(new JsonResponse([
            'error' => AdminMfaGuard::STEP_UP_REQUIRED,
            'message' => 'Bitte bestätige die Änderung mit deinem zweiten Faktor.',
        ], 403));
    }

    private function consumeStepUp(): void
    {
        $session = $this->currentSession->getAuthenticated();
        if ($session !== null) {
            $session->consumeStepUp();
            $this->entityManager->flush();
        }
    }

    private function respond(): JsonResponse
    {
        $config = $this->settings->effective();

        return $this->noStore(new JsonResponse($config->toPublicArray() + [
            'configured' => $this->oauthClient->isConfigured(),
            'effective_redirect_uri' => $this->oauthClient->redirectUri(),
            'known_issuers' => array_map(
                static fn (string $url, string $label): array => ['url' => $url, 'label' => $label],
                array_keys(MiDataOAuthSettings::KNOWN_ISSUERS),
                array_values(MiDataOAuthSettings::KNOWN_ISSUERS),
            ),
        ]));
    }

    private function noStore(JsonResponse $response): JsonResponse
    {
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }
}
