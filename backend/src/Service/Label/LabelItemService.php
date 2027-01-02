<?php

declare(strict_types=1);

namespace App\Service\Label;

use App\Entity\Address;
use App\Entity\LabelItem;
use App\Entity\LabelOrder;
use App\Entity\LabelProduct;
use App\Entity\LogDepMaterial;
use App\Entity\MaterialBatch;
use App\Entity\PublicCode;
use App\Entity\ShopCartItem;
use App\Entity\StorageRack;
use App\Entity\StorageSlot;
use App\Entity\User;
use App\Service\Log\LogService;
use App\Service\Public\PublicCodeService;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Beschriftete Etiketten für bestehende Objekte (knowledge/02_core/02_Public-Codes-und-QR.md): Auswahl, Warenkorb des
 * Departments, Bestellung. Es entstehen weder Material noch Bestand; jedes Objekt behält seinen Code.
 * Rechte des Departments prüft der Aufrufer.
 */
final class LabelItemService
{
    /** Vorlage => [Version, Grösse in mm]. Aussehen: `frontend/src/print/labelTemplates.ts`; ändert es sich, steigt die Version. */
    public const TEMPLATES = [
        'small' => [1, '50x25'],
        'tool' => [1, '60x30'],
        'standard' => [1, '76x25'],
        'crate' => [1, '100x50'],
        'large' => [1, '100x100'],
        'contents' => [1, '100x150'],
        'shelf_barcode' => [1, '76x25'],
        'slot_barcode' => [1, '76x15'],
    ];

