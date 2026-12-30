<?php

declare(strict_types=1);

namespace App\Service\Shop;

use App\Entity\DepartmentGrossanlassOffer;
use App\Entity\DepartmentGrossanlassOfferReservation;
use App\Entity\LabelOrder;
use App\Entity\ShopCartItem;
use App\Entity\SupplierOrder;
use App\Entity\User;
use App\Service\Grossanlass\GrossanlassOfferService;
use App\Service\Label\LabelItemService;
use App\Service\Label\LabelOrderService;
use App\Service\Supplier\SupplierOrderService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Ein Warenkorb und ein Checkout für den ganzen Shop (knowledge/02_core/02_Public-Codes-und-QR.md). Je Anbieter entsteht ein
 * eigener Vorgang: Etiketten als {@see LabelOrder}, Weiterverkauf als Reservierung beim Anlass, Lieferanten als {@see SupplierOrder}. Der Warenkorb reserviert nichts;
 * Preise und Mengen rechnet immer der Server. Rechte des Departments prüft der Aufrufer.
 *
 * Mit Department liegt der Warenkorb hier, sonst im Browser (nur Weiterverkauf, als `items` mitgeschickt).
 */
final class ShopCartService
{
    /** Höchstens so viele Positionen im Warenkorb des Browsers; jede zählt beim Absenden für die Ratenbegrenzung (20 je Minute). */
    public const MAX_BROWSER_ITEMS = 15;
    private const LABELS = 'labels';
    private const SUPPLIER = 'supplier:';

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly LabelItemService $labels,
        private readonly LabelOrderService $labelOrders,
        private readonly GrossanlassOfferService $offers,
        private readonly SupplierOrderService $supplierOrders,
    ) {
    }

    /** @return array{labels: array<string, mixed>, shops: list<array<string, mixed>>, suppliers: list<array<string, mixed>>} */
    public function cart(string $departmentId, User $user): array
    {
        return ['labels' => $this->labels->cart($departmentId), 'shops' => $this->shops($this->lines($departmentId), $user), 'suppliers' => $this->supplierOrders->cart($departmentId)];
    }

    /**
     * Legt Positionen hinein; dieselbe Position ein zweites Mal ändert nur die Menge. Nicht mehr sichtbare Angebote fallen weg.
     *
     * @param array<array-key, mixed> $items je {kind: label, ref_id, quantity, copies} oder {kind: offer|article, ref_id, quantity}
     */
    public function put(string $departmentId, array $items, User $user): void
    {
        if ($items === [] || \count($items) > 100) {
            throw new BadRequestHttpException('items: 1 bis 100');
        }
        $quantities = [ShopCartItem::KIND_OFFER => [], ShopCartItem::KIND_ARTICLE => []];
        foreach ($items as $item) {
            [$kind, $refId, $quantity, $copies] = \is_array($item) ? [$item['kind'] ?? null, $item['ref_id'] ?? null, $item['quantity'] ?? null, $item['copies'] ?? 1] : [null, null, null, null];
            if (!\in_array($kind, [ShopCartItem::KIND_LABEL, ...array_keys($quantities)], true) || !\is_string($refId) || !\is_int($quantity) || !\is_int($copies) || $quantity < 1 || $quantity > 100_000) {
                throw new BadRequestHttpException('kind, ref_id und quantity sind nötig');
            }
            if ($kind === ShopCartItem::KIND_LABEL) {
                $this->labels->addBlank($departmentId, $refId, $quantity, $copies);
            } else {
                $quantities[$kind][$refId] = $quantity;
            }
        }
        $found = array_filter([
            ShopCartItem::KIND_OFFER => $this->visibleOffers($quantities[ShopCartItem::KIND_OFFER], $user),
            ShopCartItem::KIND_ARTICLE => array_values(array_filter(array_map(\strval(...), array_keys($quantities[ShopCartItem::KIND_ARTICLE])), fn (string $id): bool => $this->supplierOrders->isAvailable($departmentId, $id))),
        ]);
        if ($found === [] && array_filter($quantities) !== []) {
            throw new ConflictHttpException('Dieses Angebot gibt es nicht mehr');
        }
        $this->entityManager->getConnection()->transactional(function () use ($departmentId, $quantities, $found): void {
            $this->lock('shop_cart:' . $departmentId);
            foreach ($found as $kind => $ids) {
                foreach ($ids as $id) {
                    $item = $this->entityManager->getRepository(ShopCartItem::class)->findOneBy(['departmentId' => $departmentId, 'kind' => $kind, 'refId' => $id])
                        ?? new ShopCartItem($departmentId, $kind, $id, $quantities[$kind][$id]);
                    $item->setQuantity($quantities[$kind][$id]);
                    $this->entityManager->persist($item);
                }
            }
            $this->entityManager->flush();
        });
    }

    /**
     * @param array<string, int> $quantities Angebot => Menge
     * @return list<string> davon heute sichtbare Angebote
     */
    private function visibleOffers(array $quantities, User $user): array
    {
        $lines = [];
        foreach ($this->entityManager->getRepository(DepartmentGrossanlassOffer::class)->findBy(['id' => array_keys($quantities)]) as $offer) {
            $lines[] = ['shop_id' => $offer->getDepartmentId(), 'offer_id' => $offer->getId(), 'quantity' => $quantities[$offer->getId()]];
        }
        $found = [];
        foreach ($this->shops($lines, $user) as $shop) {
            foreach ($shop['items'] as $item) {
                if ($item['problem'] !== 'gone') {
                    $found[] = $item['offer_id'];
                }
            }
        }

        return $found;
    }

    /** @param list<string> $ids */
    public function remove(string $departmentId, array $ids): void
    {
        $this->entityManager->createQuery('DELETE FROM ' . ShopCartItem::class . ' i WHERE i.departmentId = :department AND i.id IN (:ids)')->execute(['department' => $departmentId, 'ids' => $ids]);
    }

    /**
     * Weiterverkauf je Anlass mit heutigen Preisen und Mengen. `problem`: `gone` = nicht mehr verfügbar, `less` = weniger verfügbar
     * als gewünscht; solche Positionen zählen nicht zum Total und werden nicht gesendet.
     *
     * @param list<array{shop_id: string, offer_id: string, quantity: int, id?: string, title?: string}> $lines
     * @return list<array{id: string, name: string|null, closes_at: string|null, items: list<array<string, mixed>>, total_cents: int}>
     */
    public function shops(array $lines, ?User $viewer): array
    {
        $byShop = [];
        foreach ($lines as $line) {
            $byShop[$line['shop_id']][] = $line;
        }
        $shops = [];
        foreach ($byShop as $shopId => $shopLines) {
            $shop = $this->offers->publicOffers((string) $shopId, false, $viewer);
            $offers = array_column($shop['offers'], null, 'id');
            $items = [];
            $total = 0;
            foreach ($shopLines as $line) {
                $offer = $offers[$line['offer_id']] ?? null;
                $problem = $offer === null || $offer['available'] < 1 ? 'gone' : ($offer['available'] < $line['quantity'] ? 'less' : null);
                $price = (int) round(($offer['price_chf'] ?? 0) * 100);
                $total += $problem === null ? $price * $line['quantity'] : 0;
                $items[] = [
                    'id' => $line['id'] ?? $line['offer_id'],
                    'offer_id' => $line['offer_id'],
                    'title' => $offer['title'] ?? $line['title'] ?? null,
                    'quantity' => $line['quantity'],
                    'available' => $offer['available'] ?? 0,
                    'price_cents' => $offer === null ? null : $price,
                    'pickup_place' => $offer['pickup_place'] ?? null,
                    'path' => $offer['path'] ?? null,
                    'problem' => $problem,
                ];
            }
            $shops[] = ['id' => (string) $shopId, 'name' => $shop['shop_name'], 'closes_at' => $shop['closes_at'], 'items' => $items, 'total_cents' => $total];
        }

        return $shops;
    }

    /**
     * Ein Checkout: Kontakt einmal, je Anbieter ein Vorgang. Scheitert einer, gehen die anderen trotzdem durch; seine Positionen
     * bleiben im Warenkorb. `key` vergibt der Browser je Absenden: Dasselbe Absenden ein zweites Mal bestellt nichts doppelt.
     *
     * @param array<array-key, mixed> $data {key, contact: {name, email, phone, address, note?: Bemerkung an Lieferanten}, expected: {labels|Anlass-ID|supplier:Firmen-ID: angezeigtes Total in Rappen}}
     * @param list<array{shop_id: string, offer_id: string, quantity: int}>|null $browserLines Warenkorb des Browsers, ohne Department
     * @return list<array{provider: string, ok: bool, message: string|null, numbers: list<string>, offers: list<string>}>
     */
    public function checkout(array $data, ?string $departmentId, ?User $user, ?array $browserLines = null): array
    {
        $key = $data['key'] ?? null;
        $expected = \is_array($data['expected'] ?? null) ? $data['expected'] : [];
        $contact = \is_array($data['contact'] ?? null) ? $data['contact'] : [];
        if (!\is_string($key) || preg_match('/^[0-9a-f-]{36}$/', $key) !== 1 || $expected === [] || \count($expected) > 100 || $expected !== array_filter($expected, \is_int(...))) {
            throw new BadRequestHttpException('key, contact und expected sind nötig');
        }
        // Falsche Angaben halten alles auf, bevor ein Anbieter etwas bekommt.
        if (array_diff_key($expected, [self::LABELS => true]) !== []) {
            try {
                GrossanlassOfferService::contact($contact);
            } catch (\InvalidArgumentException $e) {
                throw new BadRequestHttpException($e->getMessage());
            }
        }
        $address = \is_string($contact['address'] ?? null) ? $contact['address'] : '';
        if (isset($expected[self::LABELS])) {
            $this->labelOrders->deliveryAddress($address);
        }

        $results = [];
        foreach ($expected as $provider => $cents) {
            $provider = (string) $provider;
            $numbers = $offers = [];
            try {
                if (str_starts_with($provider, self::SUPPLIER)) {
                    if ($departmentId === null || $user === null) {
                        throw new BadRequestHttpException('Lieferanten gibt es nur für Departments');
                    }
                    $numbers = [$this->requestFrom(substr($provider, \strlen(self::SUPPLIER)), $contact, $cents, $key, $departmentId, $user)];
                } elseif ($provider !== self::LABELS) {
                    $offers = $this->reserve($provider, $contact, $cents, $key, $departmentId, $user, $browserLines);
                } elseif ($departmentId !== null && $user !== null) {
                    $numbers = array_map(static fn (LabelOrder $order): string => $order->getNumber(), $this->labels->order($departmentId, $address, $cents, $key, $user));
                } else {
                    throw new BadRequestHttpException('Etiketten gibt es nur für Departments');
                }
                $results[] = ['provider' => $provider, 'ok' => true, 'message' => null, 'numbers' => $numbers, 'offers' => $offers];
            } catch (HttpExceptionInterface|\InvalidArgumentException $e) {
                $results[] = ['provider' => $provider, 'ok' => false, 'message' => $e->getMessage(), 'numbers' => [], 'offers' => []];
            }
        }

        return $results;
    }

    /**
     * @param array<array-key, mixed> $contact
     * @param list<array{shop_id: string, offer_id: string, quantity: int}>|null $browserLines
     * @return list<string> reservierte Angebote
     */
    private function reserve(string $shopId, array $contact, int $cents, string $key, ?string $departmentId, ?User $user, ?array $browserLines): array
    {
        return $this->entityManager->getConnection()->transactional(function () use ($shopId, $contact, $cents, $key, $departmentId, $user, $browserLines): array {
            // Doppelter Klick: Das zweite Absenden wartet hier und findet die Reservierungen des ersten.
            $this->lock("shop_checkout:$key:$shopId");
            $done = $this->entityManager->getRepository(DepartmentGrossanlassOfferReservation::class)->findBy(['checkoutKey' => $key, 'departmentId' => $shopId]);
            if ($done !== []) {
                return array_map(static fn (DepartmentGrossanlassOfferReservation $row): string => $row->getOfferId(), $done);
            }
            $lines = array_values(array_filter($departmentId === null ? $browserLines ?? [] : $this->lines($departmentId), static fn (array $line): bool => $line['shop_id'] === $shopId));
            $shop = $this->shops($lines, $user)[0] ?? null;
            $items = array_filter($shop['items'] ?? [], static fn (array $item): bool => $item['problem'] === null);
            if ($shop === null || $items === [] || $shop['total_cents'] !== $cents) {
                throw new ConflictHttpException('Angebot, Menge oder Preis haben sich geändert. Bitte prüfe die Positionen noch einmal.');
            }
            $this->offers->reserve($shopId, array_column($items, 'quantity', 'offer_id'), $contact, $user, $key);
            if ($departmentId !== null) {
                $this->remove($departmentId, array_column($items, 'id'));
            }

            return array_column($items, 'offer_id');
        });
    }

    /**
     * @param array<array-key, mixed> $contact
     * @return string Nummer der Anfrage
     */
    private function requestFrom(string $companyId, array $contact, int $cents, string $key, string $departmentId, User $user): string
    {
        $order = $this->entityManager->getConnection()->transactional(function () use ($companyId, $contact, $cents, $key, $departmentId, $user): SupplierOrder|string {
            $this->lock("shop_checkout:$key:$companyId");
            $done = $this->entityManager->getRepository(SupplierOrder::class)->findOneBy(['checkoutKey' => $key, 'supplierCompanyId' => $companyId, 'departmentId' => $departmentId]);
            if ($done !== null) {
                return $done->getNumber();
            }
            $order = $this->supplierOrders->request($departmentId, $companyId, GrossanlassOfferService::contact($contact), SupplierOrderService::text($contact['note'] ?? null), $cents, $key, $user);
            $this->entityManager->createQuery('DELETE FROM ' . ShopCartItem::class . ' i WHERE i.departmentId = :department AND i.kind = :kind AND i.refId IN (:ids)')
                ->execute(['department' => $departmentId, 'kind' => ShopCartItem::KIND_ARTICLE, 'ids' => array_column($order->getLines(), 'catalog_item_id')]);

            return $order;
        });
        if ($order instanceof SupplierOrder) {
            $this->supplierOrders->notifyNew($order);
        }

        return $order instanceof SupplierOrder ? $order->getNumber() : $order;
    }

    /** @return list<array{id: string, shop_id: string, offer_id: string, quantity: int, title: string}> */
    private function lines(string $departmentId): array
    {
        $lines = [];
        foreach ($this->entityManager->getRepository(ShopCartItem::class)->findBy(['departmentId' => $departmentId, 'kind' => ShopCartItem::KIND_OFFER], ['createdAt' => 'ASC', 'id' => 'ASC']) as $item) {
            $offer = $this->entityManager->find(DepartmentGrossanlassOffer::class, $item->getRefId());
            if ($offer !== null) {
                $lines[] = ['id' => (string) $item->getId(), 'shop_id' => $offer->getDepartmentId(), 'offer_id' => $offer->getId(), 'quantity' => $item->getQuantity(), 'title' => $offer->getTitle()];
            }
        }

        return $lines;
    }

    /**
     * Warenkorb des Browsers aus einer Anfrage.
     *
     * @return list<array{shop_id: string, offer_id: string, quantity: int}>
     */
    public static function browserLines(mixed $items): array
    {
        if (!\is_array($items) || $items === [] || \count($items) > self::MAX_BROWSER_ITEMS) {
            throw new BadRequestHttpException(sprintf('items: 1 bis %d', self::MAX_BROWSER_ITEMS));
        }
        $lines = [];
        foreach ($items as $item) {
            [$shopId, $offerId, $quantity] = \is_array($item) ? [$item['shop_id'] ?? null, $item['offer_id'] ?? null, $item['quantity'] ?? null] : [null, null, null];
            if (!\is_string($shopId) || !\is_string($offerId) || $shopId === '' || $offerId === '' || \strlen($shopId) > 25 || \strlen($offerId) > 25 || !\is_int($quantity) || $quantity < 1 || $quantity > 100_000) {
                throw new BadRequestHttpException('shop_id, offer_id und quantity sind nötig');
            }
            $lines[$offerId] = ['shop_id' => $shopId, 'offer_id' => $offerId, 'quantity' => $quantity];
        }

        return array_values($lines);
    }

    private function lock(string $name): void
    {
        $this->entityManager->getConnection()->executeStatement('SELECT pg_advisory_xact_lock(hashtext(?))', [$name]);
    }
}
