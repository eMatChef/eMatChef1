<?php

declare(strict_types=1);

namespace App\Service\Bootstrap;

use App\Entity\AccountingBooking;
use App\Entity\AccountingBudgetLine;
use App\Entity\AccountingCostCenter;
use App\Entity\Activity;
use App\Entity\ActivityItem;
use App\Entity\Address;
use App\Entity\Category;
use App\Entity\Department;
use App\Entity\Group;
use App\Entity\InventoryTask;
use App\Entity\InventoryTaskLine;
use App\Entity\MaterialBatch;
use App\Entity\MaterialComboComponent;
use App\Entity\MaterialItem;
use App\Entity\PrintTaskItem;
use App\Entity\PublicFoundItemMessage;
use App\Entity\RepairOrder;
use App\Entity\StorageRack;
use App\Entity\StorageSlot;
use App\Entity\SupplierCompany;
use App\Entity\User;
use App\Entity\WorkshopTicket;
use App\Service\Accounting\AccountingCostCenterBootstrapService;
use App\Service\Activity\ActivityNumberService;
use App\Service\Demo\DemoStableCodes;
use App\Service\Demo\Organisation\ManagedSeedApplier;
use App\Service\Demo\Organisation\ManagedSpec;
use App\Service\Demo\Organisation\SyncReport;
use App\Service\Demo\Scenario\DemoScenarioException;
use App\Service\Demo\Scenario\SeedContext;
use App\Service\Material\MaterialStockService;
use App\Service\Public\PublicCodeService;
use App\Service\Supplier\SupplierFavoriteService;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Inventar des normalen Demo-Departments aus `data/seeds/dev-demo/department-inventory.json`: Lagerort, Kontakte (Lieferanten,
 * Treffpunkt, Lagerplatz, Rechnungsadresse), Kategorien, Regale und Fächer, Material mit Ausgangsbestand (Mengen oder
 * Seriennummern, Lieferant an der Charge), Kombos, Aufgaben (Inventuren, Druckkorb, Fundmeldungen), Werkstatt-Fälle, Buchhaltung
 * (Standard-Kostenstellen, Budget, Buchungen) und Reservationen an den Beispiel-Aktivitäten
 * ({@see DemoDepartmentActivitySeedService}) in den Zuständen Entwurf, Eingereicht und Genehmigt. Spätere Zustände bleiben ohne
 * Materialzeilen, weil dort Packaufträge dazugehören würden, die der Seed nicht erfindet.
 *
 * Alles läuft über den Seed-Ledger (`<szenario>:inventar:…`) mit stabilen QR-Codes; von Hand Geändertes bleibt, Gelöschtes kommt
 * beim nächsten Sync wieder. Der Seed bucht keine Bewegungen.
 */
class DemoDepartmentInventorySeedService
{
    public const FILE = __DIR__ . '/../../../data/seeds/dev-demo/department-inventory.json';
    private const RESERVED_STATUSES = [Activity::STATUS_DRAFT => 'requested', Activity::STATUS_SUBMITTED => 'requested', Activity::STATUS_APPROVED => 'confirmed'];
    private const ACQUIRED_ON = '2026-08-15';

