<?php

declare(strict_types=1);

namespace App\Service\Devices;

use App\Entity\Department;
use App\Entity\DisplayPairingRequest;
use App\Entity\Membership;
use App\Entity\User;
use App\Entity\WarehouseDevice;
use App\Entity\WarehouseDevicePin;
use App\Security\Permission\DepartmentPermission;
use App\Security\Permission\DepartmentPermissionMatrix;
use App\Service\Display\DisplayRateLimiter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;

/**
 * Lager-Geräte auf `devices.` (Entscheid PO, 2026-12-17): Das Gerät startet eine Kopplungsanfrage und zeigt QR + Kurzcode,
 * ein mw/dc gibt es in der App frei, danach hält das Gerät ein HttpOnly-Credential (90 Tage). Arbeiten geht nur nach
 * Entsperren mit User + persönlichem 6-stelligem PIN.
 *
 * Kopplungsanfragen teilen die Tabelle der Infoscreens (`display_pairing_request`, kind = warehouse).
 */
class WarehouseDeviceService
{
    public const COOKIE_NAME = 'EMC_WAREHOUSE_DEVICE';
    public const PAIRING_TTL_SECONDS = 300;
    public const POLL_INTERVAL_SECONDS = 2;

    public const PIN_MAX_FAILURES = 5;
    public const PIN_LOCK_SECONDS = 900;

    public const POLL_PENDING = 'pending';
    public const POLL_APPROVED = 'approved';
    public const POLL_EXPIRED = 'expired';

    public const APPROVE_OK = 'ok';
    public const APPROVE_FORBIDDEN = 'forbidden';
    public const APPROVE_GONE = 'gone';

    public const UNLOCK_OK = 'ok';
    public const UNLOCK_INVALID = 'invalid';
    public const UNLOCK_LOCKED = 'locked';

    private const USER_CODE_LENGTH = 4;
    private const USER_CODE_CHARSET = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';

    public function __construct(
        private EntityManagerInterface $entityManager,
        private DisplayRateLimiter $rateLimiter,
        #[Autowire('%env(APP_FRONTEND_URL)%')] private string $appFrontendUrl,
        #[Autowire('%env(bool:AUTH_COOKIE_SECURE)%')] private bool $cookieSecure,
    ) {
    }

    /**
     * @return array{request: DisplayPairingRequest, token: string, poll_secret: string}
     */
    public function createPairing(): array
    {
        $token = self::randomSecret();
        $pollSecret = self::randomSecret();

        $request = new DisplayPairingRequest();
        $request->setKind(DisplayPairingRequest::KIND_WAREHOUSE);
        $request->setTokenHash(self::hash($token));
        $request->setPollSecretHash(self::hash($pollSecret));
        $request->setUserCode($this->generateUserCode());
        $request->setExpiresAt(new \DateTime('+' . self::PAIRING_TTL_SECONDS . ' seconds'));

        $this->entityManager->persist($request);
        $this->entityManager->flush();

        return ['request' => $request, 'token' => $token, 'poll_secret' => $pollSecret];
    }

    public function buildPairUrl(string $token): string
    {
        return rtrim(trim($this->appFrontendUrl), '/') . '/connect-device/' . rawurlencode($token);
    }

    /** Vier Zeichen sind der am Gerät angezeigte Kurzcode (Eingabe von Hand), alles andere das QR-Token. */
    public static function isUserCode(string $token): bool
    {
        return preg_match('/^[' . self::USER_CODE_CHARSET . ']{' . self::USER_CODE_LENGTH . '}$/iD', $token) === 1;
    }

