<?php

declare(strict_types=1);

namespace App\Service\Bootstrap;

use App\Entity\LabelOrder;
use App\Entity\LabelProduct;
use App\Entity\MaterialBatch;
use App\Entity\PublicCode;
use App\Entity\User;
use App\Service\Demo\Organisation\SyncReport;
use App\Service\Demo\Scenario\DemoScenarioException;
use App\Service\Demo\Scenario\SeedContext;
use App\Service\Label\LabelItemService;
use App\Service\Label\LabelOrderNotifier;
use App\Service\Label\LabelOrderService;
use App\Service\Public\PublicCodeBlockService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Etiketten des Demo-Departments (`labels` in `department-inventory.json`): Herkunft der bestehenden Codes, Bestellungen beim
 * Etikettenservice in jedem Stand, Warenkorb. Alles läuft über die echten Dienste, also mit Verlauf und Nachrichten, aber ohne Mails.
 * Ledger `<szenario>:etiketten:…`. Angefasst werden nur Etiketten mit unbekannter Herkunft; was Benutzer im Warenkorb haben, bleibt.
 */
class DemoDepartmentLabelSeedService
{
    /** Reihenfolge der Schritte; eine Bestellung mit Stand X hat alle davor durchlaufen. */
    private const STEPS = ['submitted', 'accepted', 'printed', 'shipped', 'received'];
    private const PRICES = [['quantity' => 20, 'price_cents' => 1000], ['quantity' => 100, 'price_cents' => 4000]];
    /** Kein Fremdschlüssel: Der Warenkorb der Benutzer wartet hier, solange der Seed bestellt (dieselbe Transaktion). */
    private const PARKING = 'demo-seed';

    public function __construct(
        private EntityManagerInterface $entityManager,
        private DemoDepartmentActivitySeedService $accounts,
        private LabelItemService $items,
        private LabelOrderService $orders,
        private LabelOrderNotifier $notifier,
        private PublicCodeBlockService $blocks,
    ) {
    }

    /** @return list<string> */
    public function expectedSeedKeys(string $scenarioKey): array
    {
        return array_map(static fn (string $key): string => $scenarioKey . ':etiketten:' . $key, ['bestand', ...array_column($this->def()['orders'], 'key'), 'warenkorb']);
    }

    /** @return list<string> */
    public function verifyScenario(SeedContext $context): array
    {
        $violations = [];
        foreach ($this->expectedSeedKeys($context->scenarioKey()) as $seedKey) {
            $record = $context->findRecord($seedKey);
            if ($record === null) {
                $violations[] = sprintf('Seed-Eintrag «%s» fehlt (Sync ergänzt ihn).', $seedKey);
            } elseif ($record->getEntityClass() === LabelOrder::class && $this->entityManager->find(LabelOrder::class, $record->getEntityId()) === null) {
                $violations[] = sprintf('Datensatz zu «%s» existiert nicht mehr (Sync legt ihn neu an).', $seedKey);
            }
        }

        return $violations;
    }

    public function sync(SeedContext $context, SyncReport $report): void
    {
        $department = $context->requireDepartment();
        $id = (string) $department->getId();
        if (!$this->orders->canOrder($id)) {
            $report->warnings[] = 'Der Etikettenservice ist ausgeschaltet; Etiketten übersprungen.';

            return;
        }
        $def = $this->def();
        $prefix = $context->scenarioKey() . ':etiketten:';
        $buyer = $this->account('matwart');
        $service = $this->account('superadmin');
        if ($context->findRecord($prefix . 'bestand') === null) {
            $this->markAsOldStock($context, $id);
            $context->record($prefix . 'bestand', $department, $id);
            ++$report->created;
        } else {
            ++$report->unchanged;
        }
        foreach (['self' => PublicCode::LABEL_SELF, 'none' => PublicCode::LABEL_NONE] as $key => $origin) {
            $unknown = $this->unknown($context, $def[$key]);
            if ($unknown !== []) {
                $this->items->setOrigin($id, $unknown, $origin, $buyer);
            }
        }
        $this->notifier->withoutMails(function () use ($context, $report, $def, $prefix, $department, $id, $buyer, $service): void {
            $this->park($id, self::PARKING);
            foreach ($def['orders'] as $order) {
                $record = $context->findRecord($prefix . $order['key']);
                if ($record !== null && $this->entityManager->find(LabelOrder::class, $record->getEntityId()) !== null) {
                    ++$report->unchanged;
                    continue;
                }
                $objects = $this->unknown($context, $order['objects'] ?? []);
                if (!isset($order['quantity']) && $objects === []) {
                    // Diese Etiketten haben Benutzer schon selbst bestellt oder gedruckt.
                    $report->warnings[] = sprintf('Etikettenbestellung «%s» übersprungen: Herkunft aller Etiketten ist schon bekannt.', $order['key']);
                    continue;
                }
                if ($record !== null) {
                    $this->entityManager->remove($record);
                    $this->entityManager->flush();
                }
                $this->fill($id, $order, $objects);
                $cart = $this->items->cart($id);
                $placed = $this->items->order($id, $def['address'], $cart['price_cents'] + $cart['shipping_cents'], Uuid::v4()->toRfc4122(), $buyer)[0];
                $this->advance($context, $placed, $order, $buyer, $service);
                $context->record($prefix . $order['key'], $placed, (string) $placed->getId());
                ++$report->created;
            }
            if ($context->findRecord($prefix . 'warenkorb') === null) {
                foreach ($def['cart'] as $position) {
                    $this->fill($id, $position, $this->unknown($context, $position['objects'] ?? []));
                }
                $context->record($prefix . 'warenkorb', $department, $id);
                ++$report->created;
            } else {
                ++$report->unchanged;
            }
            $this->park(self::PARKING, $id);
        });
        $this->entityManager->flush();
    }