    /** @var array<string, mixed>|null */
    private ?array $def = null;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private ManagedSeedApplier $applier,
        private PublicCodeService $publicCodes,
        private DemoDepartmentActivitySeedService $activities,
        private AccountingCostCenterBootstrapService $costCenterBootstrap,
        private SupplierFavoriteService $supplierFavorites,
        private MaterialStockService $stock,
        private ActivityNumberService $numbers,
        private string $file = self::FILE,
    ) {
    }

    /** @return list<string> */
    public function expectedSeedKeys(string $scenarioKey): array
    {
        return array_map(static fn (string $k): string => $scenarioKey . ':inventar:' . $k, array_keys($this->plan()));
    }

    /** @return list<string> */
    public function verifyScenario(SeedContext $context): array
    {
        $violations = [];
        foreach ($this->plan() as $key => $class) {
            $seedKey = $context->scenarioKey() . ':inventar:' . $key;
            $record = $context->findRecord($seedKey);
            if ($record === null) {
                $violations[] = sprintf('Seed-Eintrag «%s» fehlt (Sync ergänzt ihn).', $seedKey);
            } elseif ($this->entityManager->find($class, $record->getEntityId()) === null) {
                $violations[] = sprintf('Datensatz zu «%s» existiert nicht mehr (Sync legt ihn neu an).', $seedKey);
            }
        }

        return $violations;
    }

    public function sync(SeedContext $context, SyncReport $report, string $version): void
    {
        $def = $this->def();
        $department = $context->requireDepartment();
        $sk = $context->scenarioKey();
        $p = $sk . ':inventar:';

        $storage = $this->address($context, $report, $p . 'lager', $department, 'storage', true, $def['storage'], $version);
        if ($storage instanceof Address) {
            $this->code(PublicCodeService::ENTITY_STORAGE_ADDRESS, (string) $storage->getId(), $department, $sk, $p . 'lager', false);
        }
        $contacts = [];
        foreach ($def['contacts'] as $c) {
            $contacts[$c['key']] = $this->address($context, $report, $p . 'kontakt:' . $c['key'], $department, $c['type'], false, $c, $version);
        }

        $categories = [];
        // Baum der Kategorievorlage (frontend/src/config/standardCategoryTemplates.ts), Hauptkategorien vor ihren Unterkategorien
        foreach ($def['categories'] as $i => $c) {
            $parent = isset($c['parent']) ? ($categories[$c['parent']] ?? null) : null;
            $categories[$c['key']] = $this->ensure($context, $report, $p . 'kategorie:' . $c['key'], Category::class, $version,
                static fn (): Category => (new Category())->setDepartment($department),
                ['name' => $c['name'], 'sort' => $i * 10] + ($parent instanceof Category ? ['parent' => $parent->getId()] : []),
                // parent nur wenn gesetzt, damit der gespeicherte Vergleichswert früherer Syncs gültig bleibt
                static fn (Category $e): array => ['name' => $e->getName(), 'sort' => $e->getSortOrder()] + ($e->getParentId() !== null ? ['parent' => $e->getParentId()] : []),
                function (Category $e, array $d): void {
                    $e->setName($d['name'])->setSortOrder($d['sort'])->setParent(isset($d['parent']) ? $this->entityManager->find(Category::class, $d['parent']) : null);
                },
            );
        }

        $slots = [];
        foreach ($def['racks'] as $i => $r) {
            $rackKey = $p . 'regal:' . $r['key'];
            $rack = $this->ensure($context, $report, $rackKey, StorageRack::class, $version,
                static function () use ($department, $storage): StorageRack {
                    $e = (new StorageRack())->setDepartment($department);
                    if ($storage instanceof Address) {
                        $e->setStorageAddress($storage);
                    }

                    return $e;
                },
                ['name' => $r['name'], 'sort' => $i, 'active' => true],
                static fn (StorageRack $e): array => ['name' => $e->getName(), 'sort' => $e->getSortOrder(), 'active' => $e->getIsActive()],
                static function (StorageRack $e, array $d): void { $e->setName($d['name'])->setSortOrder($d['sort'])->setIsActive($d['active']); },
            );
            if (!$rack instanceof StorageRack) {
                continue;
            }
            $this->code(PublicCodeService::ENTITY_STORAGE_RACK, (string) $rack->getId(), $department, $sk, $rackKey, false);
            foreach ($r['slots'] as $j => $name) {
                $slotKey = $p . 'fach:' . $r['key'] . ':' . ($j + 1);
                $slot = $this->ensure($context, $report, $slotKey, StorageSlot::class, $version,
                    static fn (): StorageSlot => (new StorageSlot())->setRack($rack),
                    ['name' => $name, 'sort' => $j, 'active' => true],
                    static fn (StorageSlot $e): array => ['name' => $e->getName(), 'sort' => $e->getSortOrder(), 'active' => $e->getIsActive()],
                    static function (StorageSlot $e, array $d): void { $e->setName($d['name'])->setSortOrder($d['sort'])->setIsActive($d['active']); },
                );
                if ($slot instanceof StorageSlot) {
                    $slots[$r['key'] . '/' . ($j + 1)] = $slot;
                    $this->code(PublicCodeService::ENTITY_STORAGE_SLOT, (string) $slot->getId(), $department, $sk, $slotKey, false);
                }
            }
        }

        $materials = [];
        $batches = [];
        foreach ([...$def['materials'], ...$def['combos']] as $m) {
            $material = $this->material($context, $report, $p, $department, $m, $categories[$m['category']] ?? null, $storage, $version);
            if (!$material instanceof MaterialItem) {
                continue;
            }
            $materials[$m['key']] = $material;
            $slot = isset($m['slot']) ? ($slots[$m['slot']] ?? null) : null;
            $supplier = isset($m['supplier']) ? ($contacts[$m['supplier']] ?? null) : null;
            $owner = isset($m['owner']) ? ($contacts[$m['owner']] ?? null) : null;
            foreach ($this->batchesOf($m) as $suffix => $b) {
                $batches[$m['key'] . $suffix] = $this->batch($context, $report, $p . 'bestand:' . $m['key'] . $suffix, $material, $b + ['supplier' => $supplier?->getId(), 'owner' => $owner?->getId()], $slot, $department, $sk, $version);
            }
        }

        foreach ($def['combos'] as $combo) {
            $parent = $materials[$combo['key']] ?? null;
            foreach ($combo['parts'] as $n => $entry) {
                [$partKey, $qty] = $entry;
                $part = $materials[$partKey] ?? null;
                $partBatch = isset($entry[2]) ? ($batches[$partKey . ':' . strtolower($entry[2])] ?? null) : null;
                if (!$parent instanceof MaterialItem || !$part instanceof MaterialItem) {
                    continue;
                }
                $this->ensure($context, $report, $p . 'kombo:' . $combo['key'] . ':teil:' . ($n + 1), MaterialComboComponent::class, $version,
                    static fn (): MaterialComboComponent => (new MaterialComboComponent())->setParentMaterial($parent)->setComponentMaterial($part)
                        ->setComponentRole($part->getName())->setSortOrder($n)
                        ->setComponentBatch($partBatch)
                        ->setAssignmentMode($partBatch !== null ? 'fixed' : ($part->getTrackingType() === 'serialized' ? 'on_issue' : 'bulk')),
                    ['qty' => (int) $qty],
                    static fn (MaterialComboComponent $e): array => ['qty' => $e->getQty()],
                    static function (MaterialComboComponent $e, array $d): void { $e->setQty($d['qty']); },
                );
            }
        }

        $this->reservations($context, $report, $p, $materials, $version);
        $this->tasks($context, $report, $p, $department, $materials, $batches, $slots, $version);
        $this->workshop($context, $report, $p, $department, $materials, $batches, $version);
        $this->supplierFavorites($department);
        $this->accounting($context, $report, $p, $department, $materials, $version);
        $this->joint($context, $report, $p, $version);
        $this->entityManager->flush();
    }

    /** Seed-Schlüssel (ohne Präfix) einer gemeinsamen bzw. Gruppen-Aktivität; die Zeitleiste findet sie darüber. */
    public static function jointActivityKey(string $key): string
    {
        return 'gemeinsam:' . $key;
    }

    /**
     * Partner-Department (Gruppe, Lagerort, Material). Die Aktivitäten aus `jointActivities` legt die Zeitleiste an
     * ({@see createJointActivity()}); der Sync ergänzt hier nur eine angelegte, inzwischen gelöschte Aktivität.
     */
    private function joint(SeedContext $context, SyncReport $report, string $p, string $version): void
    {
        $def = $this->def();
        $partnerDef = $def['partner'];
        $partnerRecord = $context->findRecord($context->scenarioKey() . ':department:' . $partnerDef['department']);
        $partner = $partnerRecord !== null ? $this->entityManager->find(Department::class, $partnerRecord->getEntityId()) : null;
        if (!$partner instanceof Department) {
            $report->warnings[] = sprintf('Partner-Department «%s» fehlt; gemeinsame Aktivitäten übersprungen.', $partnerDef['department']);

            return;
        }
        $pp = $p . 'partner:';
        $this->ensure($context, $report, $pp . 'gruppe:' . $partnerDef['group']['key'], Group::class, $version,
            static fn (): Group => (new Group())->setDepartment($partner),
            ['name' => $partnerDef['group']['name']],
            static fn (Group $e): array => ['name' => $e->getName()],
            static function (Group $e, array $d): void { $e->setName($d['name']); },
        );
        $storage = $this->address($context, $report, $pp . 'lager', $partner, 'storage', true, $partnerDef['storage'], $version);
        $category = $this->ensure($context, $report, $pp . 'kategorie:' . $partnerDef['category']['key'], Category::class, $version,
            static fn (): Category => (new Category())->setDepartment($partner),
            ['name' => $partnerDef['category']['name'], 'sort' => 0],
            static fn (Category $e): array => ['name' => $e->getName(), 'sort' => $e->getSortOrder()],
            static function (Category $e, array $d): void { $e->setName($d['name'])->setSortOrder($d['sort']); },
        );
        foreach ($partnerDef['materials'] as $m) {
            $material = $this->material($context, $report, $pp, $partner, $m, $category, $storage, $version);
            if ($material instanceof MaterialItem) {
                $this->batch($context, $report, $pp . 'bestand:' . $m['key'], $material, $this->batchesOf($m)[''] + ['supplier' => null, 'owner' => null], null, $partner, $context->scenarioKey(), $version);
            }
        }

        foreach ($def['jointActivities'] as $a) {
            $record = $context->findRecord($p . self::jointActivityKey($a['key']));
            if ($record !== null && $this->entityManager->find(Activity::class, $record->getEntityId()) === null) {
                $this->createJointActivity($context, $report, $a['key'], $version);
            }
        }
    }

    /** @return array<string, array{name: string, start: string, end: string}> Name und Zeitraum der Aktivitäten der Zeitleiste, je Schlüssel */
    public function jointActivityPeriods(): array
    {
        return array_map(static fn (array $a): array => ['name' => $a['name'], 'start' => $a['start'], 'end' => $a['end']], array_column($this->def()['jointActivities'], null, 'key'));
    }

    /**
     * Legt eine Aktivität aus `jointActivities` samt Materialzeilen an (Status «genehmigt»; der Zeitleisten-Schritt «create» setzt sie
     * danach auf «Entwurf»). Mit `partner` ist das Partner-Department eingeladen (angenommen, mit Gruppe) und Material aus beiden
     * Departments dabei (Partner-Zeilen mit dem Partner als Einreicher).
     */
    public function createJointActivity(SeedContext $context, SyncReport $report, string $key, string $version): Activity
    {
        $def = $this->def();
        $department = $context->requireDepartment();
        $p = $context->scenarioKey() . ':inventar:';
        $n = array_search($key, array_column($def['jointActivities'], 'key'), true);
        if ($n === false) {
            throw new DemoScenarioException(sprintf('Demo-Inventar: Aktivität «%s» fehlt unter jointActivities.', $key));
        }
        $a = $def['jointActivities'][$n];
        $owner = $this->activities->userFor($a['responsible'] ?? 'matwart');
        $seedKey = $p . self::jointActivityKey($key);
        $group = isset($a['group']) ? $this->seeded($context, $context->scenarioKey() . ':group:' . $a['group'], Group::class) : null;
        $partner = $this->seeded($context, $context->scenarioKey() . ':department:' . $def['partner']['department'], Department::class);
        $partnerGroup = $this->seeded($context, $p . 'partner:gruppe:' . $def['partner']['group']['key'], Group::class);
        $invites = ($a['partner'] ?? false) && $partner !== null && $partnerGroup !== null ? [[
            'id' => $partner->getId(), 'name' => $partner->getName(), 'organisation_name' => '', 'status' => 'accepted',
            'invited_at' => '2027-03-06T10:00:00+01:00', 'decided_at' => '2027-03-08T19:30:00+01:00', 'decided_by_user_id' => null,
            'group_id' => $partnerGroup->getId(), 'group_name' => $partnerGroup->getName(),
        ]] : null;
        $activity = $this->ensure($context, $report, $seedKey, Activity::class, $version,
            function () use ($department, $owner, $n): Activity {
                $e = (new Activity())->setDepartment($department);
                $this->numbers->assign($e, 101 + $n);
                if ($owner instanceof User) {
                    $e->setCreatedByUser($owner);
                    $e->setResponsibleUser($owner);
                }

                return $e;
            },
            [
                'name' => $a['name'], 'type' => $a['type'], 'status' => Activity::STATUS_APPROVED, 'start' => $a['start'], 'end' => $a['end'],
                'group' => $group?->getId(), 'invites' => $invites,
            ],
            static fn (Activity $e): array => [
                'name' => $e->getName(), 'type' => $e->getType(), 'status' => $e->getStatus(), 'start' => $e->getUsageStart()?->format('Y-m-d H:i:s'),
                'end' => $e->getUsageEnd()?->format('Y-m-d H:i:s'), 'group' => $e->getGroupId(), 'invites' => $e->getInvitedDepartments(),
            ],
            static function (Activity $e, array $d) use ($group): void {
                $e->setName($d['name'])->setType($d['type'])->setStatus($d['status'])
                    ->setUsageStart(new \DateTime($d['start']))->setUsageEnd(new \DateTime($d['end']))->setGroup($group);
                $e->setInvitedDepartments($d['invites']);
            },
        );
        if (!$activity instanceof Activity) {
            throw new DemoScenarioException(sprintf('Demo-Inventar: Aktivität «%s» liess sich nicht anlegen.', $key));
        }
        $this->entityManager->flush();
        $this->code(PublicCodeService::ENTITY_ACTIVITY, (string) $activity->getId(), $department, $context->scenarioKey(), $seedKey, true);
        foreach ($a['items'] as [$materialKey, $qty]) {
            $material = $this->jointMaterial($context, $materialKey);
            if ($material === null) {
                continue;
            }
            $submitter = $partner !== null && $material->getDepartmentId() === $partner->getId() ? $partner : $department;
            $this->ensure($context, $report, $seedKey . ':' . str_replace(':', '.', $materialKey), ActivityItem::class, $version,
                static fn (): ActivityItem => (new ActivityItem())->setActivity($activity)->setMaterialItem($material)->setSubmitterDepartment($submitter)
                    ->setIsConsumable($material->countsAsConsumableForActivity())->setCreatedByUser($activity->getCreatedByUser())->setStatus('confirmed'),
                ['qty' => (int) $qty],
                static fn (ActivityItem $e): array => ['qty' => $e->getQuantity()],
                static function (ActivityItem $e, array $d): void { $e->setQuantity($d['qty']); },
            );
        }
        $this->entityManager->flush();
        $activity->setItemCount(\count($this->entityManager->getRepository(ActivityItem::class)->findBy(['activityId' => $activity->getId(), 'parentActivityItemId' => null])));

        return $activity;
    }

    /** Material einer Zeile aus `jointActivities` («sued:<key>» = Partner); null, wenn der Seed es (noch) nicht angelegt hat. */
    public function jointMaterial(SeedContext $context, string $materialKey): ?MaterialItem
    {
        $prefix = $this->def()['partner']['prefix'] . ':';
        $key = str_starts_with($materialKey, $prefix) ? 'partner:material:' . substr($materialKey, \strlen($prefix)) : 'material:' . $materialKey;

        return $this->seeded($context, $context->scenarioKey() . ':inventar:' . $key, MaterialItem::class);
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T|null
     */
    private function seeded(SeedContext $context, string $seedKey, string $class): ?object
    {
        $record = $context->findRecord($seedKey);

        return $record !== null ? $this->entityManager->find($class, $record->getEntityId()) : null;
    }

    /**
     * Werkstatt-Fälle an Material bzw. Seriennummer, je ein Fall pro Arbeitsweise und Stand (offen, intern in Arbeit, extern mit
     * Offerte, Kontrolle, erledigt); zwei externe Fälle stecken im Reparaturauftrag an «Demo Lieferant».
     *
     * @param array<string, MaterialItem>       $materials
     * @param array<string, MaterialBatch|null> $batches
     */
    private function workshop(SeedContext $context, SyncReport $report, string $p, Department $department, array $materials, array $batches, string $version): void
    {
        $order = $this->repairOrder($context, $report, $p, $department, $version);
        $templateKeys = array_column($this->def()['materials'], 'repairTemplate', 'key');
        foreach ($this->def()['workshop'] as $w) {
            $material = $materials[$w['material']] ?? null;
            $batch = isset($w['serial']) ? ($batches[$w['material'] . ':' . strtolower($w['serial'])] ?? null) : null;
            if (!$material instanceof MaterialItem) {
                continue;
            }
            $user = isset($w['assigned']) ? $this->activities->userFor($w['assigned']) : null;
            $repair = [];
            if (isset($w['checklist'])) {
                $repair['checklist'] = [
                    'template_key' => $templateKeys[$w['material']], 'scope' => 'partial', 'active_section_key' => null, 'marker_ids' => [],
                    'items' => array_map(static fn (int $n): array => ['quantity' => $n], $w['checklist']), 'notes' => '',
                ];
            }
            if (($w['inRepairOrder'] ?? false) && $order instanceof RepairOrder) {
                $repair['order'] = $order->getId();
            }
            $this->ensure($context, $report, $p . 'werkstatt:' . $w['key'], WorkshopTicket::class, $version,
                static fn (): WorkshopTicket => (new WorkshopTicket())->setDepartment($department)->setMaterialItem($material)->setMaterialBatch($batch),
                [
                    'title' => $w['title'], 'description' => $w['description'], 'type' => $w['type'], 'priority' => $w['priority'], 'status' => $w['status'],
                    'strategy' => $w['strategy'], 'phase' => $w['phase'] ?? null, 'quantity' => $w['quantity'] ?? null, 'assigned' => $user?->getId(),
                    'estimated' => isset($w['estimated']) ? number_format((float) $w['estimated'], 2, '.', '') : null,
                    'actual' => isset($w['actual']) ? number_format((float) $w['actual'], 2, '.', '') : null,
                    'started' => $w['started'] ?? null, 'completed' => $w['completed'] ?? null, 'resolution' => $w['resolution'] ?? null,
                ] + $repair,
                static fn (WorkshopTicket $e): array => [
                    'title' => $e->getTitle(), 'description' => $e->getDescription(), 'type' => $e->getType(), 'priority' => $e->getPriority(), 'status' => $e->getStatus(),
                    'strategy' => $e->getStrategy(), 'phase' => $e->getPhase(), 'quantity' => $e->getAffectedQuantity(), 'assigned' => $e->getAssignedToUserId(),
                    'estimated' => $e->getEstimatedCost(), 'actual' => $e->getActualCost(), 'started' => $e->getStartedAt()?->format('Y-m-d H:i:s'),
                    'completed' => $e->getCompletedAt()?->format('Y-m-d H:i:s'), 'resolution' => $e->getResolutionNotes(),
                ] + ($e->getRepairChecklist() !== null ? ['checklist' => $e->getRepairChecklist()] : [])
                    + ($e->getRepairOrder() !== null ? ['order' => $e->getRepairOrder()->getId()] : []),
                function (WorkshopTicket $e, array $d): void {
                    $e->setTitle($d['title'])->setDescription($d['description'])->setType($d['type'])->setPriority($d['priority'])->setStatus($d['status'])
                        ->setStrategy($d['strategy'])->setPhase($d['phase'])->setAffectedQuantity($d['quantity'])
                        ->setAssignedToUser($d['assigned'] !== null ? $this->entityManager->find(User::class, $d['assigned']) : null)
                        ->setEstimatedCost($d['estimated'])->setActualCost($d['actual'])
                        ->setStartedAt($d['started'] !== null ? new \DateTime($d['started']) : null)
                        ->setCompletedAt($d['completed'] !== null ? new \DateTime($d['completed']) : null)->setResolutionNotes($d['resolution'])
                        ->setRepairChecklist($d['checklist'] ?? null);
                    $order = isset($d['order']) ? $this->entityManager->find(RepairOrder::class, $d['order']) : null;
                    $e->setRepairOrder($order);
                    if ($order instanceof RepairOrder) {
                        $e->setAssignedToSupplierCompany($order->getSupplierCompany());
                    }
                },
            );
        }
    }

    /** Auftrag an «Demo Lieferant», der wegen der Schätzung über dem Kostendach auf die Freigabe des Vereins wartet. */
    private function repairOrder(SeedContext $context, SyncReport $report, string $p, Department $department, string $version): ?object
    {
        $def = $this->def()['repairOrder'];

        return $this->ensure($context, $report, $p . 'reparaturauftrag', RepairOrder::class, $version,
            function () use ($department): RepairOrder {
                $order = new RepairOrder($department, $this->demoSupplier(), $this->activities->userFor('matwart'));
                $order->transition('department', RepairOrder::STATUS_SUBMITTED);
                $order->transition('supplier', RepairOrder::STATUS_RECEIVED);
                $order->transition('supplier', RepairOrder::STATUS_IN_PROGRESS);

                return $order;
            },
            [
                'status' => RepairOrder::STATUS_QUOTE_NEEDED, 'company' => $this->demoSupplier()?->getId(), 'delivery' => $def['delivery'], 'note' => $def['note'],
                'cap' => number_format((float) $def['costCap'], 2, '.', ''), 'estimated' => number_format((float) $def['estimatedTotal'], 2, '.', ''),
            ],
            static fn (RepairOrder $e): array => [
                'status' => $e->getStatus(), 'company' => $e->getSupplierCompany()?->getId(), 'delivery' => $e->getDeliveryMethod(), 'note' => $e->getNote(),
                'cap' => $e->getCostCap(), 'estimated' => $e->getEstimatedTotal(),
            ],
            function (RepairOrder $e, array $d): void {
                $e->setSupplierCompany($this->demoSupplier())->setDeliveryMethod($d['delivery'])->setNote($d['note'])->setCostCap($d['cap']);
                // shortcut: ein zurückgesendeter, abgeschlossener oder stornierter Auftrag bleibt so (kein Rückweg in RepairOrder), erst nötig, wenn die Demo ihn zurückspielen soll
                if (\in_array($e->getStatus(), [RepairOrder::STATUS_IN_PROGRESS, RepairOrder::STATUS_QUOTE_NEEDED], true)) {
                    $e->applyEstimate($d['estimated']);
                }
            },
        );
    }

    private function demoSupplier(): ?SupplierCompany
    {
        return $this->entityManager->getRepository(SupplierCompany::class)->findOneBy(['manufacturerKey' => DemoSupplierSeedService::MANUFACTURER_KEY]);
    }

    /** Demo-Abteilung und «Demo Lieferant» sind gegenseitig Favoriten (reparaturen-firmen.md, 4.1); idempotent. */
    private function supplierFavorites(Department $department): void
    {
        $company = $this->demoSupplier();
        if (!$company instanceof SupplierCompany) {
            return;
        }
        $this->supplierFavorites->setDepartmentFavorite((string) $department->getId(), (string) $company->getId(), true, null);
        $this->supplierFavorites->setSupplierFavorite((string) $company->getId(), (string) $department->getId(), true, null);
    }

    /**
     * Buchhaltung: Standard-Kostenstellen (wie bei jedem neuen Department), Budget für ein Jahr und Buchungen mit Material- oder
     * Gruppenbezug, darunter eine offene Lieferantenrechnung.
     *
     * @param array<string, MaterialItem> $materials
     */
    private function accounting(SeedContext $context, SyncReport $report, string $p, Department $department, array $materials, string $version): void
    {
        $def = $this->def()['accounting'];
        $this->costCenterBootstrap->ensureDefaultCostCenters($this->entityManager, $department);
        $this->entityManager->flush();
        $centers = [];
        foreach (AccountingCostCenterBootstrapService::COST_CENTERS as $key => $cc) {
            $centers[$key] = $this->entityManager->getRepository(AccountingCostCenter::class)->findOneBy(['department' => $department, 'name' => $cc['name']]);
        }
        foreach ($def['budget'] as $ccKey => $amount) {
            $center = $centers[$ccKey] ?? null;
            if (!$center instanceof AccountingCostCenter) {
                continue;
            }
            $this->ensure($context, $report, $p . 'budget:' . $def['budgetYear'] . ':' . $ccKey, AccountingBudgetLine::class, $version,
                static fn (): AccountingBudgetLine => (new AccountingBudgetLine())->setDepartment($department)->setCostCenter($center)->setCalendarYear((int) $def['budgetYear']),
                ['amount' => number_format((float) $amount, 2, '.', '')],
                static fn (AccountingBudgetLine $e): array => ['amount' => $e->getAmountChf()],
                static function (AccountingBudgetLine $e, array $d): void { $e->setAmountChf($d['amount']); },
            );
        }
        foreach ($def['bookings'] as $b) {
            $center = $centers[$b['costCenter']] ?? null;
            if (!$center instanceof AccountingCostCenter) {
                continue;
            }
            $groupRecord = isset($b['group']) ? $context->findRecord($context->scenarioKey() . ':group:' . $b['group']) : null;
            $group = $groupRecord !== null ? $this->entityManager->find(Group::class, $groupRecord->getEntityId()) : null;
            $material = isset($b['material']) ? ($materials[$b['material']] ?? null) : null;
            $this->ensure($context, $report, $p . 'buchung:' . $b['key'], AccountingBooking::class, $version,
                static fn (): AccountingBooking => (new AccountingBooking())->setDepartment($department)->setCostCenter($center)->setGroup($group)->setMaterialItem($material),
                [
                    'amount' => number_format((float) $b['amount'], 2, '.', ''), 'at' => $b['at'], 'entry' => $b['entryType'], 'payment' => $b['payment'],
                    'status' => $b['status'], 'receipt' => $b['receipt'] ?? null, 'notes' => $b['notes'] ?? null,
                ],
                static fn (AccountingBooking $e): array => [
                    'amount' => $e->getAmount(), 'at' => $e->getBookedAt()->format('Y-m-d'), 'entry' => $e->getEntryType(), 'payment' => $e->getPaymentMethod(),
                    'status' => $e->getPaymentStatus(), 'receipt' => $e->getReceiptLabel(), 'notes' => $e->getNotes(),
                ],
                static function (AccountingBooking $e, array $d): void {
                    $e->setAmount($d['amount'])->setBookedAt(new \DateTimeImmutable($d['at']))->setEntryType($d['entry'])->setPaymentMethod($d['payment'])
                        ->setPaymentStatus($d['status'])->setReceiptLabel($d['receipt'])->setNotes($d['notes']);
                },
            );
        }
    }

    /**
     * Aufgaben rund ums Material: Inventuren je Regal (offen, angefangen mit einer Abweichung, abgeschlossen), Etiketten im
     * Druckkorb und Fundmeldungen über den öffentlichen QR-Code.
     *
     * @param array<string, MaterialItem>       $materials
     * @param array<string, MaterialBatch|null> $batches
     * @param array<string, StorageSlot>        $slots
     */
    private function tasks(SeedContext $context, SyncReport $report, string $p, Department $department, array $materials, array $batches, array $slots, string $version): void
    {
        $def = $this->def();
        foreach ($def['inventoryTasks'] as $t) {
            $lines = [];
            $rackId = null;
            foreach ([...$def['materials'], ...$def['combos']] as $m) {
                $slot = $slots[$m['slot'] ?? ''] ?? null;
                if ($slot === null || !str_starts_with($m['slot'], $t['rack'] . '/') || !isset($materials[$m['key']])) {
                    continue;
                }
                $rackId = $slot->getRack()->getId();
                $counts = \count(array_unique(array_column($lines, 'material'))) < ($t['counted'] ?? 0);
                $short = $counts && ($t['deviation'] ?? null) === $m['key'];
                foreach ($this->batchesOf($m) as $suffix => $b) {
                    if ($b['status'] === 'active') {
                        $lines[] = [
                            'material' => (string) $materials[$m['key']]->getId(),
                            'batch' => $materials[$m['key']]->getTrackingType() === 'serialized' ? ($batches[$m['key'] . $suffix] ?? null)?->getId() : null,
                            'slot' => (string) $slot->getId(),
                            'expected' => $b['qty'],
                            'counted' => $counts ? $b['qty'] - ($short ? 2 : 0) : null,
                            'note' => $short ? 'Zwei Stück fehlen, evtl. noch im Lagerküchen-Material.' : null,
                        ];
                    }
                }
            }
            sort($lines);
            $this->ensure($context, $report, $p . 'inventur:' . $t['key'], InventoryTask::class, $version,
                static fn (): InventoryTask => (new InventoryTask())->setDepartment($department)->setScope(['type' => 'places', 'ids' => ['r:' . $rackId]]),
                ['title' => $t['title'], 'status' => $t['status'], 'lines' => $lines],
                static function (InventoryTask $e): array {
                    $lines = array_map(static fn (InventoryTaskLine $l): array => [
                        'material' => (string) $l->getMaterialItem()?->getId(), 'batch' => $l->getBatch()?->getId(), 'slot' => substr($l->getPlaceKey(), 2),
                        'expected' => $l->getExpectedQty(), 'counted' => $l->getCountedQty(), 'note' => $l->getReasonNote(),
                    ], $e->getLines()->getValues());
                    sort($lines);

                    return ['title' => $e->getTitle(), 'status' => $e->getStatus(), 'lines' => $lines];
                },
                function (InventoryTask $e, array $d): void {
                    $e->setTitle($d['title'])->setStatus($d['status'])->getLines()->clear();
                    if ($d['status'] === InventoryTask::STATUS_COMPLETED) {
                        $e->complete(new \DateTimeImmutable());
                    }
                    foreach ($d['lines'] as $l) {
                        $material = $this->entityManager->find(MaterialItem::class, $l['material']);
                        $slot = $this->entityManager->find(StorageSlot::class, $l['slot']);
                        if ($material === null || $slot === null) {
                            continue;
                        }
                        $rack = $slot->getRack();
                        $line = new InventoryTaskLine($e, $material, $l['batch'] !== null ? $this->entityManager->find(MaterialBatch::class, $l['batch']) : null,
                            's:' . $slot->getId(), implode(' · ', [$rack->getStorageAddress()?->getName(), $rack->getName(), $slot->getName()]));
                        $line->setExpected($l['expected'], 0);
                        if ($l['counted'] !== null) {
                            $line->count($l['counted'], $this->activities->userFor('matwart'), new \DateTimeImmutable());
                        }
                        if ($l['note'] !== null) {
                            $line->setReason(InventoryTaskLine::REASON_OTHER, $l['note']);
                        }
                        $e->getLines()->add($line);
                    }
                },
            );
        }

        foreach ($def['printTasks'] as $materialKey) {
            $material = $materials[$materialKey] ?? null;
            $code = $material instanceof MaterialItem ? $this->publicCodes->codeFor(PublicCodeService::ENTITY_MATERIAL, (string) $material->getId()) : null;
            if ($code === null) {
                continue;
            }
            $this->ensure($context, $report, $p . 'druck:' . $materialKey, PrintTaskItem::class, $version,
                static fn (): PrintTaskItem => (new PrintTaskItem())->setDepartmentId((string) $department->getId())
                    ->setEntityType(PublicCodeService::ENTITY_MATERIAL)->setEntityId((string) $material->getId()),
                ['label' => $material->getName(), 'code' => $code, 'url' => $this->publicCodes->buildQrUrl($code)],
                static fn (PrintTaskItem $e): array => ['label' => $e->getLabel(), 'code' => $e->getPublicCode(), 'url' => $e->getPublicUrl()],
                static function (PrintTaskItem $e, array $d): void { $e->setLabel($d['label'])->setPublicCode($d['code'])->setPublicUrl($d['url']); },
            );
        }

        foreach ($def['foundMessages'] as $f) {
            $material = $materials[$f['material']] ?? null;
            $batch = isset($f['serial']) ? ($batches[$f['material'] . ':' . strtolower($f['serial'])] ?? null) : null;
            $code = $batch instanceof MaterialBatch
                ? $this->publicCodes->codeFor(PublicCodeService::ENTITY_BATCH, (string) $batch->getId())
                : ($material instanceof MaterialItem ? $this->publicCodes->codeFor(PublicCodeService::ENTITY_MATERIAL, (string) $material->getId()) : null);
            if (!$material instanceof MaterialItem || $code === null) {
                continue;
            }
            $this->ensure($context, $report, $p . 'fund:' . $f['key'], PublicFoundItemMessage::class, $version,
                static function () use ($department, $material, $batch, $code, $f): PublicFoundItemMessage {
                    $e = (new PublicFoundItemMessage())->setDepartment($department)->setEntityType($batch instanceof MaterialBatch ? PublicCodeService::ENTITY_BATCH : PublicCodeService::ENTITY_MATERIAL)
                        ->setMaterialId((string) $material->getId())->setBatchId($batch?->getId())->setPublicCode($code)
                        ->setMaterialName($material->getName())->setDepartmentName($department->getName())->setSerialLine($f['serial'] ?? null)
                        ->setCreatedAt(new \DateTime($f['at']));

                    return $e;
                },
                ['message' => $f['message'], 'sender' => $f['sender'], 'status' => $f['status'], 'url' => $this->publicCodes->buildQrUrl($code)],
                static fn (PublicFoundItemMessage $e): array => ['message' => $e->getMessage(), 'sender' => $e->getSenderName(), 'status' => $e->getStatus(), 'url' => $e->getPublicUrl()],
                static function (PublicFoundItemMessage $e, array $d): void {
                    $e->setMessage($d['message'])->setSenderName($d['sender'])->setStatus($d['status'])->setPublicUrl($d['url'])
                        ->setReadAt($d['status'] === PublicFoundItemMessage::STATUS_OPEN ? null : $e->getCreatedAt());
                },
            );
        }
    }

    /**
     * Alle Ledger-Schlüssel (ohne Präfix) mit Entity-Klasse, in Sync-Reihenfolge.
     *
     * @return array<string, class-string>
     */
    private function plan(): array
    {
        $def = $this->def();
        $plan = ['lager' => Address::class];
        foreach ($def['contacts'] as $c) {
            $plan['kontakt:' . $c['key']] = Address::class;
        }
        foreach ($def['categories'] as $c) {
            $plan['kategorie:' . $c['key']] = Category::class;
        }
        foreach ($def['racks'] as $r) {
            $plan['regal:' . $r['key']] = StorageRack::class;
            foreach ($r['slots'] as $j => $_) {
                $plan['fach:' . $r['key'] . ':' . ($j + 1)] = StorageSlot::class;
            }
        }
        foreach ([...$def['materials'], ...$def['combos']] as $m) {
            $plan['material:' . $m['key']] = MaterialItem::class;
            foreach ($this->batchesOf($m) as $suffix => $_) {
                $plan['bestand:' . $m['key'] . $suffix] = MaterialBatch::class;
            }
        }
        foreach ($def['combos'] as $combo) {
            foreach ($combo['parts'] as $n => $_) {
                $plan['kombo:' . $combo['key'] . ':teil:' . ($n + 1)] = MaterialComboComponent::class;
            }
        }
        foreach ($this->activities->examples() as $ex) {
            if (isset(self::RESERVED_STATUSES[$ex['status']])) {
                foreach ($def['reservations'][$ex['type']] ?? [] as [$materialKey]) {
                    $plan['reservation:' . $ex['type'] . ':' . $ex['status'] . ':' . $materialKey] = ActivityItem::class;
                }
            }
        }
        foreach ($def['inventoryTasks'] as $t) {
            $plan['inventur:' . $t['key']] = InventoryTask::class;
        }
        foreach ($def['printTasks'] as $materialKey) {
            $plan['druck:' . $materialKey] = PrintTaskItem::class;
        }
        foreach ($def['foundMessages'] as $f) {
            $plan['fund:' . $f['key']] = PublicFoundItemMessage::class;
        }
        foreach ($def['workshop'] as $w) {
            $plan['werkstatt:' . $w['key']] = WorkshopTicket::class;
        }
        $plan['reparaturauftrag'] = RepairOrder::class;
        foreach ($def['accounting']['budget'] as $ccKey => $_) {
            $plan['budget:' . $def['accounting']['budgetYear'] . ':' . $ccKey] = AccountingBudgetLine::class;
        }
        foreach ($def['accounting']['bookings'] as $b) {
            $plan['buchung:' . $b['key']] = AccountingBooking::class;
        }
        $partner = $def['partner'];
        $plan['partner:gruppe:' . $partner['group']['key']] = Group::class;
        $plan['partner:lager'] = Address::class;
        $plan['partner:kategorie:' . $partner['category']['key']] = Category::class;
        foreach ($partner['materials'] as $m) {
            $plan['partner:material:' . $m['key']] = MaterialItem::class;
            $plan['partner:bestand:' . $m['key']] = MaterialBatch::class;
        }
        foreach ($def['jointActivities'] as $a) {
            $plan[self::jointActivityKey($a['key'])] = Activity::class;
            foreach ($a['items'] as [$materialKey]) {
                $plan[self::jointActivityKey($a['key']) . ':' . str_replace(':', '.', $materialKey)] = ActivityItem::class;
            }
        }

        return $plan;
    }

    /**
     * Chargen eines Materials: Suffix => Sollwerte. Serialisiert eine Charge je Seriennummer, sonst eine Mengen-Charge;
     * virtuelle Kombos haben keinen Bestand, physische Kombos genau ein Stück.
     *
     * @param array<string, mixed> $m
     *
     * @return array<string, array<string, mixed>>
     */
    private function batchesOf(array $m): array
    {
        $type = $m['type'] ?? 'physical';
        if ($type === 'virtual_combo') {
            return [];
        }
        $base = ['unit_price' => isset($m['unitPrice']) ? number_format((float) $m['unitPrice'], 2, '.', '') : null, 'expiry' => $m['expiry'] ?? null, 'origin' => $m['origin'] ?? MaterialBatch::ORIGIN_PURCHASE];
        if (isset($m['serials'])) {
            $out = [];
            foreach ($m['serials'] as $serial) {
                $out[':' . strtolower($serial)] = $base + ['qty' => 1, 'serial' => $serial, 'status' => \in_array($serial, $m['defect'] ?? [], true) ? 'defect' : 'active'];
            }

            return $out;
        }

        return ['' => $base + ['qty' => $type === 'physical_combo' ? 1 : (int) $m['qty'], 'serial' => null, 'status' => 'active']];
    }

    /** @param array<string, mixed> $m */
    private function material(SeedContext $context, SyncReport $report, string $p, Department $department, array $m, ?object $category, ?Address $storage, string $version): ?object
    {
        $type = $m['type'] ?? 'physical';
        $seedKey = $p . 'material:' . $m['key'];
        $material = $this->ensure($context, $report, $seedKey, MaterialItem::class, $version,
            static function () use ($department, $type, $m, $storage): MaterialItem {
                $e = (new MaterialItem())->setDepartment($department)->setMaterialType($type)->setComboStatus('ready')
                    ->setTrackingType($type !== 'physical' || isset($m['serials']) ? 'serialized' : 'bulk');
                if ($storage instanceof Address && $type !== 'virtual_combo') {
                    $e->setStorageAddress($storage);
                }

                return $e;
            },
            [
                'name' => $m['name'],
                'description' => $m['description'] ?? null,
                'category' => $category instanceof Category ? $category->getId() : null,
                'consumable' => (bool) ($m['consumable'] ?? false),
                'food' => (bool) ($m['food'] ?? false),
                'min_stock' => $m['minStock'] ?? null,
                'pack_unit' => $m['packUnit'] ?? null,
            ] + (isset($m['repairTemplate']) ? ['repair_template' => $m['repairTemplate']] : []),
            static fn (MaterialItem $e): array => [
                'name' => $e->getName(), 'description' => $e->getDescription(), 'category' => $e->getCategoryId(), 'consumable' => $e->getIsConsumable(),
                'food' => $e->getIsFood(), 'min_stock' => $e->getMinStock(), 'pack_unit' => $e->getPackUnit(),
                // nur wenn gesetzt, damit der gespeicherte Vergleichswert früherer Syncs gültig bleibt
            ] + ($e->getRepairTemplateKey() !== null ? ['repair_template' => $e->getRepairTemplateKey()] : []),
            function (MaterialItem $e, array $d): void {
                $e->setName($d['name'])->setDescription($d['description'])->setIsConsumable($d['consumable'])->setIsFood($d['food'])
                    ->setMinStock($d['min_stock'])->setPackUnit($d['pack_unit'])->setRepairTemplateKey($d['repair_template'] ?? null)
                    ->setCategory($d['category'] !== null ? $this->entityManager->find(Category::class, $d['category']) : null);
            },
        );
        if ($material instanceof MaterialItem) {
            $this->code(PublicCodeService::ENTITY_MATERIAL, (string) $material->getId(), $department, $context->scenarioKey(), $seedKey, true);
        }

        return $material;
    }

    /** @param array<string, mixed> $b */
    private function batch(SeedContext $context, SyncReport $report, string $seedKey, MaterialItem $material, array $b, ?StorageSlot $slot, Department $department, string $sk, string $version): ?MaterialBatch
    {
        $batch = $this->ensure($context, $report, $seedKey, MaterialBatch::class, $version,
            static fn (): MaterialBatch => (new MaterialBatch())->setMaterialItem($material)->setIsInitial(true)->setBatchType('initial')
                ->setAcquiredOn(new \DateTime(self::ACQUIRED_ON))->setLabel('Demo-Anfangsbestand'),
            $b + ['slot' => $slot?->getId()],
            static fn (MaterialBatch $e): array => [
                'qty' => $e->getQty(), 'serial' => $e->getSerialNumber(), 'status' => $e->getStatus(), 'unit_price' => $e->getUnitValue(),
                'expiry' => $e->getExpiryDate()?->format('Y-m-d'), 'slot' => $e->getSlotId(), 'supplier' => $e->getSupplierId(),
                'origin' => $e->getOrigin(), 'owner' => $e->getOwnerAddress()?->getId(),
            ],
            function (MaterialBatch $e, array $d): void {
                $slot = $d['slot'] !== null ? $this->entityManager->find(StorageSlot::class, $d['slot']) : null;
                $e->setSerialNumber($d['serial'])->setStatus($d['status'])->setUnitValue($d['unit_price'])
                    ->setExpiryDate($d['expiry'] !== null ? new \DateTime($d['expiry']) : null)
                    ->setSlot($slot)->setRack($slot?->getRack())
                    ->setSupplier($d['supplier'] !== null ? $this->entityManager->find(Address::class, $d['supplier']) : null)
                    ->setOrigin($d['origin'])->setOwner($d['owner'] !== null ? $this->entityManager->find(Address::class, $d['owner']) : null);
                // ohne ID ist die Charge neu: Eröffnung statt Inventurdifferenz
                $e->getId() === null ? $this->stock->receive($e, $d['qty']) : $this->stock->count($e, $d['qty'], 'Demo-Daten aktualisiert');
            },
        );
        if (!$batch instanceof MaterialBatch) {
            return null;
        }
        if ($material->getTrackingType() !== 'serialized' || $batch->getSerialNumber() !== null) {
            $this->code(PublicCodeService::ENTITY_BATCH, (string) $batch->getId(), $department, $sk, $seedKey, true);
        }

        return $batch;
    }

    /** @param array<string, object> $materials */
    private function reservations(SeedContext $context, SyncReport $report, string $p, array $materials, string $version): void
    {
        $lines = $this->def()['reservations'];
        foreach ($this->activities->examples() as $ex) {
            $itemStatus = self::RESERVED_STATUSES[$ex['status']] ?? null;
            $record = $itemStatus !== null ? $context->findRecord($context->scenarioKey() . ':' . $ex['key']) : null;
            $activity = $record !== null ? $this->entityManager->find(Activity::class, $record->getEntityId()) : null;
            if (!$activity instanceof Activity) {
                continue;
            }
            foreach ($lines[$ex['type']] ?? [] as [$materialKey, $qty]) {
                $material = $materials[$materialKey] ?? null;
                if (!$material instanceof MaterialItem) {
                    continue;
                }
                $this->ensure($context, $report, $p . 'reservation:' . $ex['type'] . ':' . $ex['status'] . ':' . $materialKey, ActivityItem::class, $version,
                    static fn (): ActivityItem => (new ActivityItem())->setActivity($activity)->setMaterialItem($material)
                        ->setIsConsumable($material->countsAsConsumableForActivity())->setCreatedByUser($activity->getCreatedByUser()),
                    ['qty' => (int) $qty, 'status' => $itemStatus],
                    static fn (ActivityItem $e): array => ['qty' => $e->getQuantity(), 'status' => $e->getStatus()],
                    static function (ActivityItem $e, array $d): void { $e->setQuantity($d['qty'])->setStatus($d['status']); },
                );
            }
            $this->entityManager->flush();
            $activity->setItemCount(\count($this->entityManager->getRepository(ActivityItem::class)->findBy(['activityId' => $activity->getId(), 'parentActivityItemId' => null])));
        }
    }

    /** @param array<string, mixed> $def Adresse aus dem Katalog (Lagerort oder Kontakt) */
    private function address(SeedContext $context, SyncReport $report, string $seedKey, Department $department, string $type, bool $primary, array $def, string $version): ?Address
    {
        $fields = [
            'name' => 'name', 'company' => 'company', 'street' => 'street', 'street_number' => 'streetNumber', 'postal_code' => 'postalCode',
            'city' => 'city', 'canton' => 'canton', 'first_name' => 'firstName', 'last_name' => 'lastName', 'email' => 'email', 'phone' => 'phone',
            'info' => 'info',
        ];
        $desired = array_map(static fn (string $k): ?string => isset($def[$k]) ? (string) $def[$k] : null, $fields)
            + ['latitude' => (float) $def['latitude'], 'longitude' => (float) $def['longitude']];
        $address = $this->ensure($context, $report, $seedKey, Address::class, $version,
            static function () use ($department, $type, $primary): Address {
                $a = new Address();
                $a->setScope(Address::SCOPE_DEPARTMENT);
                $a->setDepartment($department);
                $a->setType($type);
                $a->setCountry('Schweiz');
                $a->setIsPrimary($primary);

                return $a;
            },
            $desired,
            static fn (Address $a): array => [
                'name' => $a->getName(), 'company' => $a->getCompany(), 'street' => $a->getStreet(), 'street_number' => $a->getStreetNumber(),
                'postal_code' => $a->getPostalCode(), 'city' => $a->getCity(), 'canton' => $a->getCanton(), 'first_name' => $a->getContactFirstName(),
                'last_name' => $a->getContactLastName(), 'email' => $a->getEmail(), 'phone' => $a->getPhone(), 'info' => $a->getAdditionalInfo(),
                'latitude' => $a->getLatitude() !== null ? (float) $a->getLatitude() : null, 'longitude' => $a->getLongitude() !== null ? (float) $a->getLongitude() : null,
            ],
            static function (Address $a, array $d): void {
                $a->setName($d['name']);
                $a->setCompany($d['company']);
                $a->setStreet($d['street']);
                $a->setStreetNumber($d['street_number']);
                $a->setPostalCode($d['postal_code']);
                $a->setCity($d['city']);
                $a->setCanton($d['canton']);
                $a->setContactFirstName($d['first_name']);
                $a->setContactLastName($d['last_name']);
                $a->setEmail($d['email']);
                $a->setPhone($d['phone']);
                $a->setAdditionalInfo($d['info']);
                $a->setLatitude($d['latitude']);
                $a->setLongitude($d['longitude']);
            },
        );

        return $address instanceof Address ? $address : null;
    }

    /**
     * @param class-string         $class
     * @param array<string, mixed> $desired
     */
    private function ensure(SeedContext $context, SyncReport $report, string $seedKey, string $class, string $version, \Closure $create, array $desired, \Closure $read, \Closure $write): ?object
    {
        return $this->applier->ensure($context, $report, new ManagedSpec(
            seedKey: $seedKey,
            create: $create,
            find: fn (string $id): ?object => $this->entityManager->find($class, $id),
            idOf: static fn (object $e): string => (string) $e->getId(),
            read: $read,
            write: $write,
            desired: $desired,
            resettable: true,
        ), $version);
    }

    private function code(string $type, string $entityId, Department $department, string $scenarioKey, string $seedKey, bool $public): void
    {
        $this->publicCodes->assignStableCode($type, $entityId, (string) $department->getId(), DemoStableCodes::code($scenarioKey, $seedKey), $public, false);
        $this->entityManager->flush();
    }

    /** @return array<string, mixed> */
    private function def(): array
    {
        if ($this->def !== null) {
            return $this->def;
        }
        $def = json_decode((string) file_get_contents($this->file), true, 512, JSON_THROW_ON_ERROR);
        $slotRefs = [];
        foreach ($def['racks'] as $r) {
            foreach ($r['slots'] as $j => $_) {
                $slotRefs[$r['key'] . '/' . ($j + 1)] = true;
            }
        }
        $materialKeys = [];
        $serials = array_column($def['materials'], 'serials', 'key');
        foreach ([...$def['materials'], ...$def['combos']] as $m) {
            if (isset($materialKeys[$m['key']]) || !\in_array($m['category'], array_column($def['categories'], 'key'), true)
                || (isset($m['slot']) && !isset($slotRefs[$m['slot']])) || (!isset($m['serials']) && !isset($m['qty']) && !isset($m['type']))) {
                throw new DemoScenarioException(sprintf('Demo-Inventar: Material «%s» doppelt, mit unbekannter Kategorie oder unbekanntem Fach oder ohne Bestand.', $m['key']));
            }
            $materialKeys[$m['key']] = $m['type'] ?? 'physical';
        }
        foreach ($def['combos'] as $combo) {
            foreach ($combo['parts'] as $entry) {
                $part = $entry[0];
                if (($materialKeys[$part] ?? null) !== 'physical' || (isset($entry[2]) && !\in_array($entry[2], $serials[$part] ?? [], true))) {
                    throw new DemoScenarioException(sprintf('Demo-Inventar: Kombo «%s» nennt unbekanntes Einzelmaterial oder unbekannte Seriennummer «%s».', $combo['key'], $part));
                }
            }
        }
        $contactKeys = array_column($def['contacts'], 'key');
        foreach ($def['materials'] as $m) {
            if (isset($m['owner']) && !\in_array($m['owner'], $contactKeys, true)) {
                throw new DemoScenarioException(sprintf('Demo-Inventar: Material «%s» nennt unbekannten Eigentümer «%s».', $m['key'], $m['owner']));
            }
            if (isset($m['supplier']) && !\in_array($m['supplier'], $contactKeys, true)) {
                throw new DemoScenarioException(sprintf('Demo-Inventar: Material «%s» nennt unbekannten Lieferanten «%s».', $m['key'], $m['supplier']));
            }
        }
        foreach ([...$def['printTasks'], ...array_column($def['foundMessages'], 'material')] as $part) {
            if (!isset($materialKeys[$part])) {
                throw new DemoScenarioException(sprintf('Demo-Inventar: Druckauftrag oder Fundmeldung nennt unbekanntes Material «%s».', $part));
            }
        }
        foreach ($def['workshop'] as $w) {
            if (!isset($materialKeys[$w['material']]) || !\in_array($w['status'], WorkshopTicket::ALL_STATUSES, true) || !\in_array($w['strategy'], WorkshopTicket::ALL_STRATEGIES, true)) {
                throw new DemoScenarioException(sprintf('Demo-Inventar: Werkstatt-Fall «%s» mit unbekanntem Material, Status oder Vorgehen.', $w['key']));
            }
        }
        foreach ($def['accounting']['bookings'] as $b) {
            if (!isset(AccountingCostCenterBootstrapService::COST_CENTERS[$b['costCenter']]) || !\in_array($b['entryType'], AccountingBooking::ENTRY_TYPES, true)
                || !\in_array($b['payment'], AccountingBooking::PAYMENT_METHODS, true) || !\in_array($b['status'], AccountingBooking::PAYMENT_STATUSES, true)
                || (isset($b['material']) && !isset($materialKeys[$b['material']]))) {
                throw new DemoScenarioException(sprintf('Demo-Inventar: Buchung «%s» mit unbekannter Kostenstelle, Art, Zahlung oder Material.', $b['key']));
            }
        }
        foreach ($def['inventoryTasks'] as $t) {
            if (!\in_array($t['rack'], array_column($def['racks'], 'key'), true) || !\in_array($t['status'], InventoryTask::ALL_STATUSES, true)) {
                throw new DemoScenarioException(sprintf('Demo-Inventar: Inventur «%s» mit unbekanntem Regal oder Status.', $t['key']));
            }
        }
        foreach ($def['reservations'] as $type => $lines) {
            foreach ($lines as [$part]) {
                if (!isset(DemoDepartmentActivitySeedService::TYPES[$type]) || ($materialKeys[$part] ?? null) !== 'physical') {
                    throw new DemoScenarioException(sprintf('Demo-Inventar: Reservation «%s/%s» nennt keinen Aktivitätstyp oder kein Einzelmaterial.', $type, $part));
                }
            }
        }

        $partnerKeys = array_map(static fn (array $m): string => $def['partner']['prefix'] . ':' . $m['key'], $def['partner']['materials']);
        foreach ($def['jointActivities'] as $a) {
            foreach ($a['items'] as [$part]) {
                if (($materialKeys[$part] ?? null) !== 'physical' && !\in_array($part, $partnerKeys, true)) {
                    throw new DemoScenarioException(sprintf('Demo-Inventar: gemeinsame Aktivität «%s» nennt unbekanntes Material «%s».', $a['key'], $part));
                }
            }
        }

        return $this->def = $def;
    }
}