    /** Offene Anfrage zum QR-Token oder zum Kurzcode; ein mehrfach offener Kurzcode gilt als nicht gefunden. */
    public function findOpenByToken(string $token): ?DisplayPairingRequest
    {
        if ($token === '' || \strlen($token) > 128) {
            return null;
        }
        if (self::isUserCode($token)) {
            $matches = $this->entityManager->getRepository(DisplayPairingRequest::class)->findBy([
                'userCode' => strtoupper($token),
                'kind' => DisplayPairingRequest::KIND_WAREHOUSE,
                'status' => DisplayPairingRequest::STATUS_PENDING,
            ]);
            $open = array_values(array_filter($matches, static fn (DisplayPairingRequest $r): bool => !$r->isExpired()));

            return \count($open) === 1 ? $open[0] : null;
        }
        $request = $this->entityManager->getRepository(DisplayPairingRequest::class)->findOneBy(['tokenHash' => self::hash($token)]);
        if ($request === null || $request->getKind() !== DisplayPairingRequest::KIND_WAREHOUSE
            || $request->getStatus() !== DisplayPairingRequest::STATUS_PENDING || $request->isExpired()) {
            return null;
        }

        return $request;
    }

    /**
     * Departments, für die der User Lager-Geräte koppeln darf.
     *
     * @return list<Department>
     */
    public function manageableDepartments(User $user): array
    {
        $out = [];
        foreach ($this->entityManager->getRepository(Membership::class)->findBy(['userId' => $user->getId()]) as $membership) {
            if (DepartmentPermissionMatrix::allows(strtolower($membership->getRole()), DepartmentPermission::WAREHOUSE_DEVICES_MANAGE)) {
                $out[] = $membership->getDepartment();
            }
        }

        return $out;
    }

    public function canManage(User $user, string $departmentId): bool
    {
        return $this->hasPermission($user->getId(), $departmentId, DepartmentPermission::WAREHOUSE_DEVICES_MANAGE);
    }

    public function canUse(string $userId, string $departmentId): bool
    {
        return $this->hasPermission($userId, $departmentId, DepartmentPermission::WAREHOUSE_DEVICES_USE);
    }

    /** Atomar: nur ein Aufruf kann pending → approved setzen. @return self::APPROVE_* */
    public function approve(string $token, User $user, string $departmentId, string $deviceName): string
    {
        $request = $this->findOpenByToken($token);
        if ($request === null) {
            return self::APPROVE_GONE;
        }
        if (!$this->canManage($user, $departmentId)) {
            return self::APPROVE_FORBIDDEN;
        }

        $now = new \DateTime();
        $updated = $this->entityManager->createQueryBuilder()
            ->update(DisplayPairingRequest::class, 'r')
            ->set('r.status', ':approved')
            ->set('r.departmentId', ':departmentId')
            ->set('r.approvedByUserId', ':userId')
            ->set('r.approvedAt', ':now')
            ->set('r.deviceName', ':deviceName')
            ->where('r.id = :id')
            ->andWhere('r.status = :pending')
            ->andWhere('r.expiresAt > :now')
            ->setParameter('approved', DisplayPairingRequest::STATUS_APPROVED)
            ->setParameter('pending', DisplayPairingRequest::STATUS_PENDING)
            ->setParameter('departmentId', $departmentId)
            ->setParameter('userId', $user->getId())
            ->setParameter('deviceName', self::normalizeName($deviceName))
            ->setParameter('now', $now)
            ->setParameter('id', $request->getId())
            ->getQuery()
            ->execute();

        return $updated === 1 ? self::APPROVE_OK : self::APPROVE_GONE;
    }

