<?php

declare(strict_types=1);

namespace App\Service\Print;

use App\Entity\Department;
use App\Entity\DepartmentPrintPreset;
use App\Entity\DepartmentPrintQueueJob;
use App\Entity\DepartmentPrintStation;
use App\Entity\DisplayPairingRequest;
use App\Entity\PrintStationPrinter;
use App\Entity\User;
use App\Service\Display\DisplayRateLimiter;
use App\Service\PrintCatalog\PrintCatalogService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;

/**
 * Druckprogramm (#584): Kopplung an ein Department, freigegebene Systemdrucker, Warteschlange.
 */
class PrintStationService
{
    public const AUTH_SCHEME = 'PrintStation';
    public const PAIRING_TTL_SECONDS = 300;
    public const POLL_INTERVAL_SECONDS = 2;
    public const ONLINE_WINDOW_SECONDS = 120;
    public const JOB_LEASE_SECONDS = 120;

    public const POLL_PENDING = 'pending';
    public const POLL_APPROVED = 'approved';
    public const POLL_EXPIRED = 'expired';

    public const APPROVE_OK = 'ok';
    public const APPROVE_FORBIDDEN = 'forbidden';
    public const APPROVE_GONE = 'gone';

    private const USER_CODE_LENGTH = 4;
    private const USER_CODE_CHARSET = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';

    public function __construct(
        private EntityManagerInterface $entityManager,
        private PrintCatalogService $printCatalog,
        private PrintQueueStorageService $queueStorage,
        private DisplayRateLimiter $rateLimiter,
        #[Autowire('%env(APP_FRONTEND_URL)%')] private string $appFrontendUrl,
    ) {
    }

    public static function hash(string $secret): string
    {
        return hash('sha256', $secret);
    }

    /**
     * @return array{request: DisplayPairingRequest, token: string, poll_secret: string}
     */
    public function createPairing(): array
    {
        $token = self::randomSecret();
        $pollSecret = self::randomSecret();

        $request = new DisplayPairingRequest();
        $request->setKind(DisplayPairingRequest::KIND_PRINT_STATION);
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
        return rtrim(trim($this->appFrontendUrl), '/') . '/connect-print-station/' . rawurlencode($token);
    }

    public static function isUserCode(string $token): bool
    {
        return preg_match('/^[' . self::USER_CODE_CHARSET . ']{' . self::USER_CODE_LENGTH . '}$/iD', $token) === 1;
    }

    public function findOpenByToken(string $token): ?DisplayPairingRequest
    {
        if ($token === '' || \strlen($token) > 128) {
            return null;
        }
        if (self::isUserCode($token)) {
            $matches = $this->entityManager->getRepository(DisplayPairingRequest::class)->findBy([
                'userCode' => strtoupper($token),
                'kind' => DisplayPairingRequest::KIND_PRINT_STATION,
                'status' => DisplayPairingRequest::STATUS_PENDING,
            ]);
            $open = array_values(array_filter($matches, static fn (DisplayPairingRequest $r): bool => !$r->isExpired()));

            return \count($open) === 1 ? $open[0] : null;
        }
        $request = $this->entityManager->getRepository(DisplayPairingRequest::class)->findOneBy(['tokenHash' => self::hash($token)]);
        if ($request === null || $request->getKind() !== DisplayPairingRequest::KIND_PRINT_STATION
            || $request->getStatus() !== DisplayPairingRequest::STATUS_PENDING || $request->isExpired()) {
            return null;
        }

        return $request;
    }

    /**
     * @return list<Department>
     */
    public function manageableDepartments(User $user): array
    {
        $out = [];
        foreach ($this->entityManager->getRepository(\App\Entity\Membership::class)->findBy(['userId' => $user->getId()]) as $membership) {
            if ($this->printCatalog->canManageDepartment($user, $membership->getDepartmentId())) {
                $out[] = $membership->getDepartment();
            }
        }

        return $out;
    }

