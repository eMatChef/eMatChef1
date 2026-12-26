<?php

declare(strict_types=1);

namespace App\Controller\Public;

use App\Entity\Department;
use App\Service\Devices\WarehouseDeviceService;
use App\Service\Display\DisplayRateLimiter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Lager-Gerät ohne User-Login: Kopplung anstossen und abholen, Gerätezustand und Entsperr-Auswahl lesen.
 * Das Geräte-Credential geht nur als HttpOnly-Cookie ans Gerät, nie im JSON.
 */
#[Route('/api/public/warehouse-device', name: 'api_public_warehouse_device_')]
final class PublicWarehouseDeviceController extends AbstractController
{
    private const CREATE_MAX = 10;
    private const CREATE_WINDOW = 600;
    private const POLL_FAIL_MAX = 20;
    private const POLL_FAIL_WINDOW = 900;

    public function __construct(
        private readonly WarehouseDeviceService $devices,
        private readonly DisplayRateLimiter $rateLimiter,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    /** Zustand dieses Geräts: gekoppelt (mit Department und Entsperr-Auswahl) oder nicht. */
    #[Route('', name: 'show', methods: ['GET'])]
    public function show(Request $request): JsonResponse
    {
        $device = $this->devices->identify($request);
        if ($device === null) {
            return $this->noStore(new JsonResponse(['paired' => false]));
        }
        $device->touch();
        $this->entityManager->flush();
        $department = $this->entityManager->getRepository(Department::class)->find($device->getDepartmentId());

        return $this->noStore(new JsonResponse([
            'paired' => true,
            'device' => ['id' => $device->getId(), 'name' => $device->getName()],
            'department' => ['id' => $device->getDepartmentId(), 'name' => $department?->getName()],
            'users' => $this->devices->unlockCandidates($device),
        ]));
    }

    #[Route('/pairing', name: 'pairing_create', methods: ['POST'])]
    public function createPairing(Request $request): JsonResponse
    {
        $ip = $request->getClientIp() ?? 'unknown';
        if ($this->rateLimiter->isLimited('wh_pair_create', $ip, self::CREATE_MAX)) {
            return new JsonResponse(['error' => 'Zu viele Versuche. Bitte später erneut.'], 429);
        }
        $this->rateLimiter->hit('wh_pair_create', $ip, self::CREATE_WINDOW);

        $created = $this->devices->createPairing();
        $pairing = $created['request'];

        return $this->noStore(new JsonResponse([
            'request_id' => $pairing->getId(),
            'pair_url' => $this->devices->buildPairUrl($created['token']),
            'user_code' => $pairing->getUserCode(),
            'poll_secret' => $created['poll_secret'],
            'expires_at' => $pairing->getExpiresAt()->format('c'),
            'poll_interval_seconds' => WarehouseDeviceService::POLL_INTERVAL_SECONDS,
        ], 201));
    }

    /** POST statt GET: das Poll-Secret gehört nicht in URLs oder Access-Logs. */
    #[Route('/pairing/{requestId}/poll', name: 'pairing_poll', methods: ['POST'])]
    public function poll(string $requestId, Request $request): JsonResponse
    {
        $ip = $request->getClientIp() ?? 'unknown';
        if ($this->rateLimiter->isLimited('wh_pair_poll_fail', $ip, self::POLL_FAIL_MAX)) {
            return new JsonResponse(['error' => 'Zu viele Versuche. Bitte später erneut.'], 429);
        }

        $data = json_decode($request->getContent(), true);
        $secret = \is_array($data) ? (string) ($data['poll_secret'] ?? '') : '';
        $result = $secret === '' ? null : $this->devices->poll($requestId, $secret);
        if ($result === null) {
            $this->rateLimiter->hit('wh_pair_poll_fail', $ip, self::POLL_FAIL_WINDOW);

            return new JsonResponse(['error' => 'Kopplungsanfrage nicht gefunden'], 404);
        }
        if ($result['status'] !== WarehouseDeviceService::POLL_APPROVED) {
            return $this->noStore(new JsonResponse(['status' => $result['status']]));
        }

        $response = new JsonResponse(['status' => WarehouseDeviceService::POLL_APPROVED, 'device_name' => $result['device']->getName()]);
        $response->headers->setCookie($this->devices->buildCookie($result['device'], $result['secret']));

        return $this->noStore($response);
    }

    private function noStore(JsonResponse $response): JsonResponse
    {
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }
}