    /**
     * Abfrage durch das Gerät; bei Freigabe wird die Anfrage atomar verbraucht und das Gerät angelegt.
     *
     * @return array{status: string, device?: WarehouseDevice, secret?: string}|null null = unbekannt oder falsches Secret
     */
    public function poll(string $requestId, string $pollSecret): ?array
    {
        $request = $this->entityManager->getRepository(DisplayPairingRequest::class)->find($requestId);
        if (!$request instanceof DisplayPairingRequest || $request->getKind() !== DisplayPairingRequest::KIND_WAREHOUSE
            || !hash_equals($request->getPollSecretHash(), self::hash($pollSecret))) {
            return null;
        }
        $this->entityManager->refresh($request);

        if ($request->getStatus() === DisplayPairingRequest::STATUS_CONSUMED || $request->isExpired()) {
            return ['status' => self::POLL_EXPIRED];
        }
        if ($request->getStatus() === DisplayPairingRequest::STATUS_PENDING) {
            return ['status' => self::POLL_PENDING];
        }

        $consumed = $this->entityManager->createQueryBuilder()
            ->update(DisplayPairingRequest::class, 'r')
            ->set('r.status', ':consumed')
            ->set('r.consumedAt', ':now')
            ->where('r.id = :id')
            ->andWhere('r.status = :approved')
            ->setParameter('consumed', DisplayPairingRequest::STATUS_CONSUMED)
            ->setParameter('approved', DisplayPairingRequest::STATUS_APPROVED)
            ->setParameter('now', new \DateTime())
            ->setParameter('id', $request->getId())
            ->getQuery()
            ->execute();
        if ($consumed !== 1) {
            return ['status' => self::POLL_EXPIRED];
        }

        $secret = self::randomSecret();
        $device = new WarehouseDevice(
            (string) $request->getDepartmentId(),
            $request->getDeviceName() ?? 'Lager-Gerät',
            self::hash($secret),
            $request->getApprovedByUserId(),
        );
        $this->entityManager->persist($device);
        $this->entityManager->flush();

        return ['status' => self::POLL_APPROVED, 'device' => $device, 'secret' => $secret];
    }

    public function buildCookie(WarehouseDevice $device, string $secret): Cookie
    {
        return Cookie::create(self::COOKIE_NAME)
            ->withValue($device->getId() . '.' . $secret)
            ->withExpires($device->getExpiresAt())
            ->withPath('/api')
            ->withSecure($this->cookieSecure)
            ->withHttpOnly(true)
            ->withSameSite(Cookie::SAMESITE_STRICT);
    }

    /** Gültiges, nicht widerrufenes Gerät zum Cookie des Requests, sonst null. */
    public function identify(Request $request): ?WarehouseDevice
    {
        $raw = (string) $request->cookies->get(self::COOKIE_NAME, '');
        if ($raw === '' || !str_contains($raw, '.') || \strlen($raw) > 160) {
            return null;
        }
        [$deviceId, $secret] = explode('.', $raw, 2);
        $device = $deviceId !== '' ? $this->entityManager->getRepository(WarehouseDevice::class)->find($deviceId) : null;
        if (!$device instanceof WarehouseDevice || !$device->isActive() || !hash_equals($device->getCredentialHash(), self::hash($secret))) {
            return null;
        }

        return $device;
    }

    /**
     * Wer sich auf dem Gerät entsperren kann: Lagerrolle im Department und PIN für dieses Gerät gesetzt (User ohne PIN erscheinen nicht).
     *
     * @return list<array{id: string, name: string}>
     */
    public function unlockCandidates(WarehouseDevice $device): array
    {
        $out = [];
        foreach ($this->entityManager->getRepository(WarehouseDevicePin::class)->findBy(['device' => $device]) as $pin) {
            $user = $pin->getUser();
            if (!$this->canUse($user->getId(), $device->getDepartmentId())) {
                continue;
            }
            $out[] = ['id' => $user->getId(), 'name' => $user->getProfile()?->getDisplayName() ?? $user->getId()];
        }
        usort($out, static fn (array $a, array $b): int => strcasecmp($a['name'], $b['name']));

        return $out;
    }

    /**
     * Prüft User + PIN auf dem Gerät. Sperre nach 5 Fehlversuchen für 15 Minuten, je User und je Gerät.
     *
     * @return array{result: string, user?: User}
     */
    public function unlock(WarehouseDevice $device, string $userId, string $pin): array
    {
        if ($this->rateLimiter->isLimited('wh_pin_user', $userId, self::PIN_MAX_FAILURES)
            || $this->rateLimiter->isLimited('wh_pin_device', $device->getId(), self::PIN_MAX_FAILURES)) {
            return ['result' => self::UNLOCK_LOCKED];
        }

        $user = $this->entityManager->getRepository(User::class)->find($userId);
        $hash = $user instanceof User ? $this->findPin($device, $user->getId())?->getPinHash() : null;
        $ok = $user instanceof User
            && $hash !== null
            && self::isValidPinFormat($pin)
            && password_verify($pin, $hash)
            && $this->canUse($user->getId(), $device->getDepartmentId());

        if (!$ok) {
            $this->rateLimiter->hit('wh_pin_user', $userId, self::PIN_LOCK_SECONDS);
            $this->rateLimiter->hit('wh_pin_device', $device->getId(), self::PIN_LOCK_SECONDS);

            return ['result' => self::UNLOCK_INVALID];
        }

        $device->recordUnlock($user->getId());
        $this->entityManager->flush();

        return ['result' => self::UNLOCK_OK, 'user' => $user];
    }