    /** @param array<string, mixed> $def */
    private function advance(SeedContext $context, LabelOrder $order, array $def, User $buyer, User $service): void
    {
        $ids = [(string) $order->getId()];
        foreach (\array_slice(self::STEPS, 1, (int) array_search($def['status'], self::STEPS, true)) as $step) {
            if ($step === 'accepted') {
                $this->orders->accept($ids, $service);
                if (isset($def['assignedTo'])) {
                    $this->assign($ids, $this->account($def['assignedTo']), $service);
                }
            } elseif ($step === 'printed') {
                if (!$order->isNamed()) {
                    $this->orders->print($ids, false, $service);
                    if ($def['misprint'] ?? false) {
                        $this->orders->replaceMisprint($ids[0], $this->freeCode($order), $service);
                        $this->orders->print($ids, false, $service);
                    }
                }
                $this->orders->markPrinted($ids, $service);
            } elseif ($step === 'shipped') {
                $this->orders->ship($ids, false, $service);
            } else {
                $this->orders->receive($ids[0], $order->getDepartmentId(), $buyer);
                $this->orders->setPaid($ids[0], true, $service);
            }
        }
        foreach ($this->unknown($context, $def['assignTo'] ?? []) as $object) {
            $batch = $this->entityManager->find(MaterialBatch::class, $object['entity_id']) ?? throw new DemoScenarioException('Etiketten: Charge fehlt.');
            // Der bisherige Demo-Code leitet weiter, wie beim Ersetzen im Alltag.
            $this->blocks->assignToBatch($this->freeCode($order), $batch, $buyer, true);
        }
    }

    /** @param non-empty-list<string> $orderIds */
    private function assign(array $orderIds, User $printer, User $service): void
    {
        $profile = $printer->getProfile();
        if ($profile !== null && !LabelOrderService::canPrint($printer)) {
            $profile->setRoles([...$profile->getRoles(), LabelOrderService::PRINTER_ROLE]);
            $this->entityManager->flush();
        }
        $this->orders->assign($orderIds, (string) $printer->getId(), $service);
    }

    private function freeCode(LabelOrder $order): string
    {
        $code = $this->entityManager->getRepository(PublicCode::class)->findOneBy(['block' => $order->getBlock(), 'status' => PublicCode::STATUS_RESERVED], ['publicCode' => 'ASC']);

        return $code?->getPublicCode() ?? throw new DemoScenarioException('Etiketten: kein freier Code in der Bestellung.');
    }

    /**
     * Legt eine Position in den Warenkorb: `quantity` vorgedruckte Etiketten oder je Objekt eines mit Namen (`template`).
     *
     * @param array<string, mixed> $position
     * @param list<array{entity_type: string, entity_id: string}> $objects
     */
    private function fill(string $departmentId, array $position, array $objects): void
    {
        $product = $this->product($position['template'] ?? null, $position['quantity'] ?? 1);
        if (isset($position['quantity'])) {
            $tiers = array_column($product->toArray()['prices'], 'quantity');
            $enough = array_filter($tiers, static fn (int $quantity): bool => $quantity >= 3);
            $this->items->addBlank($departmentId, (string) $product->getId(), \in_array($position['quantity'], $tiers, true) ? $position['quantity'] : min($enough ?: $tiers), 1);
        } elseif ($objects !== []) {
            $this->items->addToCart($departmentId, array_map(static fn (array $object): array => $object + ['product_id' => (string) $product->getId(), 'copies' => $position['copies'] ?? 1], $objects));
        }
    }

