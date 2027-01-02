<?php

declare(strict_types=1);

namespace App\Controller\Public;

use App\Entity\Department;
use App\Entity\DepartmentPrintQueueJob;
use App\Service\Display\DisplayRateLimiter;
use App\Service\Print\PrintQueueStorageService;
use App\Service\Print\PrintStationService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Öffentliche Endpunkte des Druckprogramms: Kopplung und Job-Abruf mit Station-Credential. */
#[Route('/api/public/print-station', name: 'api_public_print_station_')]
final class PublicPrintStationController extends AbstractController
{
    private const CREATE_MAX = 10;
    private const CREATE_WINDOW = 600;
    private const POLL_FAIL_MAX = 20;
    private const POLL_FAIL_WINDOW = 900;

    public function __construct(
        private readonly PrintStationService $stations,
        private readonly PrintQueueStorageService $queueStorage,
        private readonly DisplayRateLimiter $rateLimiter,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    #[Route('', name: 'show', methods: ['GET'])]
    public function show(Request $request): JsonResponse
    {
        $station = $this->stations->identify($request);
        if ($station === null) {
            return $this->noStore(new JsonResponse(['paired' => false]));
        }
        $department = $this->entityManager->getRepository(Department::class)->find($station->getDepartmentId());

        return $this->noStore(new JsonResponse([
            'paired' => true,
            'station' => ['id' => $station->getId(), 'name' => $station->getName()],
            'department' => ['id' => $station->getDepartmentId(), 'name' => $department?->getName()],
            'printers' => $this->stations->printersForStation($station),
            'presets' => $this->stations->presetsForStation($station),
        ]));
    }

    #[Route('/pairing', name: 'pairing_create', methods: ['POST'])]
    public function createPairing(Request $request): JsonResponse
    {
        $ip = $request->getClientIp() ?? 'unknown';
        if ($this->rateLimiter->isLimited('ps_pair_create', $ip, self::CREATE_MAX)) {
            return new JsonResponse(['error' => 'Zu viele Versuche. Bitte später erneut.'], 429);
        }
        $this->rateLimiter->hit('ps_pair_create', $ip, self::CREATE_WINDOW);

        $created = $this->stations->createPairing();
        $pairing = $created['request'];

        return $this->noStore(new JsonResponse([
            'request_id' => $pairing->getId(),
            'pair_url' => $this->stations->buildPairUrl($created['token']),
            'user_code' => $pairing->getUserCode(),
            'poll_secret' => $created['poll_secret'],
            'expires_at' => $pairing->getExpiresAt()->format('c'),
            'poll_interval_seconds' => PrintStationService::POLL_INTERVAL_SECONDS,
        ], 201));
    }

    #[Route('/pairing/{requestId}/poll', name: 'pairing_poll', methods: ['POST'])]
    public function poll(string $requestId, Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);
        $secret = \is_array($data) ? (string) ($data['poll_secret'] ?? '') : '';
        $ip = $request->getClientIp() ?? 'unknown';

        $result = $this->stations->poll($requestId, $secret);
        if ($result === null) {
            if ($secret !== '') {
                $this->rateLimiter->hit('ps_pair_poll_fail', $ip . ':' . $requestId, self::POLL_FAIL_WINDOW);
            }
            if ($this->rateLimiter->isLimited('ps_pair_poll_fail', $ip . ':' . $requestId, self::POLL_FAIL_MAX)) {
                return new JsonResponse(['error' => 'Zu viele Versuche.'], 429);
            }

            return new JsonResponse(['error' => 'Unbekannte Anfrage'], 404);
        }

        if ($result['status'] === PrintStationService::POLL_APPROVED) {
            /** @var \App\Entity\DepartmentPrintStation $station */
            $station = $result['station'];

            return $this->noStore(new JsonResponse([
                'status' => 'approved',
                'auth' => PrintStationService::AUTH_SCHEME . ' ' . $station->getId() . '.' . $result['secret'],
                'station' => ['id' => $station->getId(), 'name' => $station->getName()],
                'department_id' => $station->getDepartmentId(),
            ]));
        }

        return $this->noStore(new JsonResponse(['status' => $result['status']]));
    }

