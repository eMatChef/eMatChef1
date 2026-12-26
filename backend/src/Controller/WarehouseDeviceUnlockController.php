<?php

declare(strict_types=1);

namespace App\Controller;

use App\Enum\AuthMethod;
use App\Service\Auth\CurrentAuthSession;
use App\Security\UserChecker;
use App\Service\Auth\UserSessionManager;
use App\Service\Devices\WarehouseDeviceService;
use Doctrine\ORM\EntityManagerInterface;
use Lexik\Bundle\JWTAuthenticationBundle\Security\Http\Authentication\AuthenticationSuccessHandler;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Entsperren auf einem gekoppelten Lager-Gerät: Geräte-Cookie + User + PIN ergeben eine normale User-Sitzung
 * (wie Passwort-Login), die an das Gerät gebunden ist. Ohne gekoppeltes Gerät gibt es keinen PIN-Login.
 */
#[Route('/api/auth/device-unlock', name: 'api_auth_device_unlock')]
final class WarehouseDeviceUnlockController extends AbstractController
{
    public function __construct(
        private readonly WarehouseDeviceService $devices,
        private readonly UserSessionManager $sessionManager,
        private readonly CurrentAuthSession $currentSession,
        private readonly EntityManagerInterface $entityManager,
        #[Autowire(service: 'lexik_jwt_authentication.handler.authentication_success')]
        private readonly AuthenticationSuccessHandler $authenticationSuccessHandler,
    ) {
    }

    /** Body: {"user_id": "...", "pin": "123456"} */
    #[Route('', name: '', methods: ['POST'])]
    public function unlock(Request $request): Response
    {
        $device = $this->devices->identify($request);
        if ($device === null) {
            return $this->noStore(new JsonResponse(['error' => 'Dieses Gerät ist nicht gekoppelt.', 'code' => 'not_paired'], 403));
        }

        $data = json_decode($request->getContent(), true);
        $userId = \is_array($data) ? trim((string) ($data['user_id'] ?? '')) : '';
        $pin = \is_array($data) ? (string) ($data['pin'] ?? '') : '';
        if ($userId === '' || \strlen($userId) > 25) {
            return $this->noStore(new JsonResponse(['error' => 'Bitte eine Person wählen.', 'code' => 'invalid'], 400));
        }

        $result = $this->devices->unlock($device, $userId, $pin);
        if ($result['result'] === WarehouseDeviceService::UNLOCK_LOCKED) {
            return $this->noStore(new JsonResponse(['error' => 'Zu viele Fehlversuche. Bitte in 15 Minuten erneut.', 'code' => 'locked'], 429));
        }
        if ($result['result'] !== WarehouseDeviceService::UNLOCK_OK) {
            return $this->noStore(new JsonResponse(['error' => 'PIN falsch.', 'code' => 'invalid_pin'], 401));
        }

        $user = $result['user'];
        if ($user->getState() !== UserChecker::ACTIVE_STATE) {
            return $this->noStore(new JsonResponse(['error' => 'Dieses Konto ist nicht aktiv.', 'code' => 'inactive'], 403));
        }

        $session = $this->sessionManager->startSession($user, AuthMethod::DEVICE_PIN, 'device_pin');
        $session->setWarehouseDeviceId($device->getId());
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
