<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Department;
use App\Entity\User;
use App\Service\Grossanlass\GrossanlassClosureService;
use App\Service\Grossanlass\GrossanlassExportService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Abschluss und Archivierung eines Grossanlasses (Prüfliste, Freigaben, Restbestand, Archiv). */
#[Route('/api/departments/{departmentId}/grossanlass/closure', name: 'api_grossanlass_closure_')]
final class GrossanlassClosureController extends AbstractController
{
    public function __construct(
        private readonly GrossanlassClosureService $closure,
        private readonly GrossanlassExportService $export,
        private readonly EntityManagerInterface $entityManager,
        private readonly \App\Service\Grossanlass\GrossanlassReportService $reports,
        private readonly \App\Service\Pdf\PdfResponseFactory $pdfResponses,
        private readonly \App\Service\Grossanlass\Report\GrossanlassReportFileService $reportFiles,
    ) {
    }

    #[Route('', name: 'status', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function status(string $departmentId): JsonResponse
    {
        return $this->handle($departmentId, fn (Department $d, User $u) => $this->closure->status($d, $u));
    }

    #[Route('/approve', name: 'approve', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function approve(string $departmentId): JsonResponse
    {
        return $this->handle($departmentId, fn (Department $d, User $u) => $this->closure->approve($d, $u));
    }

    #[Route('/approve', name: 'withdraw', methods: ['DELETE'])]
    #[IsGranted('ROLE_USER')]
    public function withdraw(string $departmentId): JsonResponse
    {
        return $this->handle($departmentId, fn (Department $d, User $u) => $this->closure->withdraw($d, $u));
    }

    #[Route('/hand-over', name: 'hand_over', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function handOver(string $departmentId): JsonResponse
    {
        return $this->handle($departmentId, fn (Department $d, User $u) => $this->closure->handOverRemainingStock($d, $u));
    }

    #[Route('/archive', name: 'archive', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function archive(string $departmentId, Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);
        $reason = is_array($data) ? (string) ($data['reason'] ?? '') : '';

        return $this->handle($departmentId, fn (Department $d, User $u) => $this->closure->archive($d, $u, $reason));
    }

    /** Export des aktuellen Stands eines Moduls als CSV (Material, Aufgaben, Beschaffung, Helfer). */
    #[Route('/export/{module}', name: 'export', requirements: ['module' => '[a-z]+'], methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function export(string $departmentId, string $module): Response
    {
        $department = $this->entityManager->getRepository(Department::class)->find($departmentId);
        $user = $this->getUser();
        if (!$department instanceof Department || !$department->isGrossanlass()) {
            return new JsonResponse(['error' => 'Kein Grossanlass-Department'], 404);
        }
        if (!$user instanceof User) {
            return new JsonResponse(['error' => 'Nicht authentifiziert'], 401);
        }
        try {
            $file = $this->export->csv($department, $user, $module);
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 400);
        } catch (\RuntimeException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 403);
        }

        return new Response($file['content'], 200, [
            'Content-Type' => 'text/csv; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="' . $file['filename'] . '"',
            'Cache-Control' => 'no-store',
        ]);
    }

    /** Abschlussbericht oder Zwischenstand als PDF, `variant` = short|full, `interim` = 0|1 (Standard: Zwischenstand, bis archiviert). */
    #[Route('/report/{variant}', name: 'report', requirements: ['variant' => 'short|full'], methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function report(string $departmentId, string $variant, Request $request): Response
    {
        $department = $this->entityManager->getRepository(Department::class)->find($departmentId);
        $user = $this->getUser();
        if (!$department instanceof Department || !$department->isGrossanlass()) {
            return new JsonResponse(['error' => 'Kein Grossanlass-Department'], 404);
        }
        if (!$user instanceof User) {
            return new JsonResponse(['error' => 'Nicht authentifiziert'], 401);
        }
        $interim = $request->query->has('interim') ? $request->query->getBoolean('interim') : null;
        try {
            $file = $this->reports->closure($department, $user, $variant, $interim, !$request->query->has('watermark') || $request->query->getBoolean('watermark'));
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 400);
        } catch (\RuntimeException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 403);
        }

        return $this->pdfResponses->create($file->binary, $file->filename);
    }

    /** Alle abgelegten Berichtsversionen (optional eines Auftrags: `?group_id=`). */
    #[Route('/reports', name: 'reports', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function reports(string $departmentId, Request $request): JsonResponse
    {
        $groupId = trim((string) $request->query->get('group_id', ''));

        return $this->handle($departmentId, fn (Department $d, User $u) => $this->reportFiles->list($d, $u, $groupId !== '' ? $groupId : null));
    }

    #[Route('/reports/{reportId}/file', name: 'report_file', requirements: ['reportId' => '[A-Za-z0-9]{10,32}'], methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function reportFile(string $departmentId, string $reportId): Response
    {
        $department = $this->entityManager->getRepository(Department::class)->find($departmentId);
        $user = $this->getUser();
        if (!$department instanceof Department || !$department->isGrossanlass() || !$user instanceof User) {
            return new JsonResponse(['error' => 'Nicht gefunden'], 404);
        }
        try {
            $row = $this->reportFiles->find($department, $user, $reportId);
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 404);
        } catch (\RuntimeException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 403);
        }
        $path = $this->reportFiles->path($row);
        if (!is_file($path)) {
            return new JsonResponse(['error' => 'Datei nicht gefunden'], 404);
        }

        return $this->pdfResponses->create((string) file_get_contents($path), $row->getOriginalFilename());
    }

    #[Route('/reports/{reportId}', name: 'report_delete', requirements: ['reportId' => '[A-Za-z0-9]{10,32}'], methods: ['DELETE'])]
    #[IsGranted('ROLE_USER')]
    public function reportDelete(string $departmentId, string $reportId): JsonResponse
    {
        return $this->handle($departmentId, function (Department $d, User $u) use ($reportId): array {
            $this->reportFiles->delete($d, $u, $reportId);

            return ['success' => true];
        });
    }

    private function handle(string $departmentId, callable $fn): JsonResponse
    {
        $department = $this->entityManager->getRepository(Department::class)->find($departmentId);
        if (!$department instanceof Department) {
            return new JsonResponse(['error' => 'Department nicht gefunden'], 404);
        }
        if (!$department->isGrossanlass()) {
            return new JsonResponse(['error' => 'Kein Grossanlass-Department'], 400);
        }
        $user = $this->getUser();
        if (!$user instanceof User) {
            return new JsonResponse(['error' => 'Nicht authentifiziert'], 401);
        }
        try {
            return new JsonResponse($fn($department, $user));
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 400);
        } catch (\RuntimeException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 403);
        }
    }
}