    /** Vorhandenes Angebot, sonst ein Demo-Angebot: Produkte gelten für alle Departments, der Seed ändert keine bestehenden. */
    private function product(?string $template, int $quantity): LabelProduct
    {
        foreach ($this->entityManager->getRepository(LabelProduct::class)->findBy(['active' => true, 'template' => $template], ['id' => 'ASC']) as $product) {
            // Ein Etikett bleibt für den Vorrat, eines für das Material und eines für den Fehldruck.
            if ($template !== null || $product->priceFor($quantity) !== null || max(array_column($product->toArray()['prices'], 'quantity')) >= 3) {
                return $product;
            }
        }

        return $this->orders->saveProduct(null, [
            'name' => ($template === null ? 'Vorgedruckt' : ['small' => 'Klein', 'tool' => 'Werkzeug', 'standard' => 'Standard', 'crate' => 'Kiste'][$template]) . ' (Demo)',
            'template' => $template,
            'size' => '50x25',
            'prices' => self::PRICES,
            'shipping_cents' => 700,
            'active' => true,
        ]);
    }

    /** Einmal: Der Demo-Bestand ist älter als die Etiketten, seine Herkunft also «Unbekannt» statt «Kein Etikett» wie bei neu Angelegtem. */
    private function markAsOldStock(SeedContext $context, string $departmentId): void
    {
        $this->entityManager->getConnection()->executeStatement(
            "UPDATE public_code c SET label_origin = NULL FROM demo_seed_record r WHERE r.scenario_key = ? AND r.seed_key LIKE ? AND r.entity_id = c.entity_id AND c.department_id = ? AND c.label_origin = ?
             AND NOT EXISTS (SELECT 1 FROM log_dep_material l WHERE l.department_id = c.department_id AND l.action = 'batch.label_origin' AND l.changes::text LIKE '%' || c.public_code || '%')",
            [$context->scenarioKey(), $context->scenarioKey() . ':inventar:%', $departmentId, PublicCode::LABEL_NONE],
        );
        // Schon geladene Codes kennen den neuen Wert sonst nicht.
        foreach ($this->entityManager->getRepository(PublicCode::class)->findBy(['departmentId' => $departmentId]) as $code) {
            $this->entityManager->refresh($code);
        }
    }

    /**
     * Objekte aus dem Katalog, deren Etikett noch «Unbekannt» ist.
     *
     * @param list<string> $keys Seed-Schlüssel des Inventars ohne Präfix
     * @return list<array{entity_type: string, entity_id: string}>
     */
    private function unknown(SeedContext $context, array $keys): array
    {
        $types = ['bestand' => 'batch', 'regal' => 'storage_rack', 'fach' => 'storage_slot', 'lager' => 'storage_address'];
        $origins = [];
        foreach ($this->items->objects((string) $context->requireDepartment()->getId()) as $object) {
            $origins[$object['entity_type'] . ':' . $object['entity_id']] = $object['origin'];
        }
        $objects = [];
        foreach ($keys as $key) {
            $record = $context->findRecord($context->scenarioKey() . ':inventar:' . $key);
            $type = $types[explode(':', $key)[0]] ?? throw new DemoScenarioException(sprintf('Etiketten: «%s» kann kein Etikett tragen.', $key));
            if ($record !== null && ($origins[$type . ':' . $record->getEntityId()] ?? null) === 'unknown') {
                $objects[] = ['entity_type' => $type, 'entity_id' => $record->getEntityId()];
            }
        }

        return $objects;
    }

    private function park(string $from, string $to): void
    {
        $this->entityManager->getConnection()->executeStatement('UPDATE label_item SET department_id = ? WHERE department_id = ? AND order_id IS NULL', [$to, $from]);
        $this->entityManager->getConnection()->executeStatement("UPDATE shop_cart_item SET department_id = ? WHERE department_id = ? AND kind = 'label'", [$to, $from]);
    }

    private function account(string $key): User
    {
        return $this->accounts->userFor($key) ?? throw new DemoScenarioException(sprintf('Etiketten: Demo-Konto «%s» fehlt.', $key));
    }

    /** @return array{address: string, self: list<string>, none: list<string>, orders: list<array<string, mixed>>, cart: list<array<string, mixed>>} */
    private function def(): array
    {
        return json_decode((string) file_get_contents(DemoDepartmentInventorySeedService::FILE), true, 512, JSON_THROW_ON_ERROR)['labels'];
    }
}
