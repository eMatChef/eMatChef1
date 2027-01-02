<?php

namespace App\Controller;

use App\Security\Permission\DepartmentPermission;
use App\Service\Security\DepartmentPermissionChecker;
use App\Entity\Department;
use App\Entity\Membership;
use App\Entity\MaterialBatch;
use App\Entity\MaterialItem;
use App\Entity\LabelItem;
use App\Entity\PrintTaskItem;
use App\Entity\PublicCode;
use App\Entity\User;
use App\Service\Log\LogService;
use App\Service\Print\ListPrintResolverService;
use App\Service\Print\MaterialQrExportCollector;
use App\Service\Print\MaterialQrPdfService;
use App\Service\Print\PrintLabelPermissionService;
use Doctrine\ORM\EntityManagerInterface;
use App\Service\Pdf\PdfResponseFactory;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/tasks/print-cart', name: 'api_print_cart_')]
class PrintTaskController extends AbstractController
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private MaterialQrExportCollector $materialQrExportCollector,
        private MaterialQrPdfService $materialQrPdfService,
        private PdfResponseFactory $pdfResponses,
        private DepartmentPermissionChecker $permissions,
        private LogService $logService,
        private PrintLabelPermissionService $printLabelPermissions,
        private ListPrintResolverService $listPrintResolver,
    ) {}

    #[Route('', name: 'list', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function list(Request $request): JsonResponse
    {
        $departmentId = (string) $request->query->get('department_id', '');
        if ($departmentId === '') {
            return new JsonResponse(['error' => 'department_id ist erforderlich'], 400);
        }
        $accessCheck = $this->assertDepartmentAccess($departmentId);
        if ($accessCheck instanceof JsonResponse) return $accessCheck;

        $items = $this->entityManager->getRepository(PrintTaskItem::class)->findBy([
            'departmentId' => $departmentId,
            'status' => 'pending',
        ], ['createdAt' => 'DESC']);

        return new JsonResponse(array_map(fn (PrintTaskItem $i) => $this->serializeItem($i), $items));
    }

    #[Route('/items', name: 'add_item', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function addItem(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true) ?? [];
        $departmentId = trim((string) ($data['department_id'] ?? ''));
        $entityType = trim((string) ($data['entity_type'] ?? ''));
        $entityId = trim((string) ($data['entity_id'] ?? ''));
        $label = trim((string) ($data['label'] ?? ''));
        $publicCode = isset($data['public_code']) ? trim((string) $data['public_code']) : null;
        $publicUrl = trim((string) ($data['public_url'] ?? ''));

        if ($departmentId === '' || $entityType === '' || $entityId === '' || $publicUrl === '') {
            return new JsonResponse(['error' => 'department_id, entity_type, entity_id und public_url sind erforderlich'], 400);
        }
        $urlCheck = $this->assertValidPublicUrl($entityType, $publicUrl);
        if ($urlCheck instanceof JsonResponse) {
            return $urlCheck;
        }
        $accessCheck = $this->assertCanWritePrintCart($departmentId, $entityType, $entityId);
        if ($accessCheck instanceof JsonResponse) return $accessCheck;
        $printQuantity = isset($data['print_quantity']) ? $this->normalizePrintQuantity($data['print_quantity']) : null;

        /** @var PrintTaskItem|null $existing */
        $existing = $this->entityManager->getRepository(PrintTaskItem::class)->findOneBy([
            'departmentId' => $departmentId,
            'entityType' => $entityType,
            'entityId' => $entityId,
            'status' => 'pending',
        ]);
        if ($existing) {
            if ($printQuantity !== null) {
                $existing->setPrintQuantity($printQuantity);
                $this->entityManager->flush();
            }

            return new JsonResponse([
                'created' => false,
                'item' => $this->serializeItem($existing),
            ]);
        }

        $currentUser = $this->getUser();
        $item = new PrintTaskItem();
        $item->setDepartmentId($departmentId);
        $item->setCreatedByUserId($currentUser instanceof User ? $currentUser->getId() : null);
        $item->setEntityType($entityType);
        $item->setEntityId($entityId);
        $item->setLabel($label !== '' ? $label : ($entityType . ' ' . $entityId));
        $item->setPublicCode($publicCode !== '' ? $publicCode : null);
        $item->setPublicUrl($publicUrl);
        $item->setStatus('pending');
        $item->setPrintQuantity($printQuantity ?? 1);
        $this->entityManager->persist($item);
        $this->entityManager->flush();

        return new JsonResponse([
            'created' => true,
            'item' => $this->serializeItem($item),
        ], 201);
    }

    #[Route('/label-rows', name: 'label_rows', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function labelRows(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true) ?? [];
        $departmentId = trim((string) ($data['department_id'] ?? ''));
        $batchIds = $data['batch_ids'] ?? null;
        if ($departmentId === '' || !is_array($batchIds)) {
            return new JsonResponse(['error' => 'department_id und batch_ids[] sind erforderlich'], 400);
        }
        $accessCheck = $this->assertCanManageMaterial($departmentId);
        if ($accessCheck instanceof JsonResponse) {
            return $accessCheck;
        }
        $user = $this->getUser();
        $actorUserId = $user instanceof User ? $user->getId() : null;
        try {
            $rows = $this->materialQrExportCollector->collectForBatchIds($departmentId, $batchIds, $actorUserId, true);
        } catch (\Throwable $e) {
            return new JsonResponse(['error' => 'QR-Codes konnten nicht gesammelt werden: ' . $e->getMessage()], 500);
        }

        return new JsonResponse([
            'items' => array_map(static fn ($row) => [
                'entity_type' => 'batch',
                'entity_id' => $row->batchId,
                'label' => trim($row->materialName . ($row->lineLabel !== '' ? ' · ' . $row->lineLabel : '')),
                'public_code' => $row->publicCode !== '' ? $row->publicCode : null,
                'public_url' => $row->publicUrl,
            ], $rows),
        ]);
    }

    #[Route('/list-resolve', name: 'list_resolve', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function listResolve(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true) ?? [];
        $departmentId = trim((string) ($data['department_id'] ?? ''));
        $source = trim((string) ($data['source'] ?? ''));
        $ids = $data['ids'] ?? null;
        if ($departmentId === '' || $source === '' || !is_array($ids)) {
            return new JsonResponse(['error' => 'department_id, source und ids[] sind erforderlich'], 400);
        }
        $accessCheck = $this->assertDepartmentAccess($departmentId);
        if ($accessCheck instanceof JsonResponse) {
            return $accessCheck;
        }
        $user = $this->getUser();

        return new JsonResponse([
            'items' => $this->listPrintResolver->resolve(
                $departmentId,
                $source,
                $ids,
                $user instanceof User ? $user : null,
            ),
        ]);
    }

    #[Route('/bulk', name: 'add_bulk', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function addBulk(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true) ?? [];
        $departmentId = trim((string) ($data['department_id'] ?? ''));
        $items = $data['items'] ?? null;
        if ($departmentId === '' || !is_array($items)) {
            return new JsonResponse(['error' => 'department_id und items[] sind erforderlich'], 400);
        }
        $denied = null;
        $created = 0;
        $skipped = 0;
        $resultItems = [];
        $currentUser = $this->getUser();
        foreach ($items as $row) {
            $entityType = trim((string) ($row['entity_type'] ?? ''));
            $entityId = trim((string) ($row['entity_id'] ?? ''));
            $label = trim((string) ($row['label'] ?? ''));
            $publicCode = isset($row['public_code']) ? trim((string) $row['public_code']) : null;
            $publicUrl = trim((string) ($row['public_url'] ?? ''));
            if ($entityType === '' || $entityId === '' || $publicUrl === '') {
                continue;
            }
            if ($this->assertValidPublicUrl($entityType, $publicUrl) instanceof JsonResponse) {
                continue;
            }
            $accessCheck = $this->assertCanWritePrintCart($departmentId, $entityType, $entityId);
            if ($accessCheck instanceof JsonResponse) {
                $denied = $accessCheck;
                continue;
            }
            $printQuantity = isset($row['print_quantity']) ? $this->normalizePrintQuantity($row['print_quantity']) : null;

            /** @var PrintTaskItem|null $existing */
            $existing = $this->entityManager->getRepository(PrintTaskItem::class)->findOneBy([
                'departmentId' => $departmentId,
                'entityType' => $entityType,
                'entityId' => $entityId,
                'status' => 'pending',
            ]);
            if ($existing) {
                if ($printQuantity !== null) {
                    $existing->setPrintQuantity($printQuantity);
                }
                $skipped++;
                $resultItems[] = $this->serializeItem($existing);
                continue;
            }

            $item = new PrintTaskItem();
            $item->setDepartmentId($departmentId);
            $item->setCreatedByUserId($currentUser instanceof User ? $currentUser->getId() : null);
            $item->setEntityType($entityType);
            $item->setEntityId($entityId);
            $item->setLabel($label !== '' ? $label : ($entityType . ' ' . $entityId));
            $item->setPublicCode($publicCode !== '' ? $publicCode : null);
            $item->setPublicUrl($publicUrl);
            $item->setStatus('pending');
            $item->setPrintQuantity($printQuantity ?? 1);
            $this->entityManager->persist($item);
            $created++;
            $resultItems[] = $this->serializeItem($item);
        }

        if ($denied !== null && $resultItems === []) {
            return $denied;
        }
        $this->entityManager->flush();

        return new JsonResponse([
            'created_count' => $created,
            'skipped_count' => $skipped,
            'items' => $resultItems,
        ], $created > 0 ? 201 : 200);
    }

    #[Route('/items/{id}/quantity', name: 'update_quantity', methods: ['PATCH'])]
    #[IsGranted('ROLE_USER')]
    public function updateQuantity(string $id, Request $request): JsonResponse
    {
        /** @var PrintTaskItem|null $item */
        $item = $this->entityManager->getRepository(PrintTaskItem::class)->find($id);
        if (!$item) {
            return new JsonResponse(['error' => 'Eintrag nicht gefunden'], 404);
        }
        $accessCheck = $this->assertCanWritePrintCart($item->getDepartmentId(), $item->getEntityType(), $item->getEntityId());
        if ($accessCheck instanceof JsonResponse) {
            return $accessCheck;
        }
        $data = json_decode($request->getContent(), true) ?? [];
        $item->setPrintQuantity($this->normalizePrintQuantity($data['print_quantity'] ?? 1));
        $this->entityManager->flush();

        return new JsonResponse(['item' => $this->serializeItem($item)]);
    }

    #[Route('/items/{id}/printed', name: 'mark_printed', methods: ['PATCH'])]
    #[IsGranted('ROLE_USER')]
    public function markPrinted(string $id): JsonResponse
    {
        /** @var PrintTaskItem|null $item */
        $item = $this->entityManager->getRepository(PrintTaskItem::class)->find($id);
        if (!$item) return new JsonResponse(['error' => 'Eintrag nicht gefunden'], 404);
        $accessCheck = $this->assertCanWritePrintCart($item->getDepartmentId(), $item->getEntityType(), $item->getEntityId());
        if ($accessCheck instanceof JsonResponse) return $accessCheck;

        if ($item->getStatus() !== 'printed') {
            $this->logPrinted($item);
            // Selbst gedruckt gilt erst mit dieser Bestätigung; eine offene Bestellung bleibt vermerkt.
            $code = $this->entityManager->getRepository(PublicCode::class)->findOneBy(['departmentId' => $item->getDepartmentId(), 'entityType' => $item->getEntityType(), 'entityId' => $item->getEntityId(), 'status' => PublicCode::STATUS_ACTIVE]);
            if ($code?->getLabelOrigin() === PublicCode::LABEL_ORDERED) {
                // Bis zur Lieferung klebt das eben selbst gedruckte Etikett, auch nach einem Storno.
                $this->entityManager->createQuery('UPDATE ' . LabelItem::class . ' i SET i.previousOrigin = :self WHERE i.publicCode = :code AND i.order IS NOT NULL')
                    ->execute(['self' => PublicCode::LABEL_SELF, 'code' => $code->getPublicCode()]);
            } else {
                $code?->setLabelOrigin(PublicCode::LABEL_SELF);
            }
        }
        $item->setStatus('printed');
        $item->setPrintedAt(new \DateTime());
        $this->entityManager->flush();

        return new JsonResponse(['success' => true]);
    }

    #[Route('/items/{id}', name: 'delete_item', methods: ['DELETE'])]
    #[IsGranted('ROLE_USER')]
    public function deleteItem(string $id): JsonResponse
    {
        /** @var PrintTaskItem|null $item */
        $item = $this->entityManager->getRepository(PrintTaskItem::class)->find($id);
        if (!$item) return new JsonResponse(['error' => 'Eintrag nicht gefunden'], 404);
        $accessCheck = $this->assertCanWritePrintCart($item->getDepartmentId(), $item->getEntityType(), $item->getEntityId());
        if ($accessCheck instanceof JsonResponse) return $accessCheck;

        $this->entityManager->remove($item);
        $this->entityManager->flush();
        return new JsonResponse(['success' => true]);
    }

    /**
     * PDF-Export aller Material-QR-Codes (Bulk, Chargen, physische Kombis).
     * A4-Raster: 12 QR-Codes pro Seite (3×4).
     */
    #[Route('/material-qr-pdf', name: 'material_qr_pdf', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_USER')]
    public function materialQrPdf(Request $request): Response
    {
        $data = $request->getMethod() === 'POST'
            ? (json_decode($request->getContent(), true) ?? [])
            : [];

        $departmentId = trim((string) ($data['department_id'] ?? $request->query->get('department_id', '')));
        if ($departmentId === '') {
            return new JsonResponse(['error' => 'department_id ist erforderlich'], 400);
        }
        $accessCheck = $this->assertCanManageMaterial($departmentId);
        if ($accessCheck instanceof JsonResponse) {
            return $accessCheck;
        }

        $currentUser = $this->getUser();
        $actorUserId = $currentUser instanceof User ? $currentUser->getId() : null;

        $batchIds = $data['batch_ids'] ?? null;
        try {
            if (is_array($batchIds)) {
                $rows = $this->materialQrExportCollector->collectForBatchIds(
                    $departmentId,
                    $batchIds,
                    $actorUserId,
                    true,
                );
            } else {
                $rows = $this->materialQrExportCollector->collectForDepartment($departmentId, $actorUserId, true);
            }
        } catch (\Throwable $e) {
            return new JsonResponse(['error' => 'QR-Codes konnten nicht gesammelt werden: ' . $e->getMessage()], 500);
        }

        if ($rows === []) {
            return new JsonResponse(['error' => 'Keine Material-QR-Codes zum Export vorhanden'], 404);
        }

        $department = $this->entityManager->getRepository(Department::class)->find($departmentId);
        $deptName = $department instanceof Department ? $department->getName() : $departmentId;
        $title = $deptName . ' – Material-QR-Codes';

        try {
            $pdfBinary = $this->materialQrPdfService->renderPdf($rows, $title);
        } catch (\Throwable $e) {
            return new JsonResponse(['error' => 'PDF konnte nicht erzeugt werden: ' . $e->getMessage()], 500);
        }

        $filename = 'material-qr-codes-' . preg_replace('/[^a-zA-Z0-9_-]+/', '-', $deptName) . '.pdf';

        return $this->pdfResponses->create($pdfBinary, $filename);
    }

    /**
     * Kategorien + Materialien mit Chargen für den Material-QR-PDF-Dialog.
     */
    #[Route('/material-qr-tree', name: 'material_qr_tree', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function materialQrTree(Request $request): JsonResponse
    {
        $departmentId = trim((string) $request->query->get('department_id', ''));
        if ($departmentId === '') {
            return new JsonResponse(['error' => 'department_id ist erforderlich'], 400);
        }
        $accessCheck = $this->assertDepartmentAccess($departmentId);
        if ($accessCheck instanceof JsonResponse) {
            return $accessCheck;
        }

        $currentUser = $this->getUser();
        $actorUserId = $currentUser instanceof User ? $currentUser->getId() : null;

        try {
            $tree = $this->materialQrExportCollector->buildTreeForDepartment($departmentId, $actorUserId);
        } catch (\Throwable $e) {
            return new JsonResponse(['error' => 'Materialbaum konnte nicht geladen werden: ' . $e->getMessage()], 500);
        }

        return new JsonResponse($tree);
    }

    #[Route('', name: 'clear', methods: ['DELETE'])]
    #[IsGranted('ROLE_USER')]
    public function clear(Request $request): JsonResponse
    {
        $departmentId = (string) $request->query->get('department_id', '');
        if ($departmentId === '') {
            return new JsonResponse(['error' => 'department_id ist erforderlich'], 400);
        }
        $accessCheck = $this->assertCanManageMaterial($departmentId);
        if ($accessCheck instanceof JsonResponse) return $accessCheck;

        $conn = $this->entityManager->getConnection();
        $deleted = $conn->executeStatement(
            'DELETE FROM print_task_item WHERE department_id = :department_id AND status = :status',
            ['department_id' => $departmentId, 'status' => 'pending']
        );

        return new JsonResponse(['deleted' => $deleted]);
    }

    /** Nur Material und Charge haben einen Verlauf; die Objekt-ID stammt vom Client, darum muss das Department passen. */
    private function logPrinted(PrintTaskItem $item): void
    {
        $batch = $item->getEntityType() === 'batch' ? $this->entityManager->find(MaterialBatch::class, $item->getEntityId()) : null;
        $material = $item->getEntityType() === 'material' ? $this->entityManager->find(MaterialItem::class, $item->getEntityId()) : $batch?->getMaterialItem();
        if ($material === null || $material->getDepartmentId() !== $item->getDepartmentId()) {
            return;
        }
        $this->logService->material(
            $material,
            $item->getEntityType() . '.qr_printed',
            $item->getPublicCode() !== null ? ['public_code' => ['old' => null, 'new' => $item->getPublicCode()]] : [],
            $batch !== null ? [['type' => 'batch', 'id' => (string) $batch->getId()]] : [],
        );
    }

    private function serializeItem(PrintTaskItem $item): array
    {
        return [
            'id' => $item->getId(),
            'department_id' => $item->getDepartmentId(),
            'created_by_user_id' => $item->getCreatedByUserId(),
            'entity_type' => $item->getEntityType(),
            'entity_id' => $item->getEntityId(),
            'label' => $item->getLabel(),
            'public_code' => $item->getPublicCode(),
            'public_url' => $item->getPublicUrl(),
            'status' => $item->getStatus(),
            'created_at' => $item->getCreatedAt()->format('c'),
            'printed_at' => $item->getPrintedAt()?->format('c'),
            'print_quantity' => $item->getPrintQuantity(),
        ];
    }

    private function normalizePrintQuantity(mixed $value): int
    {
        $qty = is_numeric($value) ? (int) $value : 1;

        return max(1, min(999, $qty));
    }

    /**
     * Erlaubte entity_type: batch, material, activity, workshop, storage_address, storage_rack, storage_slot,
     * ga_place, ga_pack, ga_user_card (alt: user_card). public_url muss `{QR-Host}/{CODE}` mit gültigem Prüfzeichen sein.
     */
    private function assertValidPublicUrl(string $entityType, string $publicUrl): true|JsonResponse
    {
        $path = (string) (parse_url($publicUrl, PHP_URL_PATH) ?? '');
        $allowed = ['batch', 'material', 'activity', 'workshop', 'storage_address', 'storage_rack', 'storage_slot', 'ga_place', 'ga_pack', 'ga_user_card', 'user_card', 'offer'];
        $code = preg_match('#^/([0-9A-HJKMNP-TV-X]{18})/?$#', strtoupper($path), $m) === 1 ? $m[1] : null;
        $ok = in_array(strtolower($entityType), $allowed, true) && $code !== null && \App\Service\Public\PublicCodeFormat::isValid($code);
        if (!$ok) {
            return new JsonResponse(['error' => 'public_url entspricht nicht dem QR-Schema'], 400);
        }

        return true;
    }

    private function assertCanWritePrintCart(string $departmentId, string $entityType, string $entityId): true|JsonResponse
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            return new JsonResponse(['error' => 'Nicht authentifiziert'], 401);
        }
        if (!$this->printLabelPermissions->assertCanWritePrintCartItem($user, $departmentId, $entityType, $entityId)) {
            return new JsonResponse(['error' => 'Keine Berechtigung fuer den Druckkorb'], 403);
        }

        return true;
    }

    /** Lesender PDF-Export und Korb leeren: weiterhin `material.manage`. */
    private function assertCanManageMaterial(string $departmentId): true|JsonResponse
    {
        $user = $this->getUser();

        return $this->permissions->deny($user instanceof User ? $user : null, $departmentId, DepartmentPermission::MATERIAL_MANAGE) ?? true;
    }

    private function assertDepartmentAccess(string $departmentId): true|JsonResponse
    {
        $currentUser = $this->getUser();
        if (!$currentUser instanceof User) {
            return new JsonResponse(['error' => 'Nicht authentifiziert'], 401);
        }

        $membership = $this->entityManager->getRepository(Membership::class)->findOneBy([
            'userId' => $currentUser->getId(),
            'departmentId' => $departmentId,
        ]);
        if (!$membership) {
            return new JsonResponse(['error' => 'Keine Berechtigung fuer dieses Department'], 403);
        }

        return true;
    }
}

