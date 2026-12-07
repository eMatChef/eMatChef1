<?php

declare(strict_types=1);

namespace App\Service\Bootstrap;

use App\Entity\Activity;
use App\Entity\ActivityItem;
use App\Entity\Address;
use App\Entity\Category;
use App\Entity\Department;
use App\Entity\MaterialBatch;
use App\Entity\MaterialComboComponent;
use App\Entity\MaterialItem;
use App\Entity\StorageRack;
use App\Entity\StorageSlot;
use App\Service\Demo\DemoStableCodes;
use App\Service\Demo\Organisation\ManagedSeedApplier;
use App\Service\Demo\Organisation\ManagedSpec;
use App\Service\Demo\Organisation\SyncReport;
use App\Service\Demo\Scenario\DemoScenarioException;
use App\Service\Demo\Scenario\SeedContext;
use App\Service\Public\PublicCodeService;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Inventar des normalen Demo-Departments aus `data/seeds/dev-demo/department-inventory.json`: Lagerort, Kategorien, Regale und
 * Fächer, Material mit Ausgangsbestand (Mengen oder Seriennummern), Kombos und Reservationen an den Beispiel-Aktivitäten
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

        $storage = $this->address($context, $report, $p . 'lager', $department, $def['storage'], $version);
        if ($storage instanceof Address) {
            $this->code(PublicCodeService::ENTITY_STORAGE_ADDRESS, (string) $storage->getId(), $department, $sk, $p . 'lager', false);
        }

        $categories = [];
        foreach ($def['categories'] as $i => $c) {
            $categories[$c['key']] = $this->ensure($context, $report, $p . 'kategorie:' . $c['key'], Category::class, $version,
                static fn (): Category => (new Category())->setDepartment($department),
                ['name' => $c['name'], 'sort' => $i * 10],
                static fn (Category $e): array => ['name' => $e->getName(), 'sort' => $e->getSortOrder()],
                static function (Category $e, array $d): void { $e->setName($d['name'])->setSortOrder($d['sort']); },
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
        foreach ([...$def['materials'], ...$def['combos']] as $m) {
            $material = $this->material($context, $report, $p, $department, $m, $categories[$m['category']] ?? null, $storage, $version);
            if (!$material instanceof MaterialItem) {
                continue;
            }
            $materials[$m['key']] = $material;
            $slot = isset($m['slot']) ? ($slots[$m['slot']] ?? null) : null;
            foreach ($this->batchesOf($m) as $suffix => $b) {
                $this->batch($context, $report, $p . 'bestand:' . $m['key'] . $suffix, $material, $b, $slot, $department, $sk, $version);
            }
        }

        foreach ($def['combos'] as $combo) {
            $parent = $materials[$combo['key']] ?? null;
            foreach ($combo['parts'] as $n => [$partKey, $qty]) {
                $part = $materials[$partKey] ?? null;
                if (!$parent instanceof MaterialItem || !$part instanceof MaterialItem) {
                    continue;
                }
                $this->ensure($context, $report, $p . 'kombo:' . $combo['key'] . ':teil:' . ($n + 1), MaterialComboComponent::class, $version,
                    static fn (): MaterialComboComponent => (new MaterialComboComponent())->setParentMaterial($parent)->setComponentMaterial($part)
                        ->setComponentRole($part->getName())->setSortOrder($n)
                        ->setAssignmentMode($part->getTrackingType() === 'serialized' ? 'on_issue' : 'bulk'),
                    ['qty' => (int) $qty],
                    static fn (MaterialComboComponent $e): array => ['qty' => $e->getQty()],
                    static function (MaterialComboComponent $e, array $d): void { $e->setQty($d['qty']); },
                );
            }
        }

        $this->reservations($context, $report, $p, $materials, $version);
        $this->entityManager->flush();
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
        $base = ['unit_price' => isset($m['unitPrice']) ? number_format((float) $m['unitPrice'], 2, '.', '') : null, 'expiry' => $m['expiry'] ?? null];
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
            ],
            static fn (MaterialItem $e): array => [
                'name' => $e->getName(), 'description' => $e->getDescription(), 'category' => $e->getCategoryId(), 'consumable' => $e->getIsConsumable(),
                'food' => $e->getIsFood(), 'min_stock' => $e->getMinStock(), 'pack_unit' => $e->getPackUnit(),
            ],
            function (MaterialItem $e, array $d): void {
                $e->setName($d['name'])->setDescription($d['description'])->setIsConsumable($d['consumable'])->setIsFood($d['food'])
                    ->setMinStock($d['min_stock'])->setPackUnit($d['pack_unit'])
                    ->setCategory($d['category'] !== null ? $this->entityManager->find(Category::class, $d['category']) : null);
            },
        );
        if ($material instanceof MaterialItem) {
            $this->code(PublicCodeService::ENTITY_MATERIAL, (string) $material->getId(), $department, $context->scenarioKey(), $seedKey, true);
        }

        return $material;
    }

    /** @param array<string, mixed> $b */
    private function batch(SeedContext $context, SyncReport $report, string $seedKey, MaterialItem $material, array $b, ?StorageSlot $slot, Department $department, string $sk, string $version): void
    {
        $batch = $this->ensure($context, $report, $seedKey, MaterialBatch::class, $version,
            static fn (): MaterialBatch => (new MaterialBatch())->setMaterialItem($material)->setIsInitial(true)->setBatchType('initial')
                ->setAcquiredOn(new \DateTime(self::ACQUIRED_ON))->setLabel('Demo-Anfangsbestand'),
            $b + ['slot' => $slot?->getId()],
            static fn (MaterialBatch $e): array => [
                'qty' => $e->getQty(), 'serial' => $e->getSerialNumber(), 'status' => $e->getStatus(), 'unit_price' => $e->getUnitPrice(),
                'expiry' => $e->getExpiryDate()?->format('Y-m-d'), 'slot' => $e->getSlotId(),
            ],
            function (MaterialBatch $e, array $d): void {
                $slot = $d['slot'] !== null ? $this->entityManager->find(StorageSlot::class, $d['slot']) : null;
                $e->setQty($d['qty'])->setSerialNumber($d['serial'])->setStatus($d['status'])->setUnitPrice($d['unit_price'])
                    ->setExpiryDate($d['expiry'] !== null ? new \DateTime($d['expiry']) : null)
                    ->setSlot($slot)->setRack($slot?->getRack());
            },
        );
        if ($batch instanceof MaterialBatch && ($material->getTrackingType() !== 'serialized' || $batch->getSerialNumber() !== null)) {
            $this->code(PublicCodeService::ENTITY_BATCH, (string) $batch->getId(), $department, $sk, $seedKey, true);
        }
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

    /** @param array<string, mixed> $def */
    private function address(SeedContext $context, SyncReport $report, string $seedKey, Department $department, array $def, string $version): ?object
    {
        return $this->ensure($context, $report, $seedKey, Address::class, $version,
            static function () use ($department): Address {
                $a = new Address();
                $a->setScope(Address::SCOPE_DEPARTMENT);
                $a->setDepartment($department);
                $a->setType('storage');
                $a->setCountry('Schweiz');
                $a->setIsPrimary(true);

                return $a;
            },
            [
                'name' => $def['name'], 'street' => $def['street'], 'street_number' => $def['streetNumber'], 'postal_code' => $def['postalCode'],
                'city' => $def['city'], 'canton' => $def['canton'], 'latitude' => (float) $def['latitude'], 'longitude' => (float) $def['longitude'],
            ],
            static fn (Address $a): array => [
                'name' => $a->getName(), 'street' => $a->getStreet(), 'street_number' => $a->getStreetNumber(), 'postal_code' => $a->getPostalCode(),
                'city' => $a->getCity(), 'canton' => $a->getCanton(),
                'latitude' => $a->getLatitude() !== null ? (float) $a->getLatitude() : null, 'longitude' => $a->getLongitude() !== null ? (float) $a->getLongitude() : null,
            ],
            static function (Address $a, array $d): void {
                $a->setName($d['name'])->setStreet($d['street'])->setStreetNumber($d['street_number'])->setPostalCode($d['postal_code'])
                    ->setCity($d['city'])->setCanton($d['canton'])->setLatitude($d['latitude'])->setLongitude($d['longitude']);
            },
        );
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
        foreach ([...$def['materials'], ...$def['combos']] as $m) {
            if (isset($materialKeys[$m['key']]) || !\in_array($m['category'], array_column($def['categories'], 'key'), true)
                || (isset($m['slot']) && !isset($slotRefs[$m['slot']])) || (!isset($m['serials']) && !isset($m['qty']) && !isset($m['type']))) {
                throw new DemoScenarioException(sprintf('Demo-Inventar: Material «%s» doppelt, mit unbekannter Kategorie oder unbekanntem Fach oder ohne Bestand.', $m['key']));
            }
            $materialKeys[$m['key']] = $m['type'] ?? 'physical';
        }
        foreach ($def['combos'] as $combo) {
            foreach ($combo['parts'] as [$part]) {
                if (($materialKeys[$part] ?? null) !== 'physical') {
                    throw new DemoScenarioException(sprintf('Demo-Inventar: Kombo «%s» nennt unbekanntes Einzelmaterial «%s».', $combo['key'], $part));
                }
            }
        }
        foreach ($def['reservations'] as $type => $lines) {
            foreach ($lines as [$part]) {
                if (!isset(DemoDepartmentActivitySeedService::TYPES[$type]) || ($materialKeys[$part] ?? null) !== 'physical') {
                    throw new DemoScenarioException(sprintf('Demo-Inventar: Reservation «%s/%s» nennt keinen Aktivitätstyp oder kein Einzelmaterial.', $type, $part));
                }
            }
        }

        return $this->def = $def;
    }
}