    public function canManage(User $user, string $departmentId): bool
    {
        return $this->printCatalog->canManageDepartment($user, $departmentId);
    }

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
     * @return array{status: string, station?: DepartmentPrintStation, secret?: string}|null
     */
    public function poll(string $requestId, string $pollSecret): ?array
    {
        $request = $this->entityManager->getRepository(DisplayPairingRequest::class)->find($requestId);
        if (!$request instanceof DisplayPairingRequest || $request->getKind() !== DisplayPairingRequest::KIND_PRINT_STATION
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
        $station = new DepartmentPrintStation(
            (string) $request->getDepartmentId(),
            $request->getDeviceName() ?? 'Druck-PC',
            self::hash($secret),
            $request->getApprovedByUserId(),
        );
        $this->entityManager->persist($station);
        $this->entityManager->flush();

        return ['status' => self::POLL_APPROVED, 'station' => $station, 'secret' => $secret];
    }

    public function identify(Request $request): ?DepartmentPrintStation
    {
        $header = (string) $request->headers->get('Authorization', '');
        if (!str_starts_with($header, self::AUTH_SCHEME . ' ')) {
            return null;
        }
        $raw = trim(substr($header, \strlen(self::AUTH_SCHEME) + 1));
        if ($raw === '' || !str_contains($raw, '.') || \strlen($raw) > 160) {
            return null;
        }
        [$stationId, $secret] = explode('.', $raw, 2);
        $station = $stationId !== '' ? $this->entityManager->getRepository(DepartmentPrintStation::class)->find($stationId) : null;
        if (!$station instanceof DepartmentPrintStation || !$station->isActive()
            || !hash_equals($station->getCredentialHash(), self::hash($secret))) {
            return null;
        }
        $station->touch();
        $this->entityManager->flush();

        return $station;
    }

    /**
     * @param list<array{preset_id: string, os_printer_name: string, enabled?: bool}> $printers
     */
    public function syncPrinters(DepartmentPrintStation $station, array $printers): void
    {
        $departmentId = $station->getDepartmentId();
        $existing = $this->entityManager->getRepository(PrintStationPrinter::class)->findBy(['stationId' => $station->getId()]);
        foreach ($existing as $row) {
            $this->entityManager->remove($row);
        }
        foreach ($printers as $row) {
            $presetId = trim((string) ($row['preset_id'] ?? ''));
            $osName = trim((string) ($row['os_printer_name'] ?? ''));
            if ($presetId === '' || $osName === '' || \strlen($osName) > 255) {
                continue;
            }
            $preset = $this->entityManager->find(DepartmentPrintPreset::class, $presetId);
            if (!$preset instanceof DepartmentPrintPreset || $preset->getDepartmentId() !== $departmentId) {
                continue;
            }
            $link = new PrintStationPrinter($station->getId(), $presetId, $osName);
            $link->setEnabled(($row['enabled'] ?? true) !== false);
            $this->entityManager->persist($link);
        }
        $this->entityManager->flush();
    }

    /**
     * @return list<array{preset_id: string, os_printer_name: string, enabled: bool}>
     */
    public function printersForStation(DepartmentPrintStation $station): array
    {
        $rows = $this->entityManager->getRepository(PrintStationPrinter::class)->findBy(['stationId' => $station->getId()]);

        return array_map(static fn (PrintStationPrinter $p): array => [
            'preset_id' => $p->getPresetId(),
            'os_printer_name' => $p->getOsPrinterName(),
            'enabled' => $p->isEnabled(),
        ], $rows);
    }

    public function isDepartmentMember(User $user, string $departmentId): bool
    {
        return $this->entityManager->getRepository(\App\Entity\Membership::class)->findOneBy([
            'userId' => $user->getId(),
            'departmentId' => $departmentId,
        ]) !== null;
    }

    public function createQueueJob(
        User $user,
        string $departmentId,
        string $presetId,
        string $title,
        int $itemCount,
        string $pdfBytes,
    ): DepartmentPrintQueueJob {
        if (!$this->isDepartmentMember($user, $departmentId)) {
            throw new \RuntimeException('Keine Berechtigung');
        }
        $preset = $this->entityManager->find(DepartmentPrintPreset::class, $presetId);
        if (!$preset instanceof DepartmentPrintPreset || $preset->getDepartmentId() !== $departmentId) {
            throw new \InvalidArgumentException('Unbekannter Drucker');
        }
        $job = new DepartmentPrintQueueJob(
            $departmentId,
            $presetId,
            mb_substr(trim($title), 0, 200),
            max(1, $itemCount),
            'pending',
            $user->getId(),
        );
        $this->entityManager->persist($job);
        $this->entityManager->flush();
        $relative = $this->queueStorage->store($job->getId(), $pdfBytes);
        $job->setPdfPath($relative);
        $this->entityManager->flush();

        return $job;
    }

    public function releaseExpiredClaims(): void
    {
        $now = new \DateTime();
        $jobs = $this->entityManager->getRepository(DepartmentPrintQueueJob::class)->createQueryBuilder('j')
            ->where('j.status = :claimed')
            ->andWhere('j.claimedUntil < :now')
            ->setParameter('claimed', DepartmentPrintQueueJob::STATUS_CLAIMED)
            ->setParameter('now', $now)
            ->getQuery()
            ->getResult();
        foreach ($jobs as $job) {
            if ($job instanceof DepartmentPrintQueueJob) {
                $job->releaseToPending();
            }
        }
        $this->entityManager->flush();
    }

    public function claimNextJob(DepartmentPrintStation $station): ?DepartmentPrintQueueJob
    {
        $this->releaseExpiredClaims();
        $links = array_filter(
            $this->entityManager->getRepository(PrintStationPrinter::class)->findBy(['stationId' => $station->getId()]),
            static fn (PrintStationPrinter $p): bool => $p->isEnabled(),
        );
        if ($links === []) {
            return null;
        }
        $presetMap = [];
        foreach ($links as $link) {
            $presetMap[$link->getPresetId()] = $link->getOsPrinterName();
        }
        $job = $this->entityManager->getRepository(DepartmentPrintQueueJob::class)->createQueryBuilder('j')
            ->where('j.departmentId = :dept')
            ->andWhere('j.status = :pending')
            ->andWhere('j.presetId IN (:presets)')
            ->setParameter('dept', $station->getDepartmentId())
            ->setParameter('pending', DepartmentPrintQueueJob::STATUS_PENDING)
            ->setParameter('presets', array_keys($presetMap))
            ->orderBy('j.createdAt', 'ASC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
        if (!$job instanceof DepartmentPrintQueueJob) {
            return null;
        }
        $until = new \DateTime('+' . self::JOB_LEASE_SECONDS . ' seconds');
        $job->claim($station->getId(), $presetMap[$job->getPresetId()], $until);
        $this->entityManager->flush();

        return $job;
    }

    public function completeJob(DepartmentPrintStation $station, DepartmentPrintQueueJob $job, bool $success, ?string $message): bool
    {
        if ($job->getClaimedByStationId() !== $station->getId() || $job->getStatus() !== DepartmentPrintQueueJob::STATUS_CLAIMED) {
            return false;
        }
        $job->complete($success, $message);
        $this->entityManager->flush();

        return true;
    }

    public function isOnline(?\DateTimeInterface $lastSeen): bool
    {
        if ($lastSeen === null) {
            return false;
        }

        return $lastSeen > new \DateTime('-' . self::ONLINE_WINDOW_SECONDS . ' seconds');
    }

    public function hasOnlineStation(string $departmentId): bool
    {
        foreach ($this->activeStations($departmentId) as $station) {
            if ($this->isOnline($station->getLastSeenAt())) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<DepartmentPrintStation>
     */
    public function activeStations(string $departmentId): array
    {
        return array_values(array_filter(
            $this->entityManager->getRepository(DepartmentPrintStation::class)->findBy(['departmentId' => $departmentId]),
            static fn (DepartmentPrintStation $s): bool => $s->isActive(),
        ));
    }

    private static function randomSecret(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }

    private static function normalizeName(string $name): string
    {
        $name = trim(preg_replace('/\s+/u', ' ', $name) ?? '');
        if ($name === '') {
            return 'Druck-PC';
        }

        return mb_substr($name, 0, 120);
    }

    private function generateUserCode(): string
    {
        $chars = self::USER_CODE_CHARSET;
        $max = \strlen($chars) - 1;
        $out = '';
        for ($i = 0; $i < self::USER_CODE_LENGTH; ++$i) {
            $out .= $chars[random_int(0, $max)];
        }

        return $out;
    }
}