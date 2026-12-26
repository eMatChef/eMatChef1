<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Entity\WarehouseDevice;
use App\Service\Devices\WarehouseDeviceService;
use App\Service\Display\DisplayRateLimiter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * App-Seite der Lager-Geräte: Kopplung freigeben (mw/dc), Geräte des Departments auflisten und widerrufen,
 * PIN je Gerät setzen oder zurücksetzen.
 */
#[Route('/api/warehouse-devices', name: 'api_warehouse_devices_')]
#[IsGranted('ROLE_USER')]
final class WarehouseDeviceController extends AbstractController
{
    /** Kurzcodes sind erratbar: Fehlversuche je User begrenzen. */
    private const CODE_FAIL_MAX = 10;
    private const CODE_FAIL_WINDOW = 900;

    public function __construct(
        private readonly WarehouseDeviceService $devices,
        private readonly DisplayRateLimiter $rateLimiter,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    /** Offene Kopplungsanfrage zum QR-Token plus die Departments, für die der User freigeben darf. */
    #[Route('/pairing/{token}', name: 'pairing_show', methods: ['GET'])]
    public function showPairing(string $token): JsonResponse
    {
        if ($this->codeLimited($token)) {
            return new JsonResponse(['error' => 'Zu viele Versuche. Bitte später erneut.'], 429);
        }
        $pairing = $this->devices->findOpenByToken($token);
        if ($pairing === null) {
            $this->codeFailed($token);

            return new JsonResponse(['error' => 'Kopplungsanfrage abgelaufen oder bereits verwendet'], 410);
        }

        return new JsonResponse([
            'user_code' => $pairing->getUserCode(),
            'expires_at' => $pairing->getExpiresAt()->format('c'),
            'departments' => array_map(
                static fn ($d) => ['id' => $d->getId(), 'name' => $d->getName()],
                $this->devices->manageableDepartments($this->user()),
            ),
        ]);
    }

    /** Body: {"department_id": "...", "name": "Handy Clara"} */
    #[Route('/pairing/{token}/approve', name: 'pairing_approve', methods: ['POST'])]
    public function approve(string $token, Request $request): JsonResponse
    {
        if ($this->codeLimited($token)) {
            return new JsonResponse(['error' => 'Zu viele Versuche. Bitte später erneut.'], 429);
        }
        $data = json_decode($request->getContent(), true);
        $departmentId = \is_array($data) ? (string) ($data['department_id'] ?? '') : '';
        $name = \is_array($data) ? (string) ($data['name'] ?? '') : '';

        $result = $this->devices->approve($token, $this->user(), $departmentId, $name);
        if ($result === WarehouseDeviceService::APPROVE_GONE) {
            $this->codeFailed($token);
        }

        return match ($result) {
            WarehouseDeviceService::APPROVE_OK => new JsonResponse(['status' => 'approved']),
            WarehouseDeviceService::APPROVE_FORBIDDEN => new JsonResponse(['error' => 'Keine Berechtigung für dieses Department'], 403),
            default => new JsonResponse(['error' => 'Kopplungsanfrage abgelaufen oder bereits verwendet'], 410),
        };
    }

    /** Lagerrollen sehen die Geräte und ob sie dort einen PIN haben; wer einen PIN hat, sehen nur mw/dc (zum Zurücksetzen). */
    #[Route('/departments/{departmentId}', name: 'list', methods: ['GET'])]
    public function list(string $departmentId): JsonResponse
    {
        $user = $this->user();
        $canManage = $this->devices->canManage($user, $departmentId);
        if (!$canManage && !$this->devices->canUse($user->getId(), $departmentId)) {
            return new JsonResponse(['error' => 'Keine Berechtigung'], 403);
        }

        $names = $this->userNames();
        $rows = array_map(function (WarehouseDevice $d) use ($names, $canManage, $user): array {
            $withPin = $this->devices->unlockCandidates($d);

            return [
                'id' => $d->getId(),
                'name' => $d->getName(),
                'created_at' => $d->getCreatedAt()->format('c'),
                'created_by' => $names($d->getCreatedByUserId()),
                'expires_at' => $d->getExpiresAt()->format('c'),
                'last_seen_at' => $d->getLastSeenAt()?->format('c'),
                'last_unlock_at' => $d->getLastUnlockAt()?->format('c'),
                'last_unlock_by' => $names($d->getLastUnlockUserId()),
                'active' => $d->isActive(),
                'has_my_pin' => \in_array($user->getId(), array_column($withPin, 'id'), true),
                'pin_users' => $canManage ? $withPin : [],
            ];
        }, $this->devices->listForDepartment($departmentId));

        return new JsonResponse(['can_manage' => $canManage, 'devices' => $rows]);
    }

    #[Route('/departments/{departmentId}/{deviceId}', name: 'revoke', methods: ['DELETE'])]
    public function revoke(string $departmentId, string $deviceId): JsonResponse
    {
        $device = $this->entityManager->getRepository(WarehouseDevice::class)->find($deviceId);
        if (!$device instanceof WarehouseDevice || $device->getDepartmentId() !== $departmentId) {
            return new JsonResponse(['error' => 'Gerät nicht gefunden'], 404);
        }
        if (!$this->devices->canManage($this->user(), $departmentId)) {
            return new JsonResponse(['error' => 'Keine Berechtigung'], 403);
        }
        $this->devices->revoke($device);

        return new JsonResponse(null, 204);
    }

    /** Eigener PIN für dieses Gerät. Body: {"pin": "123456"} – genau 6 Ziffern. */
    #[Route('/departments/{departmentId}/{deviceId}/pin', name: 'pin_set', methods: ['PUT'])]
    public function setPin(string $departmentId, string $deviceId, Request $request): JsonResponse
    {
        if (!$this->devices->canUse($this->user()->getId(), $departmentId)) {
            return new JsonResponse(['error' => 'Keine Berechtigung'], 403);
        }
        $device = $this->devices->findActive($departmentId, $deviceId);
        if ($device === null) {
            return new JsonResponse(['error' => 'Gerät nicht gefunden'], 404);
        }
        $data = json_decode($request->getContent(), true);
        $pin = \is_array($data) ? (string) ($data['pin'] ?? '') : '';
        if (!WarehouseDeviceService::isValidPinFormat($pin)) {
            return new JsonResponse(['error' => 'Der PIN muss aus genau 6 Ziffern bestehen.'], 400);
        }
        $this->devices->setPin($device, $this->user(), $pin);

        return new JsonResponse(null, 204);
    }

    /** Eigenen PIN löschen oder, als mw/dc, den PIN einer anderen Person zurücksetzen (sie setzt danach selbst einen neuen). */
    #[Route('/departments/{departmentId}/{deviceId}/pins/{userId}', name: 'pin_delete', methods: ['DELETE'])]
    public function deletePin(string $departmentId, string $deviceId, string $userId): JsonResponse
    {
        $user = $this->user();
        $allowed = $userId === $user->getId()
            ? $this->devices->canUse($userId, $departmentId)
            : $this->devices->canManage($user, $departmentId);
        if (!$allowed) {
            return new JsonResponse(['error' => 'Keine Berechtigung'], 403);
        }
        $device = $this->devices->findActive($departmentId, $deviceId);
        if ($device === null) {
            return new JsonResponse(['error' => 'Gerät nicht gefunden'], 404);
        }
        $this->devices->removePin($device, $userId);

        return new JsonResponse(null, 204);
    }

    private function codeLimited(string $token): bool
    {
        return WarehouseDeviceService::isUserCode($token)
            && $this->rateLimiter->isLimited('wh_pair_code_fail', $this->user()->getId(), self::CODE_FAIL_MAX);
    }

    private function codeFailed(string $token): void
    {
        if (WarehouseDeviceService::isUserCode($token)) {
            $this->rateLimiter->hit('wh_pair_code_fail', $this->user()->getId(), self::CODE_FAIL_WINDOW);
        }
    }

    private function user(): User
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }

        return $user;
    }

    /** @return callable(?string): ?string */
    private function userNames(): callable
    {
        return function (?string $userId): ?string {
            if ($userId === null) {
                return null;
            }
            $user = $this->entityManager->getRepository(User::class)->find($userId);

            return $user instanceof User ? ($user->getProfile()?->getDisplayName() ?? $userId) : null;
        };
    }
}
