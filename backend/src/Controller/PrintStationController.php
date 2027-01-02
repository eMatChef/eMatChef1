<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\DepartmentPrintQueueJob;
use App\Entity\DepartmentPrintStation;
use App\Entity\User;
use App\Service\Display\DisplayRateLimiter;
use App\Service\Print\PrintStationService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/print-stations', name: 'api_print_stations_')]
#[IsGranted('ROLE_USER')]
final class PrintStationController extends AbstractController
{
    private const CODE_FAIL_MAX = 10;
    private const CODE_FAIL_WINDOW = 900;

    public function __construct(
        private readonly PrintStationService $stations,
        private readonly DisplayRateLimiter $rateLimiter,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    #[Route('/pairing/{token}', name: 'pairing_show', methods: ['GET'])]
    public function showPairing(string $token): JsonResponse
    {
        if ($this->codeLimited($token)) {
            return new JsonResponse(['error' => 'Zu viele Versuche. Bitte später erneut.'], 429);
        }
        $pairing = $this->stations->findOpenByToken($token);
        if ($pairing === null) {
            $this->codeFailed($token);

            return new JsonResponse(['error' => 'Kopplungsanfrage abgelaufen oder bereits verwendet'], 410);
        }

        return new JsonResponse([
            'user_code' => $pairing->getUserCode(),
            'expires_at' => $pairing->getExpiresAt()->format('c'),
            'departments' => array_map(
                static fn ($d) => ['id' => $d->getId(), 'name' => $d->getName()],
                $this->stations->manageableDepartments($this->user()),
            ),
        ]);
    }

    #[Route('/pairing/{token}/approve', name: 'pairing_approve', methods: ['POST'])]
    public function approve(string $token, Request $request): JsonResponse
    {
        if ($this->codeLimited($token)) {
            return new JsonResponse(['error' => 'Zu viele Versuche. Bitte später erneut.'], 429);
        }
        $data = json_decode($request->getContent(), true);
        $departmentId = \is_array($data) ? (string) ($data['department_id'] ?? '') : '';
        $name = \is_array($data) ? (string) ($data['name'] ?? '') : '';

        $result = $this->stations->approve($token, $this->user(), $departmentId, $name);
        if ($result === PrintStationService::APPROVE_GONE) {
            $this->codeFailed($token);
        }

        return match ($result) {
            PrintStationService::APPROVE_OK => new JsonResponse(['status' => 'approved']),
            PrintStationService::APPROVE_FORBIDDEN => new JsonResponse(['error' => 'Keine Berechtigung für dieses Department'], 403),
            default => new JsonResponse(['error' => 'Kopplungsanfrage abgelaufen oder bereits verwendet'], 410),
        };
    }

    #[Route('/departments/{departmentId}', name: 'list', methods: ['GET'])]
    public function list(string $departmentId): JsonResponse
    {
        if (!$this->stations->canManage($this->user(), $departmentId)) {
            return new JsonResponse(['error' => 'Keine Berechtigung'], 403);
        }

        $rows = array_map(function (DepartmentPrintStation $s): array {
            return [
                'id' => $s->getId(),
                'name' => $s->getName(),
                'created_at' => $s->getCreatedAt()->format('c'),
                'last_seen_at' => $s->getLastSeenAt()?->format('c'),
                'online' => $this->stations->isOnline($s->getLastSeenAt()),
                'printers' => $this->stations->printersForStation($s),
            ];
        }, $this->stations->activeStations($departmentId));

        return new JsonResponse([
            'stations' => $rows,
            'has_online' => $this->stations->hasOnlineStation($departmentId),
        ]);
    }

    #[Route('/departments/{departmentId}/{stationId}', name: 'revoke', methods: ['DELETE'])]
    public function revoke(string $departmentId, string $stationId): JsonResponse
    {
        if (!$this->stations->canManage($this->user(), $departmentId)) {
            return new JsonResponse(['error' => 'Keine Berechtigung'], 403);
        }
        $station = $this->entityManager->find(DepartmentPrintStation::class, $stationId);
        if (!$station instanceof DepartmentPrintStation || $station->getDepartmentId() !== $departmentId) {
            return new JsonResponse(['error' => 'Nicht gefunden'], 404);
        }
        $station->revoke();
        $this->entityManager->flush();

        return new JsonResponse(['ok' => true]);
    }

    #[Route('/departments/{departmentId}/jobs', name: 'jobs', methods: ['GET'])]
    public function jobs(string $departmentId): JsonResponse
    {
        if (!$this->stations->canManage($this->user(), $departmentId)) {
            return new JsonResponse(['error' => 'Keine Berechtigung'], 403);
        }
        $jobs = $this->entityManager->getRepository(DepartmentPrintQueueJob::class)->findBy(
            ['departmentId' => $departmentId],
            ['createdAt' => 'DESC'],
            30,
        );

        return new JsonResponse(['jobs' => array_map(static fn (DepartmentPrintQueueJob $j): array => [
            'id' => $j->getId(),
            'title' => $j->getTitle(),
            'status' => $j->getStatus(),
            'item_count' => $j->getItemCount(),
            'created_at' => $j->getCreatedAt()->format('c'),
            'completed_at' => $j->getCompletedAt()?->format('c'),
            'result_message' => $j->getResultMessage(),
        ], $jobs)]);
    }

    private function user(): User
    {
        $user = $this->getUser();

        return $user instanceof User ? $user : throw new \LogicException('User erwartet');
    }

    private function codeLimited(string $token): bool
    {
        return $this->rateLimiter->isLimited('ps_pair_code', 'user:' . $this->user()->getId(), self::CODE_FAIL_MAX);
    }

    private function codeFailed(string $token): void
    {
        $this->rateLimiter->hit('ps_pair_code', 'user:' . $this->user()->getId(), self::CODE_FAIL_WINDOW);
    }
}
