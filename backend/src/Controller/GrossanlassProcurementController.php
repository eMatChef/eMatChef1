<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Department;
use App\Entity\User;
use App\Service\Grossanlass\GrossanlassBudgetAreaService;
use App\Service\Grossanlass\GrossanlassCostService;
use App\Service\Grossanlass\GrossanlassGmailAccountService;
use App\Service\Grossanlass\GrossanlassInquiryService;
use App\Service\Grossanlass\GrossanlassMailMergeService;
use App\Service\Grossanlass\GrossanlassOvercoverageConfirmationRequiredException;
use App\Service\Grossanlass\GrossanlassProcurementService;
use App\Service\Grossanlass\GrossanlassQuantityConfirmationRequiredException;
use App\Service\Grossanlass\GrossanlassCategoryInUseException;
use App\Service\GroupAccessService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/departments/{departmentId}/grossanlass/beschaffung', name: 'api_grossanlass_procurement_')]
class GrossanlassProcurementController extends AbstractController
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private GrossanlassProcurementService $procurementService,
        private GrossanlassInquiryService $inquiryService,
        private GrossanlassGmailAccountService $gmail,
        private GroupAccessService $groupAccess,
        private GrossanlassCostService $costService,
        private GrossanlassBudgetAreaService $budgetAreas,
    ) {}

    #[Route('/bedarf', name: 'bedarf_overview', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function bedarfOverview(string $departmentId): JsonResponse
    {
        $department = $this->resolveGrossanlassDepartment($departmentId);
        if ($department instanceof JsonResponse) {
            return $department;
        }

        $currentUser = $this->requireMember($departmentId);
        if ($currentUser instanceof JsonResponse) {
            return $currentUser;
        }

        try {
            return new JsonResponse($this->procurementService->getBedarfOverview($department, $currentUser));
        } catch (\RuntimeException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 403);
        }
    }

    #[Route('/lines', name: 'lines_create', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function createLine(string $departmentId, Request $request): JsonResponse
    {
        $department = $this->resolveGrossanlassDepartment($departmentId);
        if ($department instanceof JsonResponse) {
            return $department;
        }

        $currentUser = $this->requireMember($departmentId);
        if ($currentUser instanceof JsonResponse) {
            return $currentUser;
        }

        $data = json_decode($request->getContent(), true) ?? [];
        $wishLineIds = is_array($data['wish_line_ids'] ?? null) ? $data['wish_line_ids'] : [];
        $vehicleNeedIds = is_array($data['vehicle_need_ids'] ?? null) ? $data['vehicle_need_ids'] : [];

        try {
            $line = $wishLineIds === [] && $vehicleNeedIds === []
                ? $this->procurementService->createLineDirect($department, $currentUser, $data)
                : $this->procurementService->createLineFromWishes($department, $currentUser, $wishLineIds, $data);
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 400);
        } catch (\RuntimeException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 403);
        }

        return new JsonResponse($line, 201);
    }

    #[Route('/categories', name: 'categories_list', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function listCategories(string $departmentId): JsonResponse
    {
        $department = $this->resolveGrossanlassDepartment($departmentId);
        if ($department instanceof JsonResponse) {
            return $department;
        }

        $currentUser = $this->requireMember($departmentId);
        if ($currentUser instanceof JsonResponse) {
            return $currentUser;
        }

        try {
            return new JsonResponse($this->procurementService->listCategories($department, $currentUser));
        } catch (\RuntimeException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 403);
        } catch (\Throwable $e) {
            return new JsonResponse(['error' => $e->getMessage()], 500);
        }
    }

    #[Route('/categories', name: 'categories_create', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function createCategory(string $departmentId, Request $request): JsonResponse
    {
        $department = $this->resolveGrossanlassDepartment($departmentId);
        if ($department instanceof JsonResponse) {
            return $department;
        }

        $currentUser = $this->requireMember($departmentId);
        if ($currentUser instanceof JsonResponse) {
            return $currentUser;
        }

        $data = json_decode($request->getContent(), true) ?? [];

        try {
            $category = $this->procurementService->createCategory($department, $currentUser, $data);
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 400);
        } catch (\RuntimeException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 403);
        }

        $this->gmail->ensureCategoryPackageLabels($department, $currentUser, $category);
        $this->gmail->syncLabelsIfConnected($department, $currentUser);

        return new JsonResponse($category, 201);
    }

    #[Route('/categories/{categoryId}', name: 'categories_update', methods: ['PUT'])]
    #[IsGranted('ROLE_USER')]
    public function updateCategory(string $departmentId, string $categoryId, Request $request): JsonResponse
    {
        $department = $this->resolveGrossanlassDepartment($departmentId);
        if ($department instanceof JsonResponse) {
            return $department;
        }

        $currentUser = $this->requireMember($departmentId);
        if ($currentUser instanceof JsonResponse) {
            return $currentUser;
        }

        $data = json_decode($request->getContent(), true) ?? [];
        $oldPath = $this->categoryPackagePathById($department, $currentUser, $categoryId);

        try {
            $category = $this->procurementService->updateCategory($department, $currentUser, $categoryId, $data);
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 400);
        } catch (\RuntimeException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 403);
        }

        $newPath = GrossanlassMailMergeService::categoryPackagePathFromRow($category);
        if ($oldPath !== '' && $newPath !== '' && $oldPath !== $newPath) {
            $this->gmail->renameCategoryPackagePath($department, $currentUser, $oldPath, $newPath);
        }
        if (array_key_exists('name', $data) || array_key_exists('parent_id', $data)) {
            $this->gmail->syncLabelsIfConnected($department, $currentUser);
        }

        return new JsonResponse($category);
    }

    #[Route('/categories/{categoryId}/usage', name: 'categories_usage', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function categoryUsage(string $departmentId, string $categoryId): JsonResponse
    {
        $department = $this->resolveGrossanlassDepartment($departmentId);
        if ($department instanceof JsonResponse) {
            return $department;
        }

        $currentUser = $this->requireMember($departmentId);
        if ($currentUser instanceof JsonResponse) {
            return $currentUser;
        }

        try {
            return new JsonResponse($this->procurementService->categoryUsage($department, $currentUser, $categoryId));
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 400);
        } catch (\RuntimeException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 403);
        }
    }

    #[Route('/categories/{categoryId}', name: 'categories_delete', methods: ['DELETE'])]
    #[IsGranted('ROLE_USER')]
    public function deleteCategory(string $departmentId, string $categoryId, Request $request): JsonResponse
    {
        $department = $this->resolveGrossanlassDepartment($departmentId);
        if ($department instanceof JsonResponse) {
            return $department;
        }

        $currentUser = $this->requireMember($departmentId);
        if ($currentUser instanceof JsonResponse) {
            return $currentUser;
        }

        $data = json_decode($request->getContent(), true) ?? [];
        $reassignTo = isset($data['reassign_to']) ? trim((string) $data['reassign_to']) : '';

        try {
            $result = $this->procurementService->deleteCategory(
                $department,
                $currentUser,
                $categoryId,
                $reassignTo !== '' ? $reassignTo : null,
            );
        } catch (GrossanlassCategoryInUseException $e) {
            return new JsonResponse($e->toArray(), 409);
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 400);
        } catch (\RuntimeException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 403);
        }

        if ($result['to_path'] !== '' && $result['from_paths'] !== []) {
            $this->gmail->retargetPackageLabels(
                $department,
                $currentUser,
                $result['from_paths'],
                $result['to_path'],
                $result['inquiry_ids'],
            );
        } elseif ($result['from_paths'] !== []) {
            $this->gmail->removePackageLabels($department, $currentUser, $result['from_paths']);
        }
        $this->gmail->syncLabelsIfConnected($department, $currentUser);

        return new JsonResponse(['success' => true, 'removed_ids' => $result['removed_ids']]);
    }

    #[Route('/lines/{lineId}', name: 'lines_update', methods: ['PUT'])]
    #[IsGranted('ROLE_USER')]
    public function updateLine(string $departmentId, string $lineId, Request $request): JsonResponse
    {
        $department = $this->resolveGrossanlassDepartment($departmentId);
        if ($department instanceof JsonResponse) {
            return $department;
        }

        $currentUser = $this->requireMember($departmentId);
        if ($currentUser instanceof JsonResponse) {
            return $currentUser;
        }

        $data = json_decode($request->getContent(), true) ?? [];

        try {
            $line = $this->procurementService->updateLine($department, $currentUser, $lineId, $data);
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 400);
        } catch (\RuntimeException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 403);
        }

        return new JsonResponse($line);
    }

    #[Route('/lines/{lineId}', name: 'lines_delete', methods: ['DELETE'])]
    #[IsGranted('ROLE_USER')]
    public function deleteLine(string $departmentId, string $lineId): JsonResponse
    {
        $department = $this->resolveGrossanlassDepartment($departmentId);
        if ($department instanceof JsonResponse) {
            return $department;
        }

        $currentUser = $this->requireMember($departmentId);
        if ($currentUser instanceof JsonResponse) {
            return $currentUser;
        }

        try {
            $this->procurementService->deleteLine($department, $currentUser, $lineId);
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 400);
        } catch (\RuntimeException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 403);
        }

        return new JsonResponse(['success' => true]);
    }

    #[Route('/lines/{lineId}/wishes', name: 'lines_add_wishes', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function addWishesToLine(string $departmentId, string $lineId, Request $request): JsonResponse
    {
        $department = $this->resolveGrossanlassDepartment($departmentId);
        if ($department instanceof JsonResponse) {
            return $department;
        }

        $currentUser = $this->requireMember($departmentId);
        if ($currentUser instanceof JsonResponse) {
            return $currentUser;
        }

        $data = json_decode($request->getContent(), true) ?? [];
        $wishLineIds = is_array($data['wish_line_ids'] ?? null) ? $data['wish_line_ids'] : [];

        try {
            $line = $this->procurementService->addWishesToLine($department, $currentUser, $lineId, $wishLineIds, $data);
        } catch (GrossanlassQuantityConfirmationRequiredException $e) {
            return new JsonResponse($e->toPayload(), 409);
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 400);
        } catch (\RuntimeException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 403);
        }

        return new JsonResponse($line);
    }

    #[Route('/overview', name: 'overview', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function overview(string $departmentId): JsonResponse
    {
        $department = $this->resolveGrossanlassDepartment($departmentId);
        if ($department instanceof JsonResponse) {
            return $department;
        }

        $currentUser = $this->requireMember($departmentId);
        if ($currentUser instanceof JsonResponse) {
            return $currentUser;
        }

        try {
            return new JsonResponse($this->procurementService->getOverview($department, $currentUser));
        } catch (\RuntimeException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 403);
        }
    }

    #[Route('/overview/rahmen', name: 'overview_rahmen', methods: ['PUT'])]
    #[IsGranted('ROLE_USER')]
    public function saveRahmen(string $departmentId, Request $request): JsonResponse
    {
        $department = $this->resolveGrossanlassDepartment($departmentId);
        if ($department instanceof JsonResponse) {
            return $department;
        }

        $currentUser = $this->requireMember($departmentId);
        if ($currentUser instanceof JsonResponse) {
            return $currentUser;
        }

        $data = json_decode($request->getContent(), true) ?? [];
        if (!is_array($data)) {
            $data = [];
        }

        try {
            return new JsonResponse($this->procurementService->saveFinance($department, $currentUser, $data));
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 400);
        } catch (\RuntimeException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 403);
        }
    }

    #[Route('/lines', name: 'lines_list', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function listLines(string $departmentId, Request $request): JsonResponse
    {
        $department = $this->resolveGrossanlassDepartment($departmentId);
        if ($department instanceof JsonResponse) {
            return $department;
        }

        $currentUser = $this->requireMember($departmentId);
        if ($currentUser instanceof JsonResponse) {
            return $currentUser;
        }

        $status = $request->query->get('status');
        $scope = $request->query->get('scope');

        try {
            return new JsonResponse($this->procurementService->listAllLines(
                $department,
                $currentUser,
                is_string($status) ? $status : null,
                is_string($scope) ? $scope : null,
            ));
        } catch (\RuntimeException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 403);
        }
    }

    #[Route('/lines/{lineId}/quotes', name: 'quotes_create', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function createQuote(string $departmentId, string $lineId, Request $request): JsonResponse
    {
        $department = $this->resolveGrossanlassDepartment($departmentId);
        if ($department instanceof JsonResponse) {
            return $department;
        }

        $currentUser = $this->requireMember($departmentId);
        if ($currentUser instanceof JsonResponse) {
            return $currentUser;
        }

        $data = json_decode($request->getContent(), true) ?? [];

        try {
            $quote = $this->procurementService->createQuote($department, $currentUser, $lineId, $data);
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 400);
        } catch (\RuntimeException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 403);
        }

        return new JsonResponse($quote, 201);
    }

    #[Route('/lines/{lineId}/quotes/{quoteId}', name: 'quotes_update', methods: ['PUT'])]
    #[IsGranted('ROLE_USER')]
    public function updateQuote(string $departmentId, string $lineId, string $quoteId, Request $request): JsonResponse
    {
        $department = $this->resolveGrossanlassDepartment($departmentId);
        if ($department instanceof JsonResponse) {
            return $department;
        }

        $currentUser = $this->requireMember($departmentId);
        if ($currentUser instanceof JsonResponse) {
            return $currentUser;
        }

        $data = json_decode($request->getContent(), true) ?? [];

        try {
            $quote = $this->procurementService->updateQuote($department, $currentUser, $lineId, $quoteId, $data);
            $agreementItem = $data['agreement_item'] ?? null;
            if (is_array($agreementItem)) {
                $this->inquiryService->applyQuoteToAgreement(
                    $department,
                    $lineId,
                    (string) ($quote['notes'] ?? ''),
                    $agreementItem,
                );
            }
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 400);
        } catch (\RuntimeException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 403);
        }

        return new JsonResponse($quote);
    }

    #[Route('/lines/{lineId}/quotes/{quoteId}', name: 'quotes_delete', methods: ['DELETE'])]
    #[IsGranted('ROLE_USER')]
    public function deleteQuote(string $departmentId, string $lineId, string $quoteId): JsonResponse
    {
        $department = $this->resolveGrossanlassDepartment($departmentId);
        if ($department instanceof JsonResponse) {
            return $department;
        }

        $currentUser = $this->requireMember($departmentId);
        if ($currentUser instanceof JsonResponse) {
            return $currentUser;
        }

        try {
            $this->procurementService->deleteQuote($department, $currentUser, $lineId, $quoteId);
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 400);
        } catch (\RuntimeException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 403);
        }

        return new JsonResponse(['success' => true]);
    }

    #[Route('/quotes/extract-contact', name: 'quotes_extract_contact', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function extractContactFromPdf(string $departmentId, Request $request): JsonResponse
    {
        $department = $this->resolveGrossanlassDepartment($departmentId);
        if ($department instanceof JsonResponse) {
            return $department;
        }

        $currentUser = $this->requireMember($departmentId);
        if ($currentUser instanceof JsonResponse) {
            return $currentUser;
        }

        $file = $request->files->get('pdf');
        if (!$file instanceof \Symfony\Component\HttpFoundation\File\UploadedFile) {
            return new JsonResponse(['error' => 'pdf ist erforderlich'], 400);
        }

        try {
            return new JsonResponse($this->procurementService->extractContactFromQuotePdf($department, $currentUser, $file));
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 400);
        } catch (\RuntimeException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 403);
        }
    }

    #[Route('/lines/{lineId}/quotes/{quoteId}/pdf', name: 'quotes_upload_pdf', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function uploadQuotePdf(string $departmentId, string $lineId, string $quoteId, Request $request): JsonResponse
    {
        $department = $this->resolveGrossanlassDepartment($departmentId);
        if ($department instanceof JsonResponse) {
            return $department;
        }

        $currentUser = $this->requireMember($departmentId);
        if ($currentUser instanceof JsonResponse) {
            return $currentUser;
        }

        $file = $request->files->get('pdf');
        if (!$file instanceof \Symfony\Component\HttpFoundation\File\UploadedFile) {
            return new JsonResponse(['error' => 'pdf ist erforderlich'], 400);
        }

        try {
            $quote = $this->procurementService->uploadQuotePdf($department, $currentUser, $lineId, $quoteId, $file);
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 400);
        } catch (\RuntimeException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 403);
        }

        return new JsonResponse($quote);
    }

    #[Route('/lines/{lineId}/quotes/{quoteId}/select', name: 'quotes_select', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function selectQuote(string $departmentId, string $lineId, string $quoteId): JsonResponse
    {
        $department = $this->resolveGrossanlassDepartment($departmentId);
        if ($department instanceof JsonResponse) {
            return $department;
        }

        $currentUser = $this->requireMember($departmentId);
        if ($currentUser instanceof JsonResponse) {
            return $currentUser;
        }

        try {
            $line = $this->procurementService->selectQuote($department, $currentUser, $lineId, $quoteId);
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 400);
        } catch (\RuntimeException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 403);
        }

        return new JsonResponse($line);
    }

    #[Route('/lines/{lineId}/order', name: 'order_upsert', methods: ['PUT'])]
    #[IsGranted('ROLE_USER')]
    public function upsertOrder(string $departmentId, string $lineId, Request $request): JsonResponse
    {
        $department = $this->resolveGrossanlassDepartment($departmentId);
        if ($department instanceof JsonResponse) {
            return $department;
        }

        $currentUser = $this->requireMember($departmentId);
        if ($currentUser instanceof JsonResponse) {
            return $currentUser;
        }

        $data = json_decode($request->getContent(), true) ?? [];

        try {
            $line = $this->procurementService->upsertOrder($department, $currentUser, $lineId, $data);
        } catch (GrossanlassOvercoverageConfirmationRequiredException $e) {
            return new JsonResponse($e->toPayload(), 409);
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 400);
        } catch (\RuntimeException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 403);
        }

        return new JsonResponse($line);
    }

    /** Neue Bestellung (Teilmenge) zu einer Offerte oder Absprache ohne Offerte. */
    #[Route('/lines/{lineId}/orders', name: 'orders_create', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function createOrder(string $departmentId, string $lineId, Request $request): JsonResponse
    {
        return $this->orderAction($departmentId, $request, fn ($department, $user, array $data) => $this->procurementService->createOrder($department, $user, $lineId, $data));
    }

    #[Route('/lines/{lineId}/orders/{orderId}', name: 'orders_update', methods: ['PUT'])]
    #[IsGranted('ROLE_USER')]
    public function updateOrder(string $departmentId, string $lineId, string $orderId, Request $request): JsonResponse
    {
        return $this->orderAction($departmentId, $request, fn ($department, $user, array $data) => $this->procurementService->updateOrder($department, $user, $lineId, $orderId, $data));
    }

    /** Freigabe einer Bestellung über der Freigrenze (nur die Freigabeperson der Stammdaten). */
    #[Route('/lines/{lineId}/orders/{orderId}/approve', name: 'orders_approve', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function approveOrder(string $departmentId, string $lineId, string $orderId, Request $request): JsonResponse
    {
        return $this->orderAction($departmentId, $request, fn ($department, $user, array $data) => $this->procurementService->approveOrder($department, $user, $lineId, $orderId));
    }

    /** Storno mit Grund; nur ohne Wareneingang und Zuteilung. */
    #[Route('/lines/{lineId}/orders/{orderId}/cancel', name: 'orders_cancel', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function cancelOrder(string $departmentId, string $lineId, string $orderId, Request $request): JsonResponse
    {
        return $this->orderAction($departmentId, $request, fn ($department, $user, array $data) => $this->procurementService->cancelOrder($department, $user, $lineId, $orderId, (string) ($data['reason'] ?? '')));
    }

    /**
     * @param callable(\App\Entity\Department, \App\Entity\User, array<string, mixed>): array<string, mixed> $fn
     */
    private function orderAction(string $departmentId, Request $request, callable $fn): JsonResponse
    {
        $department = $this->resolveGrossanlassDepartment($departmentId);
        if ($department instanceof JsonResponse) {
            return $department;
        }
        $currentUser = $this->requireMember($departmentId);
        if ($currentUser instanceof JsonResponse) {
            return $currentUser;
        }
        $data = json_decode($request->getContent(), true) ?? [];

        try {
            return new JsonResponse($fn($department, $currentUser, is_array($data) ? $data : []));
        } catch (GrossanlassOvercoverageConfirmationRequiredException $e) {
            return new JsonResponse($e->toPayload(), 409);
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 400);
        } catch (\RuntimeException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 403);
        }
    }

    /** Entscheidung zu geänderten Wünschen einer Position: `adopt` (Wunschsumme übernehmen) oder `keep` (Menge behalten). */
    #[Route('/lines/{lineId}/source-change', name: 'source_change_decide', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function decideSourceChange(string $departmentId, string $lineId, Request $request): JsonResponse
    {
        $department = $this->resolveGrossanlassDepartment($departmentId);
        if ($department instanceof JsonResponse) {
            return $department;
        }

        $currentUser = $this->requireMember($departmentId);
        if ($currentUser instanceof JsonResponse) {
            return $currentUser;
        }

        $data = json_decode($request->getContent(), true) ?? [];

        try {
            $line = $this->procurementService->decideSourceChange($department, $currentUser, $lineId, (string) ($data['decision'] ?? ''));
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 400);
        } catch (\RuntimeException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 403);
        }

        return new JsonResponse($line);
    }

    #[Route('/lines/{lineId}/received', name: 'received_record', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function recordReceived(string $departmentId, string $lineId, Request $request): JsonResponse
    {
        $department = $this->resolveGrossanlassDepartment($departmentId);
        if ($department instanceof JsonResponse) {
            return $department;
        }

        $currentUser = $this->requireMember($departmentId);
        if ($currentUser instanceof JsonResponse) {
            return $currentUser;
        }

        $data = json_decode($request->getContent(), true) ?? [];

        try {
            $line = $this->procurementService->recordReceived($department, $currentUser, $lineId, $data);
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 400);
        } catch (\RuntimeException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 403);
        }

        return new JsonResponse($line);
    }

    #[Route('/wishes/{wishLineId}', name: 'wish_update', methods: ['PUT'])]
    #[IsGranted('ROLE_USER')]
    public function updateBedarfWish(string $departmentId, string $wishLineId, Request $request): JsonResponse
    {
        $department = $this->resolveGrossanlassDepartment($departmentId);
        if ($department instanceof JsonResponse) {
            return $department;
        }

        $currentUser = $this->requireMember($departmentId);
        if ($currentUser instanceof JsonResponse) {
            return $currentUser;
        }

        $data = json_decode($request->getContent(), true) ?? [];

        try {
            $overview = $this->procurementService->updateBedarfWish($department, $currentUser, $wishLineId, $data);
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 400);
        } catch (\RuntimeException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 403);
        }

        return new JsonResponse($overview);
    }

    #[Route('/wishes/categorize', name: 'wishes_categorize', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function categorizeBedarfWishes(string $departmentId, Request $request): JsonResponse
    {
        $department = $this->resolveGrossanlassDepartment($departmentId);
        if ($department instanceof JsonResponse) {
            return $department;
        }

        $currentUser = $this->requireMember($departmentId);
        if ($currentUser instanceof JsonResponse) {
            return $currentUser;
        }

        $data = json_decode($request->getContent(), true) ?? [];
        $ids = $data['wish_line_ids'] ?? null;
        $categoryId = $data['category_id'] ?? null;
        $responsibility = $data['procurement_responsibility'] ?? null;
        if (!is_array($ids)
            || ($categoryId !== null && !is_string($categoryId))
            || ($responsibility !== null && !is_string($responsibility))
            || (($categoryId === null || $categoryId === '') && ($responsibility === null || $responsibility === ''))) {
            return new JsonResponse(['error' => 'wish_line_ids sowie category_id oder procurement_responsibility sind erforderlich'], 400);
        }

        try {
            $overview = $this->procurementService->categorizeBedarfWishes(
                $department,
                $currentUser,
                $ids,
                $categoryId,
                ($data['overwrite'] ?? false) === true,
                $responsibility === '' ? null : $responsibility,
            );
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 400);
        } catch (\RuntimeException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 403);
        }

        return new JsonResponse($overview);
    }

    #[Route('/wishes/similar-lines', name: 'wishes_similar_lines', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function similarLinesForWishes(string $departmentId, Request $request): JsonResponse
    {
        $department = $this->resolveGrossanlassDepartment($departmentId);
        if ($department instanceof JsonResponse) {
            return $department;
        }

        $currentUser = $this->requireMember($departmentId);
        if ($currentUser instanceof JsonResponse) {
            return $currentUser;
        }

        $data = json_decode($request->getContent(), true) ?? [];
        $ids = $data['wish_line_ids'] ?? null;
        if (!is_array($ids)) {
            return new JsonResponse(['error' => 'wish_line_ids sind erforderlich'], 400);
        }

        try {
            $result = $this->procurementService->suggestLinesForWishes($department, $currentUser, $ids);
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 400);
        } catch (\RuntimeException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 403);
        }

        return new JsonResponse($result);
    }

    #[Route('/collector/{wishId}/to-inquiry', name: 'collector_to_inquiry', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function collectorToInquiry(string $departmentId, string $wishId, Request $request): JsonResponse
    {
        $department = $this->resolveGrossanlassDepartment($departmentId);
        if ($department instanceof JsonResponse) {
            return $department;
        }

        $currentUser = $this->requireMember($departmentId);
        if ($currentUser instanceof JsonResponse) {
            return $currentUser;
        }

        $data = json_decode($request->getContent(), true) ?? [];

        try {
            $overview = $this->procurementService->collectorToInquiry($department, $currentUser, $wishId, is_array($data) ? $data : []);
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 400);
        } catch (\RuntimeException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 403);
        }

        return new JsonResponse($overview);
    }

    #[Route('/collector/{wishId}/to-material', name: 'collector_to_material', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function collectorToMaterial(string $departmentId, string $wishId, Request $request): JsonResponse
    {
        $department = $this->resolveGrossanlassDepartment($departmentId);
        if ($department instanceof JsonResponse) {
            return $department;
        }

        $currentUser = $this->requireMember($departmentId);
        if ($currentUser instanceof JsonResponse) {
            return $currentUser;
        }

        $data = json_decode($request->getContent(), true) ?? [];

        try {
            $overview = $this->procurementService->collectorToMaterial($department, $currentUser, $wishId, is_array($data) ? $data : []);
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 400);
        } catch (\RuntimeException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 403);
        }

        return new JsonResponse($overview);
    }

    #[Route('/collector/{wishId}/discard', name: 'collector_discard', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function collectorDiscard(string $departmentId, string $wishId): JsonResponse
    {
        $department = $this->resolveGrossanlassDepartment($departmentId);
        if ($department instanceof JsonResponse) {
            return $department;
        }

        $currentUser = $this->requireMember($departmentId);
        if ($currentUser instanceof JsonResponse) {
            return $currentUser;
        }

        try {
            $overview = $this->procurementService->collectorDiscard($department, $currentUser, $wishId);
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 400);
        } catch (\RuntimeException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 403);
        }

        return new JsonResponse($overview);
    }

    #[Route('/lines/{lineId}/wishes/{wishLineId}', name: 'lines_remove_wish', methods: ['DELETE'])]
    #[IsGranted('ROLE_USER')]
    public function removeWishFromLine(string $departmentId, string $lineId, string $wishLineId): JsonResponse
    {
        $department = $this->resolveGrossanlassDepartment($departmentId);
        if ($department instanceof JsonResponse) {
            return $department;
        }

        $currentUser = $this->requireMember($departmentId);
        if ($currentUser instanceof JsonResponse) {
            return $currentUser;
        }

        try {
            $line = $this->procurementService->removeWishFromLine($department, $currentUser, $lineId, $wishLineId);
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 400);
        } catch (\RuntimeException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 403);
        }

        return new JsonResponse($line);
    }

    #[Route('/costs', name: 'costs_list', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function listCosts(string $departmentId, Request $request): JsonResponse
    {
        $department = $this->resolveGrossanlassDepartment($departmentId);
        if ($department instanceof JsonResponse) {
            return $department;
        }

        $currentUser = $this->requireMember($departmentId);
        if ($currentUser instanceof JsonResponse) {
            return $currentUser;
        }

        try {
            return new JsonResponse($this->costService->list($department, $currentUser, $request->query->all()));
        } catch (\RuntimeException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 403);
        }
    }

    #[Route('/costs', name: 'costs_create', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function createCost(string $departmentId, Request $request): JsonResponse
    {
        $department = $this->resolveGrossanlassDepartment($departmentId);
        if ($department instanceof JsonResponse) {
            return $department;
        }

        $currentUser = $this->requireMember($departmentId);
        if ($currentUser instanceof JsonResponse) {
            return $currentUser;
        }

        $data = json_decode($request->getContent(), true) ?? [];
        if (!is_array($data)) {
            $data = [];
        }

        try {
            return new JsonResponse($this->costService->create($department, $currentUser, $data), 201);
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 400);
        } catch (\RuntimeException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 403);
        }
    }

    #[Route('/costs/{costId}', name: 'costs_update', methods: ['PATCH', 'PUT'])]
    #[IsGranted('ROLE_USER')]
    public function updateCost(string $departmentId, string $costId, Request $request): JsonResponse
    {
        $department = $this->resolveGrossanlassDepartment($departmentId);
        if ($department instanceof JsonResponse) {
            return $department;
        }

        $currentUser = $this->requireMember($departmentId);
        if ($currentUser instanceof JsonResponse) {
            return $currentUser;
        }

        $data = json_decode($request->getContent(), true) ?? [];
        if (!is_array($data)) {
            $data = [];
        }

        try {
            return new JsonResponse($this->costService->update($department, $currentUser, $costId, $data));
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 400);
        } catch (\RuntimeException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 403);
        }
    }

    #[Route('/costs/{costId}', name: 'costs_delete', methods: ['DELETE'])]
    #[IsGranted('ROLE_USER')]
    public function deleteCost(string $departmentId, string $costId): JsonResponse
    {
        $department = $this->resolveGrossanlassDepartment($departmentId);
        if ($department instanceof JsonResponse) {
            return $department;
        }

        $currentUser = $this->requireMember($departmentId);
        if ($currentUser instanceof JsonResponse) {
            return $currentUser;
        }

        try {
            $this->costService->delete($department, $currentUser, $costId);
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 400);
        } catch (\RuntimeException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 403);
        }

        return new JsonResponse(null, 204);
    }

    #[Route('/budget-bereiche', name: 'budget_areas_overview', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function budgetAreasOverview(string $departmentId): JsonResponse
    {
        $department = $this->resolveGrossanlassDepartment($departmentId);
        if ($department instanceof JsonResponse) {
            return $department;
        }

        $currentUser = $this->requireMember($departmentId);
        if ($currentUser instanceof JsonResponse) {
            return $currentUser;
        }

        try {
            return new JsonResponse($this->budgetAreas->overview($department, $currentUser));
        } catch (\RuntimeException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 403);
        }
    }

    #[Route('/budget-bereiche', name: 'budget_areas_limits', methods: ['PUT'])]
    #[IsGranted('ROLE_USER')]
    public function budgetAreasLimits(string $departmentId, Request $request): JsonResponse
    {
        $department = $this->resolveGrossanlassDepartment($departmentId);
        if ($department instanceof JsonResponse) {
            return $department;
        }

        $currentUser = $this->requireMember($departmentId);
        if ($currentUser instanceof JsonResponse) {
            return $currentUser;
        }

        $data = json_decode($request->getContent(), true);

        try {
            return new JsonResponse($this->budgetAreas->setLimits($department, $currentUser, is_array($data) ? $data : []));
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 400);
        } catch (\RuntimeException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 403);
        }
    }

    #[Route('/budgets', name: 'budgets_list', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function listBudgets(string $departmentId): JsonResponse
    {
        $department = $this->resolveGrossanlassDepartment($departmentId);
        if ($department instanceof JsonResponse) {
            return $department;
        }

        $currentUser = $this->requireMember($departmentId);
        if ($currentUser instanceof JsonResponse) {
            return $currentUser;
        }

        try {
            return new JsonResponse($this->costService->listBudgets($department, $currentUser));
        } catch (\RuntimeException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 403);
        }
    }

    #[Route('/budgets', name: 'budgets_upsert', methods: ['PUT'])]
    #[IsGranted('ROLE_USER')]
    public function upsertBudget(string $departmentId, Request $request): JsonResponse
    {
        $department = $this->resolveGrossanlassDepartment($departmentId);
        if ($department instanceof JsonResponse) {
            return $department;
        }

        $currentUser = $this->requireMember($departmentId);
        if ($currentUser instanceof JsonResponse) {
            return $currentUser;
        }

        $data = json_decode($request->getContent(), true) ?? [];
        if (!is_array($data)) {
            $data = [];
        }

        try {
            return new JsonResponse($this->costService->upsertBudget($department, $currentUser, $data));
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 400);
        } catch (\RuntimeException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 403);
        }
    }

    private function categoryPackagePathById(Department $department, User $user, string $categoryId): string
    {
        try {
            foreach ($this->procurementService->listCategories($department, $user) as $row) {
                if (($row['id'] ?? '') === $categoryId) {
                    return GrossanlassMailMergeService::categoryPackagePathFromRow($row);
                }
            }
        } catch (\Throwable) {
        }

        return '';
    }

    private function resolveGrossanlassDepartment(string $departmentId): Department|JsonResponse
    {
        $department = $this->entityManager->getRepository(Department::class)->find($departmentId);
        if ($department === null) {
            return new JsonResponse(['error' => 'Department nicht gefunden'], 404);
        }
        if (!$department->isGrossanlass()) {
            return new JsonResponse(['error' => 'Kein Grossanlass-Department'], 400);
        }

        return $department;
    }

    private function requireMember(string $departmentId): User|JsonResponse
    {
        $currentUser = $this->getUser();
        if (!$currentUser instanceof User) {
            return new JsonResponse(['error' => 'Nicht authentifiziert'], 401);
        }
        if (!$this->groupAccess->userHasDepartmentMembership($currentUser->getId(), $departmentId)) {
            return new JsonResponse(['error' => 'Kein Zugriff auf diese Abteilung'], 403);
        }

        return $currentUser;
    }
}
