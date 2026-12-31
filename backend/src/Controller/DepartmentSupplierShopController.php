<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Membership;
use App\Entity\User;
use App\Security\Permission\DepartmentPermission;
use App\Security\Permission\DepartmentPermissionMatrix;
use App\Service\Label\LabelOrderService;
use App\Service\Storage\StorageSetupGuard;
use App\Service\Supplier\SupplierFavoriteService;
use App\Service\Supplier\SupplierImportService;
use App\Service\Supplier\SupplierRepairTemplateService;
use App\Service\Supplier\SupplierShopService;
use App\Service\Supplier\SupplierTemplateImportService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/departments/{departmentId}/supplier-shop', name: 'api_department_supplier_shop_')]
class DepartmentSupplierShopController extends AbstractController
{

    public function __construct(
        private SupplierShopService $shopService,
        private SupplierImportService $importService,
        private SupplierTemplateImportService $templateImportService,
        private SupplierRepairTemplateService $repairTemplateService,
        private SupplierFavoriteService $favoriteService,
        private EntityManagerInterface $entityManager,
        private LabelOrderService $labelOrders,
        private StorageSetupGuard $storageSetup,
    ) {
    }

    #[Route('/companies', name: 'companies', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function companies(string $departmentId): JsonResponse
    {
        if (!$this->canAccessShop($departmentId)) {
            return new JsonResponse(['error' => 'Keine Berechtigung'], 403);
        }

        return new JsonResponse([
            'companies' => $this->shopService->listShopCompanies(),
        ]);
    }

    #[Route('/availability', name: 'availability', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function availability(string $departmentId): JsonResponse
    {
        if (!$this->canAccessShop($departmentId)) {
            return new JsonResponse(['error' => 'Keine Berechtigung'], 403);
        }

        return new JsonResponse([
            'has_articles' => $this->shopService->hasShopArticles($departmentId),
            'has_labels' => $this->labelOrders->hasOffers($departmentId),
            // Ausgeschaltet verschwindet das Angebot; bestehende Bestellungen bleiben erreichbar.
            'labels_enabled' => $this->labelOrders->isEnabled(),
            'has_label_orders' => $this->labelOrders->hasOrders($departmentId),
        ]);
    }

    #[Route('/repair-companies', name: 'repair_companies', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function repairCompanies(string $departmentId): JsonResponse
    {
        if (!$this->canAccessShop($departmentId)) {
            return new JsonResponse(['error' => 'Keine Berechtigung'], 403);
        }

        return new JsonResponse([
            'companies' => $this->shopService->listRepairCompanies($departmentId),
        ]);
    }

