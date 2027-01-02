<?php

declare(strict_types=1);

namespace App\Service\Material;

use App\Entity\Address;
use App\Entity\BatchStorageAllocation;
use App\Entity\Category;
use App\Entity\Department;
use App\Entity\MaterialBatch;
use App\Entity\MaterialComboComponent;
use App\Entity\MaterialItem;
use App\Entity\StorageRack;
use App\Entity\StorageSlot;
use App\Service\Public\PublicCodeService;
use Doctrine\ORM\EntityManagerInterface;

final class MaterialComboCreateService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private MaterialStockService $stock,
        private MaterialComboLinkedContainerAllocator $linkedContainerAllocator,
        private PublicCodeService $publicCodeService,
        private MaterialComboPublicCodes $comboPublicCodes,
    ) {
    }

    /** Pflichtfelder; der Controller ruft dies vor der Berechtigungsprüfung auf. */
    public function assertFromRackInput(array $data): void
    {
        if (empty($data['rack_id']) || !trim((string) ($data['name'] ?? '')) || empty($data['department_id'])) {
            throw new MaterialComboCreateException('rack_id, name und department_id sind erforderlich', 400);
        }
    }

    public function assertFromContainerBatchInput(array $data): void
    {
        if (empty($data['container_batch_id']) || !trim((string) ($data['name'] ?? '')) || empty($data['department_id'])) {
            throw new MaterialComboCreateException('container_batch_id, name und department_id sind erforderlich', 400);
        }
    }

    public function assertManualInput(array $data): void
    {
        if (!trim((string) ($data['name'] ?? '')) || empty($data['department_id'])) {
            throw new MaterialComboCreateException('name und department_id sind erforderlich', 400);
        }
        $components = $data['components'] ?? [];
        if (!is_array($components) || count($components) < 2) {
            throw new MaterialComboCreateException('Mindestens zwei Komponenten sind erforderlich', 400);
        }
    }

    public function createFromRack(array $data): MaterialItem
    {
        $this->assertFromRackInput($data);
        $rackId = (string) $data['rack_id'];
        $departmentId = (string) $data['department_id'];

        $rack = $this->entityManager->getRepository(StorageRack::class)->find($rackId);
        if (!$rack || $rack->getDepartmentId() !== $departmentId) {
            throw new MaterialComboCreateException('Lagerplatz nicht gefunden oder gehört nicht zum Department', 404);
        }

        $rows = $this->entityManager->getConnection()->executeQuery("
            SELECT mi.id AS material_id, mi.name AS material_name, mi.tracking_type,
                   SUM(a.qty) AS qty
            FROM batch_storage_allocation a
            INNER JOIN material_batch b ON a.batch_id = b.id
            INNER JOIN material_item mi ON b.material_item_id = mi.id
            LEFT JOIN material_batch cb ON a.container_batch_id = cb.id
            WHERE (a.rack_id = :rackId OR (a.container_batch_id IS NOT NULL AND cb.rack_id = :rackId))
              AND (mi.deleted_at IS NULL)
              AND b.status = 'active'
            GROUP BY mi.id, mi.name, mi.tracking_type
            ORDER BY mi.name
        ", ['rackId' => $rackId])->fetchAllAssociative();

        return $this->createFromContents($data, $rows, 'Lagerplatz ist leer – keine Materialien gefunden');
    }

    public function createFromContainerBatch(array $data, ?string $actorUserId): MaterialItem
    {
        $this->assertFromContainerBatchInput($data);
        $containerBatchId = (string) $data['container_batch_id'];

        $containerBatch = $this->entityManager->getRepository(MaterialBatch::class)->find($containerBatchId);
        if (!$containerBatch || $containerBatch->getMaterialItem()->getDepartmentId() !== (string) $data['department_id']) {
            throw new MaterialComboCreateException('Kiste nicht gefunden oder gehört nicht zum Department', 404);
        }

        $rows = $this->entityManager->getConnection()->executeQuery("
            SELECT mi.id AS material_id, mi.name AS material_name, mi.tracking_type,
                   SUM(a.qty) AS qty
            FROM batch_storage_allocation a
            INNER JOIN material_batch b ON a.batch_id = b.id
            INNER JOIN material_item mi ON b.material_item_id = mi.id
            WHERE a.container_batch_id = :containerBatchId
              AND (mi.deleted_at IS NULL)
              AND b.status = 'active'
            GROUP BY mi.id, mi.name, mi.tracking_type
            ORDER BY mi.name
        ", ['containerBatchId' => $containerBatchId])->fetchAllAssociative();

        return $this->createFromContents($data, $rows, 'Kiste ist leer – keine Materialien gefunden', $containerBatch, $actorUserId);
    }

    /**
     * Gemeinsamer Teil für Gestell und Kiste; nur aus einer Kiste werden Verknüpfung, Lagerplatz und Public-Codes gesetzt.
     *
     * @param list<array<string, mixed>> $rows
     */
    private function createFromContents(
        array $data,
        array $rows,
        string $emptyMessage,
        ?MaterialBatch $containerBatch = null,
        ?string $actorUserId = null,
    ): MaterialItem {
        $departmentId = (string) $data['department_id'];
        $isPhysical = $this->materialType($data) === 'physical_combo';
        $department = $this->entityManager->getRepository(Department::class)->find($departmentId);
        if (!$department) {
            throw new MaterialComboCreateException('Department nicht gefunden', 404);
        }
        if ($rows === []) {
            throw new MaterialComboCreateException($emptyMessage, 400);
        }

        try {
            $this->entityManager->beginTransaction();

            $comboMaterial = $this->newCombo($department, trim((string) $data['name']), $this->materialType($data));
            if (!empty($data['category_id'])) {
                $category = $this->entityManager->getRepository(Category::class)->find($data['category_id']);
                if ($category) {
                    $comboMaterial->setCategory($category);
                }
            }
            if (!empty($data['storage_address_id'])) {
                $addr = $this->entityManager->getRepository(Address::class)->find($data['storage_address_id']);
                if ($addr && $addr->getDepartmentId() === $departmentId) {
                    $comboMaterial->setStorageAddress($addr);
                }
            }
            if ($isPhysical && $containerBatch) {
                $comboMaterial->setLinkedContainerBatch($containerBatch);
            }
            $this->entityManager->persist($comboMaterial);

            if ($isPhysical) {
                $comboBatch = new MaterialBatch();
                $comboBatch->setMaterialItem($comboMaterial);
                $comboBatch->setIsInitial(true);
                $comboBatch->setBatchType('initial');
                $comboBatch->setAcquiredOn(new \DateTime($data['purchase_date'] ?? 'now'));
                $this->stock->receive($comboBatch, 1);
                if ($containerBatch) {
                    $this->allocateInitialPhysicalComboBatch($comboBatch, $departmentId, $data);
                }
            }

            $sortOrder = 0;
            $componentMaterials = [];
            $componentBatches = [];
            foreach ($rows as $row) {
                $componentMaterial = $this->entityManager->getRepository(MaterialItem::class)->find($row['material_id']);
                if (!$componentMaterial) {
                    continue;
                }

                $comp = new MaterialComboComponent();
                $comp->setParentMaterial($comboMaterial);
                $comp->setComponentMaterial($componentMaterial);
                $comp->setQty((int) $row['qty']);
                $comp->setAssignmentMode($row['tracking_type'] === 'serialized' ? 'on_issue' : 'bulk');
                $comp->setComponentRole($componentMaterial->getName());
                $comp->setSortOrder($sortOrder++);
                $this->entityManager->persist($comp);

                if ($containerBatch) {
                    $componentMaterials[$componentMaterial->getId()] = $componentMaterial;
                    $this->comboPublicCodes->collectBatchesInContainer($containerBatch, $componentMaterial, $componentBatches);
                }
            }

            if ($isPhysical && $containerBatch) {
                $this->comboPublicCodes->ensureForLinkedContainer($containerBatch, $actorUserId);
            }
            $this->comboPublicCodes->ensureForComponents($componentMaterials, $componentBatches, $actorUserId);

            $this->entityManager->flush();
            $this->entityManager->commit();

            return $comboMaterial;
        } catch (\Exception $e) {
            if ($this->entityManager->getConnection()->isTransactionActive()) {
                $this->entityManager->rollback();
            }
            throw $e;
        }
    }

    private function materialType(array $data): string
    {
        return ($data['material_type'] ?? null) === 'virtual_combo' ? 'virtual_combo' : 'physical_combo';
    }

    private function newCombo(Department $department, string $name, string $materialType): MaterialItem
    {
        $combo = new MaterialItem();
        $combo->setDepartment($department);
        $combo->setName($name);
        $combo->setMaterialType($materialType);
        $combo->setTrackingType('serialized');
        $combo->setIsContainer(false);
        $combo->setComboStatus('draft');

        return $combo;
    }

    public function createManual(array $data, ?string $actorUserId): MaterialItem
    {
        $this->assertManualInput($data);
        $name = trim((string) ($data['name'] ?? ''));
        $departmentId = (string) ($data['department_id'] ?? '');
        $materialType = $this->materialType($data);
        $components = $data['components'];

        $department = $this->entityManager->getRepository(Department::class)->find($departmentId);
        if (!$department) {
            throw new MaterialComboCreateException('Department nicht gefunden', 404);
        }

        $isPhysicalCombo = $materialType === 'physical_combo';
        if ($isPhysicalCombo) {
            $hasContainer = !empty($data['initial_container_batch_id']);
            $hasSlot = !empty($data['initial_rack_id']) && !empty($data['initial_slot_id']);
            if (!$hasContainer && !$hasSlot) {
                throw new MaterialComboCreateException(
                    'Für physische Kombination: Gestell/Fach oder Kiste ist erforderlich',
                    400,
                );
            }
        }

        $acquiredOnStr = $data['purchase_date'] ?? date('Y-m-d');
        $acquiredOn = new \DateTime($acquiredOnStr);

        $supplier = null;
        if (!empty($data['supplier_id'])) {
            $supplier = $this->entityManager->getRepository(Address::class)->find((string) $data['supplier_id']);
        }

        $storageAddress = null;
        if (!empty($data['storage_address_id'])) {
            $storageAddress = $this->entityManager->getRepository(Address::class)->find((string) $data['storage_address_id']);
        }

        $category = null;
        if (!empty($data['category_id'])) {
            $category = $this->entityManager->getRepository(Category::class)->find((string) $data['category_id']);
        }

        try {
            $this->entityManager->beginTransaction();

            $comboMaterial = $this->newCombo($department, $name, $materialType);
            if ($category) {
                $comboMaterial->setCategory($category);
            }
            if ($storageAddress) {
                $comboMaterial->setStorageAddress($storageAddress);
            }

            $linkedContainerBatch = null;
            if ($isPhysicalCombo && !empty($data['initial_container_batch_id'])) {
                $linkedContainerBatch = $this->entityManager->getRepository(MaterialBatch::class)
                    ->find((string) $data['initial_container_batch_id']);
                if (!$linkedContainerBatch || $linkedContainerBatch->getMaterialItem()->getDepartmentId() !== $departmentId) {
                    throw new MaterialComboCreateException('initial_container_batch_id ist ungültig', 400);
                }
            }

            $this->entityManager->persist($comboMaterial);

            $comboMainBatch = null;
            if ($isPhysicalCombo) {
                $comboMainBatch = new MaterialBatch();
                $comboMainBatch->setMaterialItem($comboMaterial);
                $comboMainBatch->setIsInitial(true);
                $comboMainBatch->setBatchType('initial');
                $comboMainBatch->setAcquiredOn($acquiredOn);
                if ($supplier) {
                    $comboMainBatch->setSupplier($supplier);
                }
                $this->stock->receive($comboMainBatch, 1);
            }

            $linkedContainerFromComponent = null;
            $pendingLinkedContainerAllocations = [];
            $componentMaterialsForPublicCode = [];
            $componentBatchesForPublicCode = [];
            $sortOrder = 0;
            $virtualStockComponentCount = 0;
            foreach ($components as $input) {
                if (!is_array($input)) {
                    continue;
                }
                $componentSource = (($input['component_source'] ?? null) === 'self_provided') ? 'self_provided' : 'stock';
                if ($componentSource === 'self_provided' && $isPhysicalCombo) {
                    throw new MaterialComboCreateException(
                        '«Selbst mitbringen» ist nur bei virtuellen Kombinationen erlaubt',
                        422,
                    );
                }

                if ($componentSource === 'self_provided') {
                    $compName = trim((string) ($input['name'] ?? ''));
                    if ($compName === '') {
                        throw new MaterialComboCreateException('Selbst-mitbringen-Teil benötigt einen Namen', 422);
                    }
                    $qty = max(1, (int) ($input['qty'] ?? 1));
                    $componentMaterial = new MaterialItem();
                    $componentMaterial->setDepartment($department);
                    $componentMaterial->setName($compName);
                    $componentMaterial->setMaterialType('physical');
                    $componentMaterial->setTrackingType('bulk');
                    if ($category) {
                        $componentMaterial->setCategory($category);
                    }
                    if ($storageAddress) {
                        $componentMaterial->setStorageAddress($storageAddress);
                    }
                    $this->entityManager->persist($componentMaterial);

                    $comp = new MaterialComboComponent();
                    $comp->setParentMaterial($comboMaterial);
                    $comp->setComponentMaterial($componentMaterial);
                    $comp->setQty($qty);
                    $comp->setAssignmentMode('bulk');
                    $comp->setComponentRole($compName);
                    $comp->setComponentSource('self_provided');
                    $comp->setSortOrder($sortOrder++);
                    $this->entityManager->persist($comp);

                    $componentMaterialsForPublicCode[$componentMaterial->getId()] = $componentMaterial;

                    continue;
                }

                $virtualStockComponentCount++;

                $materialId = trim((string) ($input['material_id'] ?? ''));
                $mode = ($input['mode'] ?? 'existing') === 'new' ? 'new' : 'existing';
                $isLinkedContainer = !empty($input['is_linked_container']);

                if ($materialId === '') {
                    if ($mode !== 'new') {
                        throw new MaterialComboCreateException(
                            'Komponente im Modus «Aus Lager» benötigt material_id',
                            422,
                        );
                    }
                    $compName = trim((string) ($input['name'] ?? ''));
                    if ($compName === '') {
                        throw new MaterialComboCreateException('Neue Komponente benötigt name', 422);
                    }
                    $tracking = ($input['tracking_type'] ?? 'serialized') === 'serialized' ? 'serialized' : 'bulk';
                    $componentMaterial = new MaterialItem();
                    $componentMaterial->setDepartment($department);
                    $componentMaterial->setName($compName);
                    $componentMaterial->setMaterialType('physical');
                    $componentMaterial->setTrackingType($tracking);
                    if ($isLinkedContainer) {
                        $componentMaterial->setIsContainer(true);
                    }
                    if ($category) {
                        $componentMaterial->setCategory($category);
                    }
                    if ($storageAddress) {
                        $componentMaterial->setStorageAddress($storageAddress);
                    }
                    $this->entityManager->persist($componentMaterial);
                } else {
                    $componentMaterial = $this->entityManager->getRepository(MaterialItem::class)->find($materialId);
                    if (
                        !$componentMaterial
                        || $componentMaterial->getDepartmentId() !== $departmentId
                        || $componentMaterial->getDeletedAt() !== null
                        || $componentMaterial->getMaterialType() !== 'physical'
                    ) {
                        throw new MaterialComboCreateException(sprintf('Komponente "%s" ist ungültig oder kein physischer Artikel', $materialId), 422);
                    }

                    $tracking = $componentMaterial->getTrackingType() ?? 'bulk';
                    if ($isLinkedContainer && !$componentMaterial->getIsContainer()) {
                        $componentMaterial->setIsContainer(true);
                    }
                }
                $componentBatch = null;
                $qty = max(1, (int) ($input['qty'] ?? 1));

                if ($isPhysicalCombo) {
                    if ($mode === 'new') {
                        if ($tracking === 'serialized') {
                            $serialNumber = trim((string) ($input['serial_number'] ?? ''));
                            if ($serialNumber === '') {
                                throw new MaterialComboCreateException(sprintf(
                                    'Komponente "%s": Seriennummer ist erforderlich (Neukauf)',
                                    $componentMaterial->getName(),
                                ), 422);
                            }
                            $componentBatch = new MaterialBatch();
                            $componentBatch->setMaterialItem($componentMaterial);
                            $componentBatch->setIsInitial(false);
                            $componentBatch->setBatchType('purchase');
                            $componentBatch->setSerialNumber($serialNumber);
                            $componentBatch->setAcquiredOn($acquiredOn);
                            if (isset($input['unit_price']) && $input['unit_price'] !== '') {
                                $componentBatch->setUnitValue((string) $input['unit_price']);
                            }
                            if ($supplier) {
                                $componentBatch->setSupplier($supplier);
                            }
                            $this->stock->receive($componentBatch, 1);
                            $qty = 1;
                        } else {
                            $qty = max(1, (int) ($input['qty'] ?? 1));
                            $componentBatch = new MaterialBatch();
                            $componentBatch->setMaterialItem($componentMaterial);
                            $componentBatch->setIsInitial(false);
                            $componentBatch->setBatchType('purchase');
                            $componentBatch->setAcquiredOn($acquiredOn);
                            if (isset($input['unit_price']) && $input['unit_price'] !== '') {
                                $componentBatch->setUnitValue((string) $input['unit_price']);
                            }
                            if ($supplier) {
                                $componentBatch->setSupplier($supplier);
                            }
                            $this->stock->receive($componentBatch, $qty);
                        }
                    } elseif ($tracking === 'serialized') {
                        $batchId = trim((string) ($input['batch_id'] ?? ''));
                        if ($batchId === '') {
                            throw new MaterialComboCreateException(sprintf(
                                'Komponente "%s": Seriennummer aus Lager wählen',
                                $componentMaterial->getName(),
                            ), 422);
                        }
                        $componentBatch = $this->entityManager->getRepository(MaterialBatch::class)->find($batchId);
                        if (!$componentBatch || $componentBatch->getMaterialItemId() !== $componentMaterial->getId()) {
                            throw new MaterialComboCreateException(sprintf('Komponente "%s": Batch ungültig', $componentMaterial->getName()), 422);
                        }
                        $qty = 1;
                    } else {
                        $qty = max(1, (int) ($input['qty'] ?? 1));
                    }
                } else {
                    $qty = max(1, (int) ($input['qty'] ?? 1));
                }

                $assignmentMode = 'bulk';
                if ($tracking === 'serialized') {
                    $assignmentMode = $isPhysicalCombo ? 'fixed' : 'on_issue';
                }

                $comp = new MaterialComboComponent();
                $comp->setParentMaterial($comboMaterial);
                $comp->setComponentMaterial($componentMaterial);
                $comp->setQty($qty);
                $comp->setAssignmentMode($assignmentMode);
                $comp->setComponentRole($componentMaterial->getName());
                $comp->setComponentSource('stock');
                $comp->setSortOrder($sortOrder++);
                if ($componentBatch) {
                    $comp->setComponentBatch($componentBatch);
                }
                $this->entityManager->persist($comp);

                $componentMaterialsForPublicCode[$componentMaterial->getId()] = $componentMaterial;
                if ($componentBatch) {
                    $componentBatchesForPublicCode[$componentBatch->getId()] = $componentBatch;
                }

                if ($isLinkedContainer) {
                    if ($linkedContainerFromComponent !== null) {
                        throw new MaterialComboCreateException(
                            'Nur ein Artikel kann als Referenz-Sack/Kiste der Kombination markiert werden',
                            422,
                        );
                    }
                    if ($componentBatch) {
                        $componentBatch->setIsContainer(true);
                        $linkedContainerFromComponent = $componentBatch;
                    } elseif ($mode === 'existing') {
                        throw new MaterialComboCreateException(sprintf(
                            'Komponente "%s": Referenz-Sack/Kiste benötigt eine Seriennummer aus dem Lager',
                            $componentMaterial->getName(),
                        ), 422);
                    } else {
                        throw new MaterialComboCreateException(sprintf(
                            'Komponente "%s": Referenz-Sack/Kiste konnte nicht erstellt werden',
                            $componentMaterial->getName(),
                        ), 422);
                    }
                } elseif ($isPhysicalCombo) {
                    $pendingLinkedContainerAllocations[] = [
                        'componentBatch' => $componentBatch,
                        'componentMaterial' => $componentMaterial,
                        'mode' => $mode,
                        'qty' => $qty,
                    ];
                }
            }

            if (!$isPhysicalCombo && $virtualStockComponentCount < 1) {
                throw new MaterialComboCreateException(
                    'Mindestens ein Teil aus dem Lager ist erforderlich',
                    422,
                );
            }

            $effectiveLinkedContainerBatch = $linkedContainerFromComponent ?? $linkedContainerBatch;
            if ($effectiveLinkedContainerBatch) {
                $comboMaterial->setLinkedContainerBatch($effectiveLinkedContainerBatch);
            }

            if ($isPhysicalCombo && $comboMainBatch) {
                if ($linkedContainerFromComponent) {
                    $rackId = isset($data['initial_rack_id']) && $data['initial_rack_id'] !== ''
                        ? (string) $data['initial_rack_id']
                        : null;
                    $slotId = isset($data['initial_slot_id']) && $data['initial_slot_id'] !== ''
                        ? (string) $data['initial_slot_id']
                        : null;
                    if (!$rackId || !$slotId) {
                        throw new MaterialComboCreateException(
                            'Für neuen Referenz-Sack/Kiste: Gestell und Fach sind erforderlich',
                            400,
                        );
                    }
                    $rack = $this->entityManager->getRepository(StorageRack::class)->find($rackId);
                    $slot = $this->entityManager->getRepository(StorageSlot::class)->find($slotId);
                    if (!$rack || $rack->getDepartmentId() !== $departmentId) {
                        throw new MaterialComboCreateException('initial_rack_id ist ungültig', 400);
                    }
                    if (!$slot || $slot->getRack()->getDepartmentId() !== $departmentId) {
                        throw new MaterialComboCreateException('initial_slot_id ist ungültig', 400);
                    }
                    $linkedContainerFromComponent->setRack($rack);
                    $linkedContainerFromComponent->setSlot($slot);
                    $this->linkedContainerAllocator->allocateBatchQtyToContainer(
                        $comboMainBatch,
                        $linkedContainerFromComponent,
                        1,
                        $departmentId,
                    );
                } else {
                    $this->allocateInitialPhysicalComboBatch($comboMainBatch, $departmentId, $data);
                }
            }

            if ($isPhysicalCombo && $effectiveLinkedContainerBatch) {
                $this->stock->lockItems(array_map(static fn (array $p): ?string => $p['componentMaterial']->getId(), $pendingLinkedContainerAllocations));
                foreach ($pendingLinkedContainerAllocations as $pending) {
                    $componentBatch = $pending['componentBatch'];
                    $componentMaterial = $pending['componentMaterial'];
                    $mode = $pending['mode'];
                    $qty = $pending['qty'];
                    if ($componentBatch) {
                        $this->linkedContainerAllocator->allocateBatchQtyToContainer(
                            $componentBatch,
                            $effectiveLinkedContainerBatch,
                            $componentBatch->getQty(),
                            $departmentId,
                        );
                    } elseif ($mode === 'existing') {
                        $this->linkedContainerAllocator->allocateComponentStockToLinkedContainer(
                            $componentMaterial,
                            $effectiveLinkedContainerBatch,
                            $qty,
                            $departmentId,
                        );
                        $this->comboPublicCodes->collectBatchesInContainer(
                            $effectiveLinkedContainerBatch,
                            $componentMaterial,
                            $componentBatchesForPublicCode,
                        );
                    }
                }
            }

            if ($effectiveLinkedContainerBatch) {
                $this->comboPublicCodes->ensureForLinkedContainer($effectiveLinkedContainerBatch, $actorUserId);
            } elseif ($isPhysicalCombo) {
                $this->publicCodeService->ensureMaterialPublicCode($comboMaterial, $actorUserId);
                if ($comboMainBatch && !$this->comboPublicCodes->shouldSkipBatch($comboMaterial, $comboMainBatch)) {
                    $this->publicCodeService->ensureBatchPublicCode($comboMainBatch, $actorUserId);
                }
            }
            $this->comboPublicCodes->ensureForComponents($componentMaterialsForPublicCode, $componentBatchesForPublicCode, $actorUserId);

            $this->entityManager->flush();
            $this->entityManager->commit();

            return $comboMaterial;
        } catch (\Exception $e) {
            if ($this->entityManager->getConnection()->isTransactionActive()) {
                $this->entityManager->rollback();
            }
            throw $e;
        }
    }

    private function allocateInitialPhysicalComboBatch(MaterialBatch $batch, string $departmentId, array $data): void
    {
        $containerBatchId = !empty($data['initial_container_batch_id']) ? (string) $data['initial_container_batch_id'] : null;
        $rackId = isset($data['initial_rack_id']) && $data['initial_rack_id'] !== '' ? (string) $data['initial_rack_id'] : null;
        $slotId = isset($data['initial_slot_id']) && $data['initial_slot_id'] !== '' ? (string) $data['initial_slot_id'] : null;

        if ($containerBatchId) {
            $containerBatch = $this->entityManager->getRepository(MaterialBatch::class)->find($containerBatchId);
            if (!$containerBatch || $containerBatch->getMaterialItem()->getDepartmentId() !== $departmentId) {
                throw new MaterialComboCreateException('initial_container_batch_id ist ungültig', 400);
            }
            $allocation = new BatchStorageAllocation();
            $allocation->setBatch($batch);
            $allocation->setContainerBatch($containerBatch);
            $allocation->setQty(1);
            $allocation->setDepartmentId($departmentId);
            $batch->addAllocation($allocation);
            $this->entityManager->persist($allocation);

            return;
        }

        if ($rackId && $slotId) {
            $rack = $this->entityManager->getRepository(StorageRack::class)->find($rackId);
            $slot = $this->entityManager->getRepository(StorageSlot::class)->find($slotId);
            if (!$rack || $rack->getDepartmentId() !== $departmentId) {
                throw new MaterialComboCreateException('initial_rack_id ist ungültig', 400);
            }
            if (!$slot || $slot->getRack()->getDepartmentId() !== $departmentId) {
                throw new MaterialComboCreateException('initial_slot_id ist ungültig', 400);
            }
            $batch->setRack($rack);
            $batch->setSlot($slot);

            return;
        }

        throw new MaterialComboCreateException(
            'Für physische Kombination: Gestell/Fach oder Kiste (initial_rack_id + initial_slot_id bzw. initial_container_batch_id) ist erforderlich',
            400,
        );
    }
}
