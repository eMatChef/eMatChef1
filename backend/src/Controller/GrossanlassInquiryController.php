<?php

namespace App\Controller;

use App\Entity\Department;
use App\Entity\User;
use App\Service\Auth\GoogleOAuthException;
use App\Entity\DepartmentGrossanlassInquiry;
use App\Service\Grossanlass\GrossanlassGmailAccountService;
use App\Service\Grossanlass\GrossanlassInquiryMaterialPdf;
use App\Service\Grossanlass\GrossanlassInquiryService;
use App\Service\GroupAccessService;
use Doctrine\ORM\EntityManagerInterface;
use App\Service\Pdf\PdfResponseFactory;
use App\Service\Pdf\PdfTarget;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/departments/{departmentId}/grossanlass/beschaffung/anfragen', name: 'api_grossanlass_inquiries_')]
class GrossanlassInquiryController extends AbstractController
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private GrossanlassInquiryService $inquiries,
        private GrossanlassInquiryMaterialPdf $materialPdf,
        private GrossanlassGmailAccountService $gmail,
        private GroupAccessService $groupAccess,
        private PdfResponseFactory $pdfResponses,
    ) {}

    #[Route('', name: 'list', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function list(string $departmentId): JsonResponse
    {
        return $this->handle($departmentId, fn (Department $department, User $user) => $this->inquiries->list($department, $user));
    }

    /** Firmen-Vorschlag für eine Bedarfsposition (Kategorien von Firma und Position passen zusammen). */
    #[Route('/suggest', name: 'suggest', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function suggest(string $departmentId, Request $request): JsonResponse
    {
        $lineId = (string) $request->query->get('line_id', '');

        return $this->handle($departmentId, fn (Department $department, User $user) => $this->inquiries->suggestForLine($department, $user, $lineId));
    }

    #[Route('', name: 'create', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function create(string $departmentId, Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true) ?? [];

        return $this->handle(
            $departmentId,
            fn (Department $department, User $user) => $this->inquiries->create($department, $user, $data),
            201,
        );
    }

    #[Route('/from-tips', name: 'from_tips', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function fromTips(string $departmentId): JsonResponse
    {
        return $this->handle($departmentId, fn (Department $department, User $user) => $this->inquiries->importTips($department, $user));
    }

    #[Route('/import-csv', name: 'import_csv', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function importCsv(string $departmentId, Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true) ?? [];
        $csv = (string) ($data['csv'] ?? '');

        return $this->handle(
            $departmentId,
            fn (Department $department, User $user) => $this->inquiries->importCsv($department, $user, $csv),
        );
    }

    #[Route('/geocode-missing', name: 'geocode_missing', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function geocodeMissing(string $departmentId): JsonResponse
    {
        return $this->handle($departmentId, fn (Department $department, User $user) => $this->inquiries->geocodeMissing($department, $user));
    }

    #[Route('/web-lookup', name: 'web_lookup', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function webLookup(string $departmentId, Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true) ?? [];

        return $this->handle(
            $departmentId,
            fn (Department $department, User $user) => $this->inquiries->webLookup($department, $user, $data),
        );
    }

    #[Route('/bulk-delete', name: 'bulk_delete', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function bulkDelete(string $departmentId, Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true) ?? [];
        $ids = is_array($data['ids'] ?? null) ? $data['ids'] : [];

        return $this->handle(
            $departmentId,
            fn (Department $department, User $user) => $this->inquiries->deleteMany($department, $user, $ids),
        );
    }

    #[Route('/mark-sent', name: 'mark_sent', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function markSent(string $departmentId, Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true) ?? [];
        $ids = is_array($data['ids'] ?? null) ? $data['ids'] : [];
        $manual = ($data['manual'] ?? false) === true;
        $via = isset($data['via']) ? (string) $data['via'] : null;

        return $this->handle(
            $departmentId,
            fn (Department $department, User $user) => $this->inquiries->markSent($department, $user, $ids, $manual, $via !== '' ? $via : null),
        );
    }

    #[Route('/create-drafts', name: 'create_drafts', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function createDrafts(string $departmentId, Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true) ?? [];
        $ids = is_array($data['ids'] ?? null) ? $data['ids'] : [];
        $overrides = is_array($data['overrides'] ?? null) ? $data['overrides'] : [];
        $cleanOverrides = [];
        foreach ($overrides as $inquiryId => $row) {
            if (!is_string($inquiryId) || $inquiryId === '' || !is_array($row)) {
                continue;
            }
            $item = [];
            if (array_key_exists('subject', $row)) {
                $item['subject'] = (string) $row['subject'];
            }
            if (array_key_exists('body', $row)) {
                $item['body'] = (string) $row['body'];
            }
            if (array_key_exists('pdf_items', $row) && is_array($row['pdf_items'])) {
                $item['pdf_items'] = $row['pdf_items'];
            }
            if ($item !== []) {
                $cleanOverrides[$inquiryId] = $item;
            }
        }

        return $this->handle(
            $departmentId,
            fn (Department $department, User $user) => $this->gmail->createDrafts($department, $user, $ids, $cleanOverrides),
        );
    }

    #[Route('/sync-gmail', name: 'sync_gmail', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function syncGmail(string $departmentId): JsonResponse
    {
        return $this->handle($departmentId, fn (Department $department, User $user) => $this->gmail->syncInbox($department, $user));
    }

    #[Route('/{inquiryId}/material-pdf', name: 'material_pdf', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function materialPdf(string $departmentId, string $inquiryId): Response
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
        if (!$this->groupAccess->userHasDepartmentMembership($user->getId(), $departmentId)) {
            return new JsonResponse(['error' => 'Kein Zugriff auf diese Abteilung'], 403);
        }
        $inquiry = $this->entityManager->getRepository(DepartmentGrossanlassInquiry::class)->find($inquiryId);
        if (!$inquiry instanceof DepartmentGrossanlassInquiry || $inquiry->getDepartmentId() !== $department->getId()) {
            return new JsonResponse(['error' => 'Anfrage nicht gefunden'], 404);
        }
        try {
            $pdf = $this->materialPdf->attachmentFor($department, $inquiry, null);
        } catch (\RuntimeException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 403);
        }
        if ($pdf === null) {
            return new JsonResponse(['error' => 'Keine Positionen für diese Liste'], 404);
        }
        $filename = str_replace(['"', "\r", "\n"], '', $pdf['filename']);

        return $this->pdfResponses->create($pdf['content'], $filename, PdfTarget::Download, false);
    }

    #[Route('/{inquiryId}/conversation', name: 'conversation', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function conversation(string $departmentId, string $inquiryId): JsonResponse
    {
        return $this->handle(
            $departmentId,
            fn (Department $department, User $user) => $this->gmail->conversation($department, $user, $inquiryId),
        );
    }

    #[Route('/unmatched', name: 'unmatched_list', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function unmatchedList(string $departmentId): JsonResponse
    {
        return $this->handle($departmentId, fn (Department $department, User $user) => $this->gmail->listUnmatched($department, $user));
    }

    #[Route('/unmatched/{unmatchedId}/assign', name: 'unmatched_assign', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function unmatchedAssign(string $departmentId, string $unmatchedId, Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true) ?? [];
        $inquiryId = (string) ($data['inquiry_id'] ?? '');

        return $this->handle(
            $departmentId,
            fn (Department $department, User $user) => $this->gmail->assignUnmatched($department, $user, $unmatchedId, $inquiryId),
        );
    }

    #[Route('/unmatched/{unmatchedId}/discard', name: 'unmatched_discard', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function unmatchedDiscard(string $departmentId, string $unmatchedId): JsonResponse
    {
        return $this->handle(
            $departmentId,
            fn (Department $department, User $user) => $this->gmail->discardUnmatched($department, $user, $unmatchedId),
        );
    }

    #[Route('/unmatched/{unmatchedId}/to-inquiry', name: 'unmatched_to_inquiry', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function unmatchedToInquiry(string $departmentId, string $unmatchedId, Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true) ?? [];

        return $this->handle(
            $departmentId,
            fn (Department $department, User $user) => $this->gmail->unmatchedToInquiry($department, $user, $unmatchedId, $data),
        );
    }

    #[Route('/{inquiryId}/reply-draft', name: 'reply_draft', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function replyDraft(string $departmentId, string $inquiryId, Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true) ?? [];
        $kind = (string) ($data['kind'] ?? '');

        return $this->handle(
            $departmentId,
            fn (Department $department, User $user) => $this->gmail->createReplyDraft($department, $user, $inquiryId, $kind),
        );
    }

    #[Route('/{inquiryId}/channel-note', name: 'channel_note', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function channelNote(string $departmentId, string $inquiryId, Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true) ?? [];

        return $this->handle(
            $departmentId,
            fn (Department $department, User $user) => $this->inquiries->recordChannelNote($department, $user, $inquiryId, is_array($data) ? $data : []),
        );
    }

    #[Route('/{inquiryId}/reply', name: 'reply', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function reply(string $departmentId, string $inquiryId, Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true) ?? [];

        return $this->handle(
            $departmentId,
            fn (Department $department, User $user) => $this->inquiries->recordReply($department, $user, $inquiryId, $data),
        );
    }

    #[Route('/{inquiryId}', name: 'update', methods: ['PATCH'])]
    #[IsGranted('ROLE_USER')]
    public function update(string $departmentId, string $inquiryId, Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true) ?? [];

        return $this->handle(
            $departmentId,
            fn (Department $department, User $user) => $this->inquiries->update($department, $user, $inquiryId, $data),
        );
    }

    #[Route('/{inquiryId}', name: 'delete', methods: ['DELETE'])]
    #[IsGranted('ROLE_USER')]
    public function delete(string $departmentId, string $inquiryId): JsonResponse
    {
        return $this->handle(
            $departmentId,
            fn (Department $department, User $user) => $this->inquiries->delete($department, $user, $inquiryId),
        );
    }

    /**
     * @param callable(Department, User): mixed $fn
     */
    private function handle(string $departmentId, callable $fn, int $okStatus = 200): JsonResponse
    {
        $department = $this->entityManager->getRepository(Department::class)->find($departmentId);
        if ($department === null) {
            return new JsonResponse(['error' => 'Department nicht gefunden'], 404);
        }
        if (!$department->isGrossanlass()) {
            return new JsonResponse(['error' => 'Kein Grossanlass-Department'], 400);
        }
        $user = $this->getUser();
        if (!$user instanceof User) {
            return new JsonResponse(['error' => 'Nicht authentifiziert'], 401);
        }
        if (!$this->groupAccess->userHasDepartmentMembership($user->getId(), $departmentId)) {
            return new JsonResponse(['error' => 'Kein Zugriff auf diese Abteilung'], 403);
        }

        try {
            return new JsonResponse($fn($department, $user), $okStatus);
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 400);
        } catch (GoogleOAuthException $e) {
            return new JsonResponse(['error' => $e->getMessage(), 'reason' => $e->reason], 400);
        } catch (\RuntimeException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 403);
        }
    }
}
