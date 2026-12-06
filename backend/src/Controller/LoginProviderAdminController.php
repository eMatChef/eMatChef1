<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Service\Auth\AdminMfaGuard;
use App\Service\Auth\CurrentAuthSession;
use App\Service\Auth\GoogleOAuthClient;
use App\Service\Auth\GoogleOAuthSettings;
use App\Service\Auth\HitobitoOAuthClient;
use App\Service\Auth\MiDataBundOrganisationMapping;
use App\Service\Auth\MiDataOAuthSettings;
use App\Service\Auth\OAuthProviderSettings;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Login-Anbieter (MiData, Google) durch den Superadmin konfigurieren.
 *
 * Ändern (PUT/DELETE) verlangt bei jeder Änderung den zweiten Faktor neu: Die zentrale Sperre (AdminMfaPolicy,
 * /api/admin/integrations/*) prüft Superadmin, TOTP und MFA-Sitzung; hier gilt zusätzlich, dass der Step-up höchstens
 * STEP_UP_SECONDS alt ist, und er wird nach der Änderung verbraucht. Das Client-Secret wird nie zurückgegeben.
 */
#[Route('/api/admin/integrations/{provider}', name: 'api_admin_integrations_login_provider_', requirements: ['provider' => 'midata|google'])]
#[IsGranted('ROLE_SUPERADMIN')]
final class LoginProviderAdminController extends AbstractController
{
    /** Step-up muss unmittelbar vor der Änderung erfolgt sein (nicht nur innerhalb der allgemeinen 10 Minuten). */
    public const STEP_UP_SECONDS = 120;

    public function __construct(
        private readonly MiDataOAuthSettings $midataSettings,
        private readonly HitobitoOAuthClient $midataClient,
        private readonly GoogleOAuthSettings $googleSettings,
        private readonly GoogleOAuthClient $googleClient,
        private readonly CurrentAuthSession $currentSession,
        private readonly EntityManagerInterface $entityManager,
        private readonly MiDataBundOrganisationMapping $bundOrganisation,
    ) {}

    #[Route('', name: 'get', methods: ['GET'])]
    public function get(string $provider): JsonResponse
    {
        return $this->respond($provider);
    }

    /**
     * Body: {"enabled": bool, "issuer": string, "client_id": string, "client_secret"?: string|null, "redirect_uri": string,
     * "bund_organisation_id"?: string} (nur MiData)
     * client_secret fehlt oder null = bisheriges Secret behalten; "" = Secret entfernen.
     */
    #[Route('', name: 'put', methods: ['PUT'])]
    public function put(string $provider, Request $request): JsonResponse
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

        $bundOrganisationId = $data['bund_organisation_id'] ?? null;
        if ($bundOrganisationId !== null && (!\is_string($bundOrganisationId) || $provider !== 'midata')) {
            return $this->noStore(new JsonResponse(['error' => 'bund_organisation_id ist nur für MiData als Text erlaubt'], 400));
        }

        try {
            if (\is_string($bundOrganisationId) && $bundOrganisationId !== '') {
                $this->bundOrganisation->assign($bundOrganisationId);
            }
            $this->settings($provider)->save(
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

        return $this->respond($provider);
    }

    /** Gespeicherte Konfiguration löschen: danach gelten wieder die MIDATA_OAUTH_*-Umgebungsvariablen. */
    #[Route('', name: 'delete', methods: ['DELETE'])]
    public function delete(string $provider): JsonResponse
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            return $this->noStore(new JsonResponse(['error' => 'Nicht authentifiziert'], 401));
        }
        $stepUpDenied = $this->requireFreshStepUp();
        if ($stepUpDenied !== null) {
            return $stepUpDenied;
        }
        $this->settings($provider)->deleteStored($user);
        $this->consumeStepUp();

        return $this->respond($provider);
    }

    /** Verbindungstest gegen die wirksame Konfiguration (nur lesend, ohne Step-up). */
    #[Route('/test', name: 'test', methods: ['GET'])]
    public function test(string $provider): JsonResponse
    {
        return $this->noStore(new JsonResponse($provider === GoogleOAuthSettings::PROVIDER
            ? $this->googleClient->diagnose()
            : $this->midataClient->diagnose()));
    }

    private function settings(string $provider): OAuthProviderSettings
    {
        return $provider === GoogleOAuthSettings::PROVIDER ? $this->googleSettings : $this->midataSettings;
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

    private function respond(string $provider): JsonResponse
    {
        $settings = $this->settings($provider);
        $isGoogle = $provider === GoogleOAuthSettings::PROVIDER;
        $knownIssuers = $settings->knownIssuers();

        $bund = $isGoogle ? [] : ['bund_organisation_id' => $this->bundOrganisation->organisation()?->getId()];

        return $this->noStore(new JsonResponse($bund + $settings->effective()->toPublicArray() + [
            'provider' => $settings->provider(),
            'uses_issuer' => $settings->usesIssuer(),
            'configured' => $isGoogle ? $this->googleClient->isConfigured() : $this->midataClient->isConfigured(),
            'effective_redirect_uri' => $isGoogle ? $this->googleClient->getRedirectUri() : $this->midataClient->redirectUri(),
            'known_issuers' => array_map(
                static fn (string $url, string $label): array => ['url' => $url, 'label' => $label],
                array_keys($knownIssuers),
                array_values($knownIssuers),
            ),
        ]));
    }

    private function noStore(JsonResponse $response): JsonResponse
    {
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }
}
