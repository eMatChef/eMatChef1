<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Service\Print\PrintStationService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/departments/{departmentId}/print-queue', name: 'api_department_print_queue_')]
#[IsGranted('ROLE_USER')]
final class DepartmentPrintQueueController extends AbstractController
{
    public function __construct(private readonly PrintStationService $stations)
    {
    }

    /**
     * Body: preset_id, title, item_count, pdf_base64 (Data-URL oder reines Base64).
     */
    #[Route('', name: 'create', methods: ['POST'])]
    public function create(string $departmentId, Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);
        if (!\is_array($data)) {
            return new JsonResponse(['error' => 'Ungültiger JSON-Body'], 400);
        }
        $presetId = trim((string) ($data['preset_id'] ?? ''));
        $title = trim((string) ($data['title'] ?? 'Druckauftrag'));
        $itemCount = (int) ($data['item_count'] ?? 1);
        $raw = (string) ($data['pdf_base64'] ?? '');
        if ($presetId === '' || $raw === '') {
            return new JsonResponse(['error' => 'preset_id und pdf_base64 sind erforderlich'], 400);
        }
        if (str_contains($raw, ',')) {
            $raw = substr($raw, strrpos($raw, ',') + 1);
        }
        $pdfBytes = base64_decode($raw, true);
        if (!\is_string($pdfBytes) || $pdfBytes === '') {
            return new JsonResponse(['error' => 'Ungültiges PDF'], 400);
        }
        if (\strlen($pdfBytes) > 12 * 1024 * 1024) {
            return new JsonResponse(['error' => 'PDF zu gross'], 413);
        }

        try {
            $job = $this->stations->createQueueJob($this->user(), $departmentId, $presetId, $title, $itemCount, $pdfBytes);
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 400);
        } catch (AccessDeniedException) {
            return new JsonResponse(['error' => 'Keine Berechtigung'], 403);
        }

        return new JsonResponse([
            'id' => $job->getId(),
            'status' => $job->getStatus(),
            'title' => $job->getTitle(),
        ], 201);
    }

    #[Route('/status', name: 'status', methods: ['GET'])]
    public function status(string $departmentId): JsonResponse
    {
        $user = $this->user();
        if (!$this->stations->isDepartmentMember($user, $departmentId)) {
            return new JsonResponse(['preset_ids' => []]);
        }

        return new JsonResponse(['preset_ids' => $this->stations->onlinePresetIds($departmentId)]);
    }

    private function user(): User
    {
        $user = $this->getUser();

        return $user instanceof User ? $user : throw new \LogicException('User erwartet');
    }
}