    /** Firma als Favorit des Departments markieren (PUT) oder entfernen (DELETE). */
    #[Route('/repair-companies/{companyId}/favorite', name: 'repair_company_favorite', methods: ['PUT', 'DELETE'])]
    #[IsGranted('ROLE_USER')]
    public function repairCompanyFavorite(string $departmentId, string $companyId, Request $request): JsonResponse
    {
        if (!$this->canAccessShop($departmentId)) {
            return new JsonResponse(['error' => 'Keine Berechtigung'], 403);
        }
        $user = $this->getUser();

        try {
            $this->favoriteService->setDepartmentFavorite(
                $departmentId,
                $companyId,
                $request->isMethod('PUT'),
                $user instanceof User ? $user : null,
            );
        } catch (\DomainException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 404);
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage(), 'code' => 'supplier_not_available'], 400);
        }

        return new JsonResponse([
            'companies' => $this->shopService->listRepairCompanies($departmentId),
        ]);
    }

    #[Route('/catalog', name: 'catalog', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function catalog(string $departmentId, Request $request): JsonResponse
    {
        if (!$this->canAccessShop($departmentId)) {
            return new JsonResponse(['error' => 'Keine Berechtigung'], 403);
        }

        $companyId = trim((string) $request->query->get('supplier_company_id', ''));

        return new JsonResponse([
            'catalog_items' => $this->shopService->listShopCatalog($departmentId, $companyId !== '' ? $companyId : null),
        ]);
    }

    #[Route('/repair-templates', name: 'repair_templates', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function repairTemplates(string $departmentId, Request $request): JsonResponse
    {
        if (!$this->canAccessShop($departmentId)) {
            return new JsonResponse(['error' => 'Keine Berechtigung'], 403);
        }

        $companyId = trim((string) $request->query->get('supplier_company_id', ''));
        if ($companyId === '') {
            return new JsonResponse(['error' => 'supplier_company_id ist erforderlich'], 400);
        }

        return new JsonResponse([
            'repair_templates' => $this->repairTemplateService->listMergedForCompany($companyId, true, true, $this->favoriteService->discountPercent($companyId, $departmentId)),
        ]);
    }

    #[Route('/templates', name: 'templates', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function templates(string $departmentId, Request $request): JsonResponse
    {
        if (!$this->canAccessShop($departmentId)) {
            return new JsonResponse(['error' => 'Keine Berechtigung'], 403);
        }

        $companyId = trim((string) $request->query->get('supplier_company_id', ''));

        return new JsonResponse([
            'material_templates' => $this->shopService->listShopTemplates($departmentId, $companyId !== '' ? $companyId : null),
        ]);
    }

    #[Route('/catalog-import', name: 'catalog_import', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function catalogImport(string $departmentId, Request $request): JsonResponse
    {
        if (!$this->canAccessShop($departmentId)) {
            return new JsonResponse(['error' => 'Keine Berechtigung'], 403);
        }

        $data = json_decode($request->getContent(), true) ?: [];
        $catalogItemId = trim((string) ($data['catalog_item_id'] ?? ''));
        $qty = (int) ($data['qty'] ?? 1);

        if ($catalogItemId === '') {
            return new JsonResponse(['error' => 'catalog_item_id ist erforderlich'], 400);
        }
        if ($denied = $this->storageSetup->deny($departmentId)) {
            return $denied;
        }

        try {
            $result = $this->importService->importCatalogItem($departmentId, $catalogItemId, $qty, $data);

            return new JsonResponse([
                'material' => $result,
                'message' => 'Katalog-Artikel importiert',
            ], 201);
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 400);
        } catch (\Exception $e) {
            return new JsonResponse(['error' => 'Import fehlgeschlagen: ' . $e->getMessage()], 500);
        }
    }

    #[Route('/template-import', name: 'template_import', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function templateImport(string $departmentId, Request $request): JsonResponse
    {
        if (!$this->canAccessShop($departmentId)) {
            return new JsonResponse(['error' => 'Keine Berechtigung'], 403);
        }

        $data = json_decode($request->getContent(), true) ?: [];
        $templateId = trim((string) ($data['supplier_material_template_id'] ?? ''));
        if ($templateId === '') {
            return new JsonResponse(['error' => 'supplier_material_template_id ist erforderlich'], 400);
        }
        if ($denied = $this->storageSetup->deny($departmentId)) {
            return $denied;
        }

        try {
            $result = $this->templateImportService->importTemplate($departmentId, $templateId, $data);

            return new JsonResponse([
                'material' => $result,
                'message' => 'Vorlage als Material-Entwurf importiert',
            ], 201);
        } catch (\InvalidArgumentException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 400);
        } catch (\Exception $e) {
            return new JsonResponse(['error' => 'Import fehlgeschlagen: ' . $e->getMessage()], 500);
        }
    }

    private function canAccessShop(string $departmentId): bool
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            return false;
        }
        $membership = $this->entityManager->getRepository(Membership::class)->findOneBy([
            'userId' => $user->getId(),
            'departmentId' => $departmentId,
        ]);
        if (!$membership instanceof Membership) {
            return false;
        }

        return DepartmentPermissionMatrix::allows(strtolower(trim($membership->getRole())), DepartmentPermission::SUPPLIER_SHOP_USE);
    }
}