    /** Body: {"printers": [{"preset_id":"...","os_printer_name":"...","enabled":true}]} */
    #[Route('/printers', name: 'printers_sync', methods: ['PUT'])]
    public function syncPrinters(Request $request): JsonResponse
    {
        $station = $this->stations->identify($request);
        if ($station === null) {
            return new JsonResponse(['error' => 'Nicht gekoppelt'], 401);
        }
        $data = json_decode($request->getContent(), true);
        $printers = \is_array($data) && isset($data['printers']) && \is_array($data['printers']) ? $data['printers'] : [];
        $this->stations->syncPrinters($station, $printers);

        return new JsonResponse(['ok' => true]);
    }

    #[Route('/jobs/claim', name: 'jobs_claim', methods: ['POST'])]
    public function claimJob(Request $request): JsonResponse
    {
        $station = $this->stations->identify($request);
        if ($station === null) {
            return new JsonResponse(['error' => 'Nicht gekoppelt'], 401);
        }
        $job = $this->stations->claimNextJob($station);
        if (!$job instanceof DepartmentPrintQueueJob) {
            return new JsonResponse(['job' => null]);
        }

        return $this->noStore(new JsonResponse([
            'job' => [
                'id' => $job->getId(),
                'title' => $job->getTitle(),
                'item_count' => $job->getItemCount(),
                'preset_id' => $job->getPresetId(),
                'os_printer_name' => $job->getOsPrinterName(),
                'pdf_url' => '/api/public/print-station/jobs/' . rawurlencode($job->getId()) . '/pdf',
            ],
        ]));
    }

    #[Route('/jobs/{jobId}/pdf', name: 'jobs_pdf', methods: ['GET'])]
    public function jobPdf(string $jobId, Request $request): Response
    {
        $station = $this->stations->identify($request);
        if ($station === null) {
            return new JsonResponse(['error' => 'Nicht gekoppelt'], 401);
        }
        $job = $this->entityManager->find(DepartmentPrintQueueJob::class, $jobId);
        if (!$job instanceof DepartmentPrintQueueJob
            || $job->getDepartmentId() !== $station->getDepartmentId()
            || $job->getClaimedByStationId() !== $station->getId()) {
            return new JsonResponse(['error' => 'Nicht gefunden'], 404);
        }
        $bytes = $this->queueStorage->read($job->getPdfPath());
        if ($bytes === '') {
            return new JsonResponse(['error' => 'PDF fehlt'], 404);
        }

        return new Response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="print-' . $job->getId() . '.pdf"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    /** Body: {"success": true, "message": "optional"} */
    #[Route('/jobs/{jobId}/result', name: 'jobs_result', methods: ['POST'])]
    public function jobResult(string $jobId, Request $request): JsonResponse
    {
        $station = $this->stations->identify($request);
        if ($station === null) {
            return new JsonResponse(['error' => 'Nicht gekoppelt'], 401);
        }
        $job = $this->entityManager->find(DepartmentPrintQueueJob::class, $jobId);
        if (!$job instanceof DepartmentPrintQueueJob) {
            return new JsonResponse(['error' => 'Nicht gefunden'], 404);
        }
        $data = json_decode($request->getContent(), true);
        $success = \is_array($data) && ($data['success'] ?? false) === true;
        $message = \is_array($data) ? (string) ($data['message'] ?? '') : '';
        if (!$this->stations->completeJob($station, $job, $success, $message)) {
            return new JsonResponse(['error' => 'Job nicht aktiv'], 409);
        }

        return new JsonResponse(['ok' => true]);
    }

    private function noStore(JsonResponse $response): JsonResponse
    {
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
