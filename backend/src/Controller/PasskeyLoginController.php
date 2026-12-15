<?php

declare(strict_types=1);

namespace App\Controller;

use App\Enum\AuthMethod;
use App\Security\UserChecker;
use App\Service\Auth\CurrentAuthSession;
use App\Service\Auth\PasskeyService;
use App\Service\Auth\UserSessionManager;
use Doctrine\ORM\EntityManagerInterface;
use Lexik\Bundle\JWTAuthenticationBundle\Security\Http\Authentication\AuthenticationSuccessHandler;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Anmeldung nur mit Passkey (ohne Passwort). Ein Passkey mit Fingerabdruck/PIN gilt als starke Anmeldung:
 * die Sitzung ist damit MFA-verifiziert, ein zusätzlicher Code wird nicht verlangt.
 */
#[Route('/api/auth/passkey', name: 'api_auth_passkey_')]
final class PasskeyLoginController extends AbstractController
{
    public function __construct(
        private readonly PasskeyService $passkeys,
        private readonly UserSessionManager $sessionManager,
        private readonly CurrentAuthSession $currentSession,
        private readonly EntityManagerInterface $entityManager,
        #[Autowire(service: 'lexik_jwt_authentication.handler.authentication_success')]
        private readonly AuthenticationSuccessHandler $authenticationSuccessHandler,
    ) {
    }

    #[Route('/options', name: 'options', methods: ['POST'])]
    public function options(): Response
    {
        return $this->noStore(new JsonResponse(['options' => $this->passkeys->startLogin()]));
    }

    /** Body: {"credential": {...}} */
    #[Route('/login', name: 'login', methods: ['POST'])]
    public function login(Request $request): Response
    {
        $data = json_decode($request->getContent(), true);
        $credential = \is_array($data) && \is_array($data['credential'] ?? null) ? $data['credential'] : [];

        $user = $credential === [] ? null : $this->passkeys->authenticate($credential);
        if ($user === null) {
            return $this->noStore(new JsonResponse(['error' => 'Der Passkey wurde nicht erkannt.', 'code' => 'invalid_passkey'], 401));
        }
        if ($user->getState() !== UserChecker::ACTIVE_STATE) {
            return $this->noStore(new JsonResponse(['error' => 'Dieses Konto ist nicht aktiv.', 'code' => 'inactive'], 403));
        }

        $session = $this->sessionManager->startSession($user, AuthMethod::PASSKEY, 'passkey');
        $session->markMfaVerified('passkey');
        $this->entityManager->flush();
        $this->currentSession->setIssued($session);

        return $this->noStore($this->authenticationSuccessHandler->handleAuthenticationSuccess($user));
    }

    private function noStore(Response $response): Response
    {
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }
}