    private const MAX_COPIES = 20;
    private const MAX_LABELS = 2000;
    private const ENTITY_CLASSES = [
        'batch' => MaterialBatch::class,
        'storage_address' => Address::class,
        'storage_rack' => StorageRack::class,
        'storage_slot' => StorageSlot::class,
    ];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly LabelOrderService $orders,
        private readonly PublicCodeService $publicCodes,
        private readonly LogService $logs,
        private readonly LabelOrderNotifier $notifier,
        private readonly LabelLog $labelLog,
    ) {
    }

    /**
     * Alles, was ein Etikett tragen kann: aktive Chargen und Einzelstücke (eine Kiste einer Kombo unter dem Namen der Kombo),
     * Lagerorte, Regale und Fächer.
     *
     * @return list<array{entity_type: string, entity_id: string, kind: string, title: string, detail: string, contents: list<string>, line: string, category_id: string|null, category: string|null, address_id: string|null, address: string|null, rack_id: string|null, rack: string|null, slot: string|null, origin: string, public_code: string|null, public_url: string|null}>
     */
    public function objects(string $departmentId): array
    {
        $connection = $this->entityManager->getConnection();
        $codes = [];
        foreach ($connection->iterateAssociative('SELECT entity_type, entity_id, public_code, label_origin FROM public_code WHERE department_id = ? AND status = ? AND entity_type IN (?)', [$departmentId, PublicCode::STATUS_ACTIVE, array_keys(self::ENTITY_CLASSES)], [2 => ArrayParameterType::STRING]) as $code) {
            $codes[$code['entity_type'] . ':' . $code['entity_id']] = ['origin' => $code['label_origin'] ?? 'unknown', 'public_code' => $code['public_code'], 'public_url' => $this->publicCodes->buildQrUrl((string) $code['public_code'])];
        }
        $noCode = ['origin' => PublicCode::LABEL_NONE, 'public_code' => null, 'public_url' => null];
        $contents = [];
        // Inhalt einer Kiste: was darin eingelagert ist, bei einer Kombo die Stückliste.
        foreach ($connection->iterateAssociative(
            "SELECT s.batch_id, s.name, SUM(s.qty) AS qty FROM (
                SELECT a.container_batch_id AS batch_id, m.name, a.qty FROM batch_storage_allocation a JOIN material_batch b ON b.id = a.batch_id JOIN material_item m ON m.id = b.material_item_id WHERE a.department_id = :department AND a.container_batch_id IS NOT NULL
                UNION ALL
                SELECT COALESCE(k.linked_container_batch_id, b.id), m.name, c.qty FROM material_combo_component c JOIN material_item k ON k.id = c.parent_material_id AND k.material_type = 'physical_combo' AND k.deleted_at IS NULL JOIN material_item m ON m.id = c.component_material_id LEFT JOIN material_batch b ON b.material_item_id = k.id AND k.linked_container_batch_id IS NULL
                WHERE k.department_id = :department AND (c.component_batch_id IS NULL OR c.component_batch_id IS DISTINCT FROM k.linked_container_batch_id)
             ) s WHERE s.batch_id IS NOT NULL GROUP BY s.batch_id, s.name ORDER BY s.name",
            ['department' => $departmentId],
        ) as $row) {
            $contents[$row['batch_id']][] = $row['qty'] . ' × ' . $row['name'];
        }
        $rows = $connection->fetchAllAssociative(
            "SELECT b.id, COALESCE(k.name, m.name) AS title, TRIM(COALESCE(b.serial_number, '')) AS serial, TRIM(COALESCE(b.label, '')) AS label,
                COUNT(*) OVER (PARTITION BY m.id) AS batches, m.tracking_type,
                (b.is_container OR m.is_container OR k.id IS NOT NULL OR m.material_type = 'physical_combo') AS crate,
                c.id AS category_id, c.name AS category, ad.id AS address_id, COALESCE(ad.name, ad.street) AS address, r.id AS rack_id, r.name AS rack, s.name AS slot
             FROM material_batch b
             JOIN material_item m ON m.id = b.material_item_id
             LEFT JOIN LATERAL (SELECT k.id, k.name FROM material_item k WHERE k.linked_container_batch_id = b.id AND k.material_type = 'physical_combo' AND k.deleted_at IS NULL ORDER BY k.name, k.id LIMIT 1) k ON true
             LEFT JOIN LATERAL (SELECT a.rack_id, a.slot_id FROM batch_storage_allocation a WHERE a.batch_id = b.id AND a.rack_id IS NOT NULL ORDER BY a.qty DESC, a.id LIMIT 1) a ON true
             LEFT JOIN category c ON c.id = m.category_id
             LEFT JOIN storage_rack r ON r.id = COALESCE(a.rack_id, b.rack_id)
             LEFT JOIN storage_slot s ON s.id = COALESCE(a.slot_id, b.slot_id)
             LEFT JOIN address ad ON ad.id = COALESCE(r.storage_address_id, b.storage_address_id, m.storage_address_id)
             WHERE m.department_id = ? AND m.deleted_at IS NULL AND m.material_type <> 'virtual_combo' AND b.status = 'active'
               AND (m.tracking_type <> 'serialized' OR TRIM(COALESCE(b.serial_number, '')) <> '')
             ORDER BY title, serial, label, b.id",
            [$departmentId],
        );
        $objects = [];
        foreach ($rows as $row) {
            $crate = (bool) $row['crate'];
            $objects[] = [
                'entity_type' => 'batch',
                'entity_id' => (string) $row['id'],
                'kind' => $crate ? 'crate' : ($row['tracking_type'] === 'serialized' ? 'device' : 'small'),
                'title' => (string) $row['title'],
                // Der Chargenname steht nur auf dem Etikett, wenn er Chargen desselben Materials unterscheidet.
                'detail' => $row['serial'] !== '' ? $row['serial'] : ($row['batches'] > 1 ? $row['label'] : ''),
                'contents' => $contents[$row['id']] ?? [],
                'line' => $row['serial'] !== '' ? $row['serial'] : $row['label'],
            ] + $this->place($row) + ($codes['batch:' . $row['id']] ?? $noCode);
        }
        $storage = $connection->fetchAllAssociative(
            "SELECT 'storage_address' AS type, ad.id, COALESCE(ad.name, ad.street) AS title, '' AS detail, ad.id AS address_id, COALESCE(ad.name, ad.street) AS address, NULL AS rack_id, NULL AS rack, NULL AS slot, 0 AS level FROM address ad WHERE ad.department_id = :department AND ad.type = 'storage' AND ad.deleted_at IS NULL
             UNION ALL
             SELECT 'storage_rack', r.id, r.name, COALESCE(ad.name, ad.street, ''), ad.id, COALESCE(ad.name, ad.street), r.id, r.name, NULL, 1 FROM storage_rack r LEFT JOIN address ad ON ad.id = r.storage_address_id WHERE r.department_id = :department AND r.is_active
             UNION ALL
             SELECT 'storage_slot', s.id, r.name || ' · ' || s.name, COALESCE(ad.name, ad.street, ''), ad.id, COALESCE(ad.name, ad.street), r.id, r.name, s.name, 2 FROM storage_slot s JOIN storage_rack r ON r.id = s.rack_id LEFT JOIN address ad ON ad.id = r.storage_address_id WHERE r.department_id = :department AND r.is_active AND s.is_active
             ORDER BY address, level, title",
            ['department' => $departmentId],
        );
        foreach ($storage as $row) {
            $objects[] = [
                'entity_type' => (string) $row['type'],
                'entity_id' => (string) $row['id'],
                'kind' => 'storage',
                'title' => (string) $row['title'],
                'detail' => (string) $row['detail'],
                'contents' => [],
                'line' => '',
            ] + $this->place($row) + ($codes[$row['type'] . ':' . $row['id']] ?? $noCode);
        }

        return $objects;
    }

    /** @return array{items: list<array<string, mixed>>, blanks: list<array<string, mixed>>, products: list<array<string, mixed>>, labels: int, codes: int, price_cents: int, shipping_cents: int, address: string, enabled: bool} beschriftete (`items`) und vorgedruckte (`blanks`) Etiketten; `labels` und `codes` zählen die beschrifteten */
    public function cart(string $departmentId): array
    {
        $cart = $this->resolve($departmentId);

        return [
            'items' => array_map(static fn (array $row): array => [
                'id' => $row['item']->getId(),
                'product_id' => $row['item']->getProduct()->getId(),
                'copies' => $row['item']->getCopies(),
            ] + $row['object'], $cart['rows']),
            'blanks' => array_map(static fn (array $row): array => [
                'id' => $row['item']->getId(),
                'product_id' => $row['item']->getRefId(),
                'name' => $row['product']?->getName(),
                'size' => $row['product']?->getSize(),
                'quantity' => $row['item']->getQuantity(),
                'copies' => $row['item']->getCopies(),
                'prices' => $row['price'] === null ? [] : $row['product']?->toArray()['prices'],
                // null = nicht mehr im Angebot: bleibt sichtbar, wird aber nicht bestellt.
                'price_cents' => $row['price'],
            ], $cart['blanks']),
            'products' => $this->orders->namedProducts($departmentId),
            'labels' => $cart['labels'],
            'codes' => $cart['codes'],
            'price_cents' => $cart['price'],
            'shipping_cents' => $cart['shipping'],
            'address' => $this->orders->defaultAddress($departmentId),
            'enabled' => $this->orders->isEnabled(),
        ];
    }

    /** @param array<array-key, mixed> $items je {entity_type, entity_id, product_id, copies}; dasselbe Etikett ein zweites Mal ändert nur die Anzahl */
    public function addToCart(string $departmentId, array $items): void
    {
        $this->orders->assertEnabled();
        if (!$this->orders->canOrder($departmentId)) {
            throw new BadRequestHttpException('Etiketten gibt es nur für aktive, normale Departments');
        }
        if ($items === [] || \count($items) > self::MAX_LABELS) {
            throw new BadRequestHttpException(sprintf('items: 1 bis %d', self::MAX_LABELS));
        }
        $objects = $this->objectsByKey($departmentId);
        $this->locked($departmentId, function () use ($departmentId, $items, $objects): void {
            $existing = [];
            foreach ($this->cartItems($departmentId) as $item) {
                $existing[$this->key($item) . ':' . $item->getProduct()->getId()] = $item;
            }
            foreach ($items as $data) {
                $data = \is_array($data) ? $data : [];
                [$type, $id, $productId, $copies] = [$data['entity_type'] ?? null, $data['entity_id'] ?? null, $data['product_id'] ?? null, $data['copies'] ?? null];
                if (!\is_string($type) || !\is_string($id) || !\is_string($productId) || !\is_int($copies) || $copies < 1 || $copies > self::MAX_COPIES) {
                    throw new BadRequestHttpException(sprintf('Objekt, Vorlage und Anzahl (1 bis %d) sind nötig', self::MAX_COPIES));
                }
                if (!isset($objects["$type:$id"])) {
                    throw new NotFoundHttpException('Dieses Objekt kann kein Etikett tragen');
                }
                $product = $this->entityManager->find(LabelProduct::class, $productId);
                if ($product === null || !$product->isActive() || $product->getTemplate() === null) {
                    throw new ConflictHttpException('Dieses Angebot gibt es nicht mehr');
                }
                $key = "$type:$id:$productId";
                if (isset($existing[$key])) {
                    $existing[$key]->setCopies($copies);
                    continue;
                }
                $existing[$key] = new LabelItem($departmentId, $product, $type, $id, $copies);
                $this->entityManager->persist($existing[$key]);
            }
            $this->entityManager->flush();
        });
    }

    /** Vorgedruckte Etiketten; dieselbe Wahl ein zweites Mal ändert nur die Anzahl. */
    public function addBlank(string $departmentId, string $productId, int $quantity, int $copies): void
    {
        $this->orders->assertEnabled();
        if (!$this->orders->canOrder($departmentId)) {
            throw new BadRequestHttpException('Etiketten gibt es nur für aktive, normale Departments');
        }
        if ($copies < 1 || $copies > LabelOrderService::MAX_COPIES || $quantity % $copies !== 0) {
            throw new BadRequestHttpException(sprintf('Kopien pro Code: 1 bis %d, und die Anzahl Etiketten muss aufgehen', LabelOrderService::MAX_COPIES));
        }
        if ($this->blankPrice($this->entityManager->find(LabelProduct::class, $productId), $quantity) === null) {
            throw new ConflictHttpException('Dieses Angebot gibt es nicht mehr');
        }
        $this->locked($departmentId, function () use ($departmentId, $productId, $quantity, $copies): void {
            $key = ['departmentId' => $departmentId, 'kind' => ShopCartItem::KIND_LABEL, 'refId' => $productId, 'copies' => $copies];
            $item = $this->entityManager->getRepository(ShopCartItem::class)->findOneBy($key) ?? new ShopCartItem($departmentId, ShopCartItem::KIND_LABEL, $productId, $quantity, $copies);
            $item->setQuantity($quantity);
            $this->entityManager->persist($item);
            $this->entityManager->flush();
        });
    }

    private function blankPrice(?LabelProduct $product, int $quantity): ?int
    {
        return $product?->isActive() && $product->getTemplate() === null ? $product->priceFor($quantity) : null;
    }

    /** @param list<string>|null $ids null = Warenkorb leeren */
    public function removeFromCart(string $departmentId, ?array $ids): void
    {
        $this->locked($departmentId, function () use ($departmentId, $ids): void {
            foreach ($this->cartItems($departmentId) as $item) {
                if ($ids === null || \in_array($item->getId(), $ids, true)) {
                    $this->entityManager->remove($item);
                }
            }
            $this->entityManager->flush();
        });
    }

    /**
     * Bestellt alle Etiketten im Warenkorb: je vorgedruckte Position eine Bestellung (eigener Code-Block, eigenes PDF), die
     * beschrifteten zusammen eine. Der Versand fällt einmal an und steht bei der ersten. `$expectedCents` ist der angezeigte
     * Gesamtpreis; `$checkoutKey` verhindert, dass erneutes Senden zweimal bestellt.
     *
     * @return non-empty-list<LabelOrder>
     */
    public function order(string $departmentId, string $address, int $expectedCents, string $checkoutKey, User $actor): array
    {
        $address = $this->orders->deliveryAddress($address);
        $new = false;
        $orders = $this->locked($departmentId, function () use ($departmentId, $address, $expectedCents, $checkoutKey, $actor, &$new): array {
            $done = $this->entityManager->getRepository(LabelOrder::class)->findBy(['departmentId' => $departmentId, 'checkoutKey' => $checkoutKey], ['id' => 'ASC']);
            if ($done !== []) {
                return $done;
            }
            $this->orders->assertEnabled();
            $cart = $this->resolve($departmentId);
            $blanks = array_values(array_filter($cart['blanks'], static fn (array $row): bool => $row['price'] !== null));
            if ($cart['rows'] === [] && $blanks === []) {
                throw new ConflictHttpException('Im Warenkorb sind keine Etiketten mehr');
            }
            if ($cart['labels'] > self::MAX_LABELS) {
                throw new BadRequestHttpException(sprintf('Eine Bestellung kann höchstens %d Etiketten enthalten', self::MAX_LABELS));
            }
            if ($cart['price'] + $cart['shipping'] !== $expectedCents) {
                throw new ConflictHttpException('Warenkorb oder Preis haben sich geändert. Bitte prüfe die Bestellung noch einmal.');
            }
            $new = true;
            $orders = [];
            foreach ($blanks as ['item' => $item, 'product' => $product, 'price' => $price]) {
                \assert($product !== null && $price !== null);
                $orders[] = new LabelOrder($departmentId, $product, $item->getQuantity(), $price, $address, $actor->getId(), $item->getCopies());
                $this->entityManager->remove($item);
            }
            $products = array_values($cart['products']);
            $named = $products === [] ? null : LabelOrder::named($departmentId, $products, $cart['labels'], $cart['codes'], $cart['namedPrice'], 0, $address, $actor->getId());
            if ($named !== null) {
                $orders[] = $named;
            }
            foreach ($orders as $i => $order) {
                $this->entityManager->persist($order->inCheckout($checkoutKey, $i === 0 ? $cart['shipping'] : 0));
            }
            $codes = [];
            foreach ($named === null ? [] : $cart['rows'] as ['item' => $item, 'object' => $object]) {
                $code = $codes[$this->key($item)] ??= $this->ensureCode($item, $actor);
                $template = (string) $item->getProduct()->getTemplate();
                $item->putInOrder($named, [
                    'template' => $template,
                    'version' => self::TEMPLATES[$template][0],
                    'size' => $item->getProduct()->getSize(),
                    'title' => $object['title'],
                    'detail' => $object['detail'],
                    'contents' => $template === 'contents' ? $object['contents'] : [],
                ], $code);
            }
            foreach ($codes as $code) {
                $code->setLabelOrigin(PublicCode::LABEL_ORDERED);
            }
            foreach ($orders as $order) {
                $this->logs->complete(new LogDepMaterial('label_order.submitted', 'label_order', (string) $order->getId(), [], $order->toArray(), null), $departmentId, $actor);
            }
            $this->entityManager->flush();
            if ($named !== null) {
                $this->labelLog->order($named, 'batch.label_ordered', $actor);
                $this->entityManager->flush();
            }

            return $orders;
        });
        \assert($orders !== []);
        if ($new) {
            $this->notifier->notify($orders, 'submitted');
        }

        return $orders;
    }

    /**
     * Alter Bestand ohne Angabe («Unbekannt»): selbst gedruckt oder kein Etikett. Sonst folgt der Stand nur aus Vorgängen.
     *
     * @param array<array-key, mixed> $items je {entity_type, entity_id}
     */
    public function setOrigin(string $departmentId, array $items, string $origin, User $actor): void
    {
        if (!\in_array($origin, [PublicCode::LABEL_NONE, PublicCode::LABEL_SELF], true)) {
            throw new BadRequestHttpException('Unbekannte Herkunft');
        }
        $objects = $this->objectsByKey($departmentId);
        $this->locked($departmentId, function () use ($items, $origin, $objects, $actor): void {
            $changed = [];
            foreach ($items as $data) {
                [$type, $id] = \is_array($data) ? [$data['entity_type'] ?? null, $data['entity_id'] ?? null] : [null, null];
                if (!\is_string($type) || !\is_string($id) || !isset($objects["$type:$id"])) {
                    throw new NotFoundHttpException('Dieses Objekt kann kein Etikett tragen');
                }
                $code = $this->ensureCodeFor($type, $id, $actor);
                if ($code->getLabelOrigin() !== null) {
                    throw new ConflictHttpException('Der Stand dieses Etiketts ist bekannt und lässt sich nicht von Hand ändern');
                }
                if ($type === 'batch') {
                    $changed[] = ['batch_id' => $id, 'public_code' => $code->getPublicCode(), 'old' => 'unknown', 'new' => $origin];
                }
                $code->setLabelOrigin($origin);
            }
            $this->labelLog->write('batch.label_origin', $changed, [], $actor);
            $this->entityManager->flush();
        });
    }

    /**
     * Was gedruckt wird, und nur das: Texte, Code und Anzahl je Position.
     *
     * @param list<string> $orderIds
     * @return list<array<string, mixed>>
     */
    public function printData(array $orderIds): array
    {
        $rows = [];
        foreach ($orderIds as $orderId) {
            $order = $this->orders->printable($orderId);
            foreach ($this->entityManager->getRepository(LabelItem::class)->findBy(['order' => $order], ['id' => 'ASC']) as $item) {
                $code = (string) $item->getPublicCode();
                $rows[] = ['number' => $order->getNumber(), 'copies' => $item->getCopies(), 'public_code' => $code, 'public_url' => $this->publicCodes->buildQrUrl($code)] + ($item->getSnapshot() ?? []);
            }
        }
        // Gleiche Grösse und gleicher Name liegen im Ausdruck beieinander.
        usort($rows, static fn (array $a, array $b): int => [$a['size'] ?? '', $a['number'], $a['title'] ?? '', $a['detail'] ?? ''] <=> [$b['size'] ?? '', $b['number'], $b['title'] ?? '', $b['detail'] ?? '']);

        return $rows;
    }

    /**
     * Warenkorb mit heutigen Texten und Preisen. Gelöschte Objekte und eingestellte Vorlagen zählen nicht mehr.
     *
     * Vorgedruckte Positionen bleiben mit Preis null sichtbar, wenn es das Angebot nicht mehr gibt.
     *
     * @return array{rows: list<array{item: LabelItem, object: array<string, mixed>}>, blanks: list<array{item: ShopCartItem, product: LabelProduct|null, price: int|null}>, products: array<string, LabelProduct>, labels: int, codes: int, namedPrice: int, price: int, shipping: int}
     */
    private function resolve(string $departmentId): array
    {
        $items = $this->cartItems($departmentId);
        $objects = $items === [] ? [] : $this->objectsByKey($departmentId);
        $rows = $products = $quantities = $keys = [];
        foreach ($items as $item) {
            $object = $objects[$this->key($item)] ?? null;
            $product = $item->getProduct();
            if ($object === null || !$product->isActive() || $product->getTemplate() === null) {
                continue;
            }
            $rows[] = ['item' => $item, 'object' => $object];
            $products[(string) $product->getId()] = $product;
            $quantities[(string) $product->getId()] = ($quantities[(string) $product->getId()] ?? 0) + $item->getCopies();
            $keys[$this->key($item)] = true;
        }
        $price = $shipping = 0;
        foreach ($products as $id => $product) {
            $price += $product->pricePerPiece($quantities[$id]);
            $shipping = max($shipping, $product->getShippingCents());
        }
        $namedPrice = $price;
        $blanks = [];
        foreach ($this->entityManager->getRepository(ShopCartItem::class)->findBy(['departmentId' => $departmentId, 'kind' => ShopCartItem::KIND_LABEL], ['createdAt' => 'ASC', 'id' => 'ASC']) as $item) {
            $product = $this->entityManager->find(LabelProduct::class, $item->getRefId());
            $blank = $this->blankPrice($product, $item->getQuantity());
            $blanks[] = ['item' => $item, 'product' => $product, 'price' => $blank];
            if ($blank !== null) {
                $price += $blank;
                $shipping = max($shipping, (int) $product?->getShippingCents());
            }
        }

        return ['rows' => $rows, 'blanks' => $blanks, 'products' => $products, 'labels' => array_sum($quantities), 'codes' => \count($keys), 'namedPrice' => $namedPrice, 'price' => $price, 'shipping' => $shipping];
    }

    /** @return list<LabelItem> */
    private function cartItems(string $departmentId): array
    {
        return $this->entityManager->getRepository(LabelItem::class)->findBy(['departmentId' => $departmentId, 'order' => null], ['createdAt' => 'ASC', 'id' => 'ASC']);
    }

    /** @return array<string, array<string, mixed>> */
    private function objectsByKey(string $departmentId): array
    {
        return array_column(array_map(static fn (array $object): array => ['key' => $object['entity_type'] . ':' . $object['entity_id'], 'object' => $object], $this->objects($departmentId)), 'object', 'key');
    }

    private function key(LabelItem $item): string
    {
        return $item->getEntityType() . ':' . $item->getEntityId();
    }

    private function ensureCode(LabelItem $item, User $actor): PublicCode
    {
        return $this->ensureCodeFor($item->getEntityType(), $item->getEntityId(), $actor);
    }

    private function ensureCodeFor(string $type, string $id, User $actor): PublicCode
    {
        $entity = $this->entityManager->find(self::ENTITY_CLASSES[$type], $id);

        return match (true) {
            $entity instanceof MaterialBatch => $this->publicCodes->ensureBatchPublicCode($entity, $actor->getId()),
            $entity instanceof Address => $this->publicCodes->ensureStorageAddressPublicCode($entity, $actor->getId()),
            $entity instanceof StorageRack => $this->publicCodes->ensureStorageRackPublicCode($entity, $actor->getId()),
            $entity instanceof StorageSlot => $this->publicCodes->ensureStorageSlotPublicCode($entity, $actor->getId()),
            default => throw new NotFoundHttpException('Dieses Objekt gibt es nicht mehr'),
        };
    }

    /**
     * @param array<string, mixed> $row
     * @return array{category_id: string|null, category: string|null, address_id: string|null, address: string|null, rack_id: string|null, rack: string|null, slot: string|null}
     */
    private function place(array $row): array
    {
        return array_map(static fn (string $key): ?string => isset($row[$key]) ? (string) $row[$key] : null, ['category_id' => 'category_id', 'category' => 'category', 'address_id' => 'address_id', 'address' => 'address', 'rack_id' => 'rack_id', 'rack' => 'rack', 'slot' => 'slot']);
    }

    /**
     * Ein Warenkorb je Department: gleichzeitige Klicks laufen nacheinander.
     *
     * @template T
     * @param \Closure(): T $action
     * @return T
     */
    private function locked(string $departmentId, \Closure $action): mixed
    {
        return $this->entityManager->getConnection()->transactional(function () use ($departmentId, $action): mixed {
            $this->entityManager->getConnection()->executeStatement('SELECT pg_advisory_xact_lock(hashtext(?))', ['label_cart:' . $departmentId]);

            return $action();
        });
    }
}