    /** Aktives Gerät dieses Departments, sonst null. */
    public function findActive(string $departmentId, string $deviceId): ?WarehouseDevice
    {
        $device = $this->entityManager->getRepository(WarehouseDevice::class)->find($deviceId);

        return $device instanceof WarehouseDevice && $device->getDepartmentId() === $departmentId && $device->isActive() ? $device : null;
    }

    public function setPin(WarehouseDevice $device, User $user, string $pin): void
    {
        if (!self::isValidPinFormat($pin)) {
            throw new \InvalidArgumentException('Der PIN muss aus genau 6 Ziffern bestehen.');
        }
        $hash = password_hash($pin, PASSWORD_DEFAULT);
        $existing = $this->findPin($device, $user->getId());
        if ($existing !== null) {
            $existing->setPinHash($hash);
        } else {
            $this->entityManager->persist(new WarehouseDevicePin($device, $user, $hash));
        }
        $this->entityManager->flush();
    }

    public function removePin(WarehouseDevice $device, string $userId): void
    {
        $pin = $this->findPin($device, $userId);
        if ($pin !== null) {
            $this->entityManager->remove($pin);
            $this->entityManager->flush();
        }
    }

    private function findPin(WarehouseDevice $device, string $userId): ?WarehouseDevicePin
    {
        return $this->entityManager->getRepository(WarehouseDevicePin::class)->findOneBy(['device' => $device, 'user' => $userId]);
    }

    /** @return list<WarehouseDevice> */
    public function listForDepartment(string $departmentId): array
    {
        return $this->entityManager->getRepository(WarehouseDevice::class)->findBy(
            ['departmentId' => $departmentId, 'revokedAt' => null],
            ['createdAt' => 'DESC'],
        );
    }

    public function revoke(WarehouseDevice $device): void
    {
        $device->revoke();
        $this->entityManager->flush();
    }

    /** Entkoppelte oder abgelaufene Geräte nach 90 Tagen löschen (gleiche Frist wie die Zugriffsliste). */
    public function purgeExpired(): int
    {
        $cutoff = new \DateTime('-90 days');

        return (int) $this->entityManager->createQueryBuilder()
            ->delete(WarehouseDevice::class, 'd')
            ->where('d.revokedAt < :cutoff OR d.expiresAt < :cutoff')
            ->setParameter('cutoff', $cutoff)
            ->getQuery()
            ->execute();
    }

    public static function isValidPinFormat(string $pin): bool
    {
        return preg_match('/^\d{6}$/', $pin) === 1;
    }

    private function hasPermission(string $userId, string $departmentId, string $permission): bool
    {
        $membership = $this->entityManager->getRepository(Membership::class)->findOneBy(['userId' => $userId, 'departmentId' => $departmentId]);

        return $membership !== null && DepartmentPermissionMatrix::allows(strtolower($membership->getRole()), $permission);
    }

    private static function normalizeName(string $name): string
    {
        $name = trim($name);

        return $name !== '' ? mb_substr($name, 0, 120) : 'Lager-Gerät';
    }

    private function generateUserCode(): string
    {
        $max = \strlen(self::USER_CODE_CHARSET) - 1;
        $out = '';
        for ($i = 0; $i < self::USER_CODE_LENGTH; $i++) {
            $out .= self::USER_CODE_CHARSET[random_int(0, $max)];
        }

        return $out;
    }

    private static function randomSecret(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }

    private static function hash(string $secret): string
    {
        return hash('sha256', $secret);
    }
}
