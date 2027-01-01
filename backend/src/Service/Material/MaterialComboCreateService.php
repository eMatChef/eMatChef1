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
    ) {
    }

    public function createFromRack(array $data): MaterialItem
    {
        $rackId = (string) ($data['rack_id'] ?? '');
        $name = trim((string) ($data['name'] ?? ''));
        $departmentId = (string) ($data['department_id'] ?? '');
        $materialType = $data['material_type'] ?? 'physical_combo';

        if (!$rackId || !$name || !$departmentId) {
            throw new MaterialComboCreateException('rack_id, name und department_id sind erforderlich', 400);
        }
        if (!in_array($materialType, ['physical_combo', 'virtual_combo'], true)) {
            $materialType = 'physical_combo';
        }

        $rack = $this->entityManager->getRepository(StorageRack::class)->find($rackId);
        if (!$rack || $rack->getDepartmentId() !== $departmentId) {
            throw new MaterialComboCreateException('Lagerplatz nicht gefunden oder gehört nicht zum Department', 404);
        }

        $department = $this->entityManager->getRepository(Department::class)->find($departmentId);
        if (!$department) throw new MaterialComboCreateException('Department nicht gefunden', 404);

        $conn = $this->entityManager->getConnection();
        $sql = "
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
        ";
        $rows = $conn->executeQuery($sql, ['rackId' => $rackId])->fetchAllAssociative();
        if (empty($rows)) {
            throw new MaterialComboCreateException('Lagerplatz ist leer – keine Materialien gefunden', 400);
        }

        try {
            $this->entityManager->beginTransaction();

            $comboMaterial = new MaterialItem();
            $comboMaterial->setDepartment($department);
            $comboMaterial->setName($name);
            $comboMaterial->setMaterialType($materialType);
            $comboMaterial->setTrackingType('serialized');
            $comboMaterial->setIsContainer(false);
            $comboMaterial->setComboStatus('draft');

            if (!empty($data['category_id'])) {
                $category = $this->entityManager->getRepository(Category::class)->find($data['category_id']);
                if ($category) $comboMaterial->setCategory($category);
            }
            if (!empty($data['storage_address_id'])) {
                $addr = $this->entityManager->getRepository(Address::class)->find($data['storage_address_id']);
                if ($addr && $addr->getDepartmentId() === $departmentId) $comboMaterial->setStorageAddress($addr);
            }

            $this->entityManager->persist($comboMaterial);

            if ($materialType === 'physical_combo') {
                $comboBatch = new MaterialBatch();
                $comboBatch->setMaterialItem($comboMaterial);
                $comboBatch->setIsInitial(true);
                $comboBatch->setBatchType('initial');
                $comboBatch->setAcquiredOn(new \DateTime($data['purchase_date'] ?? 'now'));
                $this->stock->receive($comboBatch, 1);
            }

            $sortOrder = 0;
            foreach ($rows as $row) {
                $componentMaterial = $this->entityManager->getRepository(MaterialItem::class)->find($row['material_id']);
                if (!$componentMaterial) continue;

                $tracking = $row['tracking_type'] ?? 'bulk';
                $qty = (int) $row['qty'];
                $assignmentMode = ($tracking === 'serialized') ? 'on_issue' : 'bulk';

                $comp = new MaterialComboComponent();
                $comp->setParentMaterial($comboMaterial);
                $comp->setComponentMaterial($componentMaterial);
                $comp->setQty($qty);
                $comp->setAssignmentMode($assignmentMode);
                $comp->setComponentRole($componentMaterial->getName());
                $comp->setSortOrder($sortOrder++);
                $this->entityManager->persist($comp);
            }

            $this->entityManager->flush();
            $this->entityManager->commit();

            return $comboMaterial;
        } catch (\Exception $e) {
            if ($this->entityManager->getConnection()->isTransactionActive()) {
                $this->entityManager->rollBack();
            }
            throw $e;
        }
    }

    public function createFromContainerBatch(array $data, ?string $actorUserId): MaterialItem
    {
        $containerBatchId = (string) ($data['container_batch_id'] ?? '');
        $name = trim((string) ($data['name'] ?? ''));
        $departmentId = (string) ($data['department_id'] ?? '');
        $materialType = $data['material_type'] ?? 'physical_combo';

        if (!$containerBatchId || !$name || !$departmentId) {
            throw new MaterialComboCreateException('container_batch_id, name und department_id sind erforderlich', 400);
        }
        if (!in_array($materialType, ['physical_combo', 'virtual_combo'], true)) {
            $materialType = 'physical_combo';
        }

        $containerBatch = $this->entityManager->getRepository(MaterialBatch::class)->find($containerBatchId);
        if (!$containerBatch || $containerBatch->getMaterialItem()->getDepartmentId() !== $departmentId) {
            throw new MaterialComboCreateException('Kiste nicht gefunden oder gehört nicht zum Department', 404);
        }

        $department = $this->entityManager->getRepository(Department::class)->find($departmentId);
        if (!$department) {
            throw new MaterialComboCreateException('Department nicht gefunden', 404);
        }

        $conn = $this->entityManager->getConnection();
        $sql = "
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
        ";
        $rows = $conn->executeQuery($sql, ['containerBatchId' => $containerBatchId])->fetchAllAssociative();
        if (empty($rows)) {
            throw new MaterialComboCreateException('Kiste ist leer – keine Materialien gefunden', 400);
        }

        try {
            $this->entityManager->beginTransaction();

            $comboMaterial = new MaterialItem();
            $comboMaterial->setDepartment($department);
            $comboMaterial->setName($name);
            $comboMaterial->setMaterialType($materialType);
            $comboMaterial->setTrackingType('serialized');
            $comboMaterial->setIsContainer(false);
            $comboMaterial->setComboStatus('draft');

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

            if ($materialType === 'physical_combo') {
                $comboMaterial->setLinkedContainerBatch($containerBatch);
            }

            $this->entityManager->persist($comboMaterial);

            $comboBatch = null;
            if ($materialType === 'physical_combo') {
                $comboBatch = new MaterialBatch();
                $comboBatch->setMaterialItem($comboMaterial);
                $comboBatch->setIsInitial(true);
                $comboBatch->setBatchType('initial');
                $comboBatch->setAcquiredOn(new \DateTime($data['purchase_date'] ?? 'now'));
                $this->stock->receive($comboBatch, 1);

                $allocRes = $this->allocateInitialPhysicalComboBatchInternal($comboBatch, $departmentId, $data);
                if ($allocRes !== null) {
                    $this->entityManager->rollBack();
                    throw $allocRes;
                }
            }

            $sortOrder = 0;
            foreach ($rows as $row) {
                $componentMaterial = $this->entityManager->getRepository(MaterialItem::class)->find($row['material_id']);
                if (!$componentMaterial) {
                    continue;
                }

                $tracking = $row['tracking_type'] ?? 'bulk';
                $qty = (int) $row['qty'];
                $assignmentMode = ($tracking === 'serialized') ? 'on_issue' : 'bulk';

                $comp = new MaterialComboComponent();
                $comp->setParentMaterial($comboMaterial);
                $comp->setComponentMaterial($componentMaterial);
                $comp->setQty($qty);
                $comp->setAssignmentMode($assignmentMode);
                $comp->setComponentRole($componentMaterial->getName());
                $comp->setSortOrder($sortOrder++);
                $this->entityManager->persist($comp);
            }

            $componentMaterialsForPublicCode = [];
            $componentBatchesForPublicCode = [];
            foreach ($rows as $row) {
                $componentMaterial = $this->entityManager->getRepository(MaterialItem::class)
                    ->find($row['material_id']);
                if (!$componentMaterial) {
                    continue;
                }
                $componentMaterialsForPublicCode[$componentMaterial->getId()] = $componentMaterial;
                $this->collectComponentBatchesFromLinkedContainer(
                    $containerBatch,
                    $componentMaterial,
                    $componentBatchesForPublicCode,
                );
            }

            $actorId = $actorUserId;
            if ($materialType === 'physical_combo') {
                $this->ensureLinkedContainerBatchPublicCodes($containerBatch, $actorId);
            }
            $this->ensureComboComponentPublicCodes($componentMaterialsForPublicCode, $componentBatchesForPublicCode, $actorId);

            $this->entityManager->flush();
            $this->entityManager->commit();

            return $comboMaterial;
        } catch (\Exception $e) {
            if ($this->entityManager->getConnection()->isTransactionActive()) {
                $this->entityManager->rollBack();
            }
            throw $e;
        }
    }

    public function createManual(array $data, ?string $actorUserId): MaterialItem
    {
        $name = trim((string) ($data['name'] ?? ''));
        $departmentId = (string) ($data['department_id'] ?? '');
        $materialType = $data['material_type'] ?? 'physical_combo';
        $components = $data['components'] ?? [];

        if (!$name || !$departmentId) {
            throw new MaterialComboCreateException('name und department_id sind erforderlich', 400);
        }
        if (!in_array($materialType, ['physical_combo', 'virtual_combo'], true)) {
            $materialType = 'physical_combo';
        }
        if (!is_array($components) || count($components) < 2) {
            throw new MaterialComboCreateException('Mindestens zwei Komponenten sind erforderlich', 400);
        }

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

            $comboMaterial = new MaterialItem();
            $comboMaterial->setDepartment($department);
            $comboMaterial->setName($name);
            $comboMaterial->setMaterialType($materialType);
            $comboMaterial->setTrackingType('serialized');
            $comboMaterial->setIsContainer(false);
            $comboMaterial->setComboStatus('draft');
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
                    $this->entityManager->rollback();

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
                        $this->entityManager->rollback();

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
                        $this->entityManager->rollback();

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
                        $this->entityManager->rollback();

                        throw new MaterialComboCreateException('initial_rack_id ist ungültig', 400);
                    }
                    if (!$slot || $slot->getRack()->getDepartmentId() !== $departmentId) {
                        $this->entityManager->rollback();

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
                    $allocRes = $this->allocateInitialPhysicalComboBatchInternal($comboMainBatch, $departmentId, $data);
                    if ($allocRes !== null) {
                        $this->entityManager->rollback();

                        throw $allocRes;
                    }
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
                        $this->collectComponentBatchesFromLinkedContainer(
                            $effectiveLinkedContainerBatch,
                            $componentMaterial,
                            $componentBatchesForPublicCode,
                        );
                    }
                }
            }

            $actorId = $actorUserId;
            if ($effectiveLinkedContainerBatch) {
                $this->ensureLinkedContainerBatchPublicCodes($effectiveLinkedContainerBatch, $actorId);
            } elseif ($isPhysicalCombo) {
                $this->publicCodeService->ensureMaterialPublicCode($comboMaterial, $actorId);
                if ($comboMainBatch && !$this->shouldSkipBatchPublicCode($comboMaterial, $comboMainBatch)) {
                    $this->publicCodeService->ensureBatchPublicCode($comboMainBatch, $actorId);
                }
            }
            $this->ensureComboComponentPublicCodes($componentMaterialsForPublicCode, $componentBatchesForPublicCode, $actorId);

            $this->entityManager->flush();
            $this->entityManager->commit();

            return $comboMaterial;
        } catch (\RuntimeException $e) {
            if ($this->entityManager->getConnection()->isTransactionActive()) {
                $this->entityManager->rollback();
            }
            throw $e;
        } catch (\Exception $e) {
            if ($this->entityManager->getConnection()->isTransactionActive()) {
                $this->entityManager->rollback();
            }
            throw $e;
        }
    }

    private function allocateInitialPhysicalComboBatchInternal(MaterialBatch $batch, string $departmentId, array $data): ?MaterialComboCreateException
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

            return null;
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

            return null;
        }

        return new MaterialComboCreateException(
            'Für physische Kombination: Gestell/Fach oder Kiste (initial_rack_id + initial_slot_id bzw. initial_container_batch_id) ist erforderlich',
            400,
        );
    }

    private function ensureComboComponentPublicCodes(
        array $componentMaterials,
        array $componentBatches,
        ?string $actorUserId,
    ): void {
        foreach ($componentMaterials as $mat) {
            $this->publicCodeService->ensureMaterialPublicCode($mat, $actorUserId);
        }
        foreach ($componentBatches as $batch) {
            $mat = $batch->getMaterialItem();
            if ($mat === null || $this->shouldSkipBatchPublicCode($mat, $batch)) {
                continue;
            }
            $this->publicCodeService->ensureBatchPublicCode($batch, $actorUserId);
        }
    }
    private function collectComponentBatchesFromLinkedContainer(
        MaterialBatch $containerBatch,
        MaterialItem $componentMaterial,
        array &$componentBatchesForPublicCode,
    ): void {
        foreach ($this->findComponentBatchEntitiesInContainer($containerBatch->getId(), $componentMaterial->getId()) as $batch) {
            $componentBatchesForPublicCode[$batch->getId()] = $batch;
        }
    }
    private function findComponentBatchEntitiesInContainer(string $containerBatchId, string $componentMaterialId): array
    {
        $conn = $this->entityManager->getConnection();
        $sql = "
            SELECT DISTINCT b.id
            FROM batch_storage_allocation a
            INNER JOIN material_batch b ON a.batch_id = b.id
            WHERE a.container_batch_id = :containerId
              AND b.material_item_id = :materialId
              AND b.status = 'active'
        ";
        $ids = $conn->executeQuery($sql, [
            'containerId' => $containerBatchId,
            'materialId' => $componentMaterialId,
        ])->fetchFirstColumn();

        $repo = $this->entityManager->getRepository(MaterialBatch::class);
        $result = [];
        foreach ($ids as $id) {
            $batch = $repo->find($id);
            if ($batch !== null) {
                $result[] = $batch;
            }
        }

        return $result;
    }
    private function ensureLinkedContainerBatchPublicCodes(MaterialBatch $linkedBatch, ?string $actorUserId): void
    {
        $sackMaterial = $linkedBatch->getMaterialItem();
        if ($sackMaterial === null) {
            throw new \RuntimeException('Referenz-Sack/Kiste: Material nicht gefunden');
        }
        $this->publicCodeService->ensureMaterialPublicCode($sackMaterial, $actorUserId);
        if (!$this->shouldSkipBatchPublicCode($sackMaterial, $linkedBatch)) {
            $this->publicCodeService->ensureBatchPublicCode($linkedBatch, $actorUserId);
        }
    }
    private function shouldSkipBatchPublicCode(MaterialItem $material, MaterialBatch $batch): bool
    {
        return $material->getTrackingType() === 'serialized'
            && trim((string) $batch->getSerialNumber()) === '';
    }
}
