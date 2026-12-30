<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Service\Pdf\PdfResponseFactory;
use App\Service\Print\BlankLabelPdfService;
use App\Service\Public\PublicCodeBlockService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Etikettencodes auf Vorrat: Superadmin reserviert Blöcke für ein Department, druckt sie und gibt sie frei. */
#[Route('/api/admin/public-code-blocks', name: 'api_admin_public_code_blocks_')]
#[IsGranted('ROLE_SUPERADMIN')]
final class AdminPublicCodeBlockController extends AbstractController
{
    public function __construct(
        private readonly PublicCodeBlockService $blocks,
        private readonly BlankLabelPdfService $labels,
        private readonly PdfResponseFactory $pdfResponses,
    ) {
    }

    #[Route('', name: 'list', methods: ['GET'])]
    public function list(): JsonResponse
    {
        return new JsonResponse($this->blocks->list());
    }

    /** Body: {"department_id": string, "label": string, "quantity": int} */
    #[Route('', name: 'reserve', methods: ['POST'])]
    public function reserve(Request $request, #[CurrentUser] User $user): JsonResponse
    {
        $data = json_decode($request->getContent(), true);
        if (!\is_array($data) || !\is_string($data['department_id'] ?? null) || !\is_string($data['label'] ?? null) || !\is_int($data['quantity'] ?? null)) {
            return new JsonResponse(['error' => 'department_id, label und quantity (Zahl) sind nötig'], 400);
        }
        try {
            $block = $this->blocks->reserve($data['department_id'], $data['label'], $data['quantity'], $user);
        } catch (HttpExceptionInterface $e) {
            return new JsonResponse(['error' => $e->getMessage()], $e->getStatusCode());
        }

        return new JsonResponse(['id' => $block->getId()], 201);
    }

    #[Route('/{id}/release', name: 'release', methods: ['POST'])]
    public function release(string $id, #[CurrentUser] User $user): JsonResponse
    {
        try {
            $block = $this->blocks->release($id, $user);
        } catch (HttpExceptionInterface $e) {
            return new JsonResponse(['error' => $e->getMessage()], $e->getStatusCode());
        }

        return new JsonResponse(['id' => $block->getId()]);
    }

    /** Body: {"size": "50x25"|"76x25", "reprint"?: bool}. POST, weil die Codes danach als gedruckt gelten. */
    #[Route('/{id}/print', name: 'print', methods: ['POST'])]
    public function print(string $id, Request $request, #[CurrentUser] User $user): Response
    {
        $data = json_decode($request->getContent(), true);
        $size = \is_array($data) ? ($data['size'] ?? null) : null;
        if (!\is_string($size) || !isset(BlankLabelPdfService::SIZES[$size])) {
            return new JsonResponse(['error' => 'Unbekannte Etikettengrösse'], 400);
        }
        try {
            $pdf = $this->blocks->print([$id => 1], ($data['reprint'] ?? false) === true, $user, fn (array $codes): string => $this->labels->render($codes, $size));
        } catch (HttpExceptionInterface $e) {
            return new JsonResponse(['error' => $e->getMessage()], $e->getStatusCode());
        }

        return $this->pdfResponses->create($pdf, 'etiketten-' . $id . '.pdf');
    }

    /** Body: {"code": string} */
    #[Route('/{id}/misprint', name: 'misprint', methods: ['POST'])]
    public function misprint(string $id, Request $request, #[CurrentUser] User $user): JsonResponse
    {
        $data = json_decode($request->getContent(), true);
        if (!\is_array($data) || !\is_string($data['code'] ?? null)) {
            return new JsonResponse(['error' => 'code ist nötig'], 400);
        }
        try {
            $replacement = $this->blocks->replaceMisprint($id, $data['code'], $user);
        } catch (HttpExceptionInterface $e) {
            return new JsonResponse(['error' => $e->getMessage()], $e->getStatusCode());
        }

        return new JsonResponse(['code' => $replacement->getPublicCode()], 201);
    }
}
