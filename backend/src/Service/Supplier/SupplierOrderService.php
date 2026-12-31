<?php

declare(strict_types=1);

namespace App\Service\Supplier;

use App\Entity\Department;
use App\Entity\ShopCartItem;
use App\Entity\SupplierCatalogItem;
use App\Entity\SupplierCompany;
use App\Entity\SupplierDelivery;
use App\Entity\SupplierDeliveryLine;
use App\Entity\SupplierOrder;
use App\Entity\User;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Bestellanfragen an Lieferantenfirmen: requested -> confirmed | offered | declined, offered -> confirmed (Department nimmt an).
 * Ein gesendetes Angebot ist fest, die Firma kann es nur noch zurückziehen (Entscheid PO, 2026-12-30). Bis zur Bestätigung kann das Department stornieren. Rechte prüft der Aufrufer, die Zugehörigkeit prüft diese Klasse.
 */
final class SupplierOrderService
{
    private const MAX_CENTS = 100_000_000;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly SupplierShopService $shop,
        private readonly SupplierOrderNotifier $notifier,
    ) {
    }

    /**
     * Artikel im Warenkorb des Departments je Firma mit heutigen Preisen. `problem` = `gone`: nicht mehr im Katalog, wird nicht gesendet.
     *
     * @return list<array{id: string, name: string, reachable: bool, items: list<array<string, mixed>>, total_cents: int, open_prices: bool}>
     */
    public function cart(string $departmentId): array
    {
        $byCompany = [];
        foreach ($this->entityManager->getRepository(ShopCartItem::class)->findBy(['departmentId' => $departmentId, 'kind' => ShopCartItem::KIND_ARTICLE], ['createdAt' => 'ASC', 'id' => 'ASC']) as $row) {
            $article = $this->entityManager->find(SupplierCatalogItem::class, $row->getRefId());
            if ($article !== null) {
                $byCompany[$article->getSupplierCompanyId()][] = [$row, $article];
            }
        }
        $companies = [];
        foreach ($byCompany as $companyId => $rows) {
            $company = $this->entityManager->find(SupplierCompany::class, (string) $companyId) ?? throw new \LogicException();
            $visible = array_column($this->shop->listShopCatalog($departmentId, (string) $companyId), null, 'id');
            $items = [];
            $total = 0;
            $open = false;
            foreach ($rows as [$row, $article]) {
                $known = $visible[$article->getId()] ?? null;
                // shortcut: Beträge nur in Franken; ein Artikel in anderer Währung gilt als «Preis auf Anfrage», bis Fremdwährungen nötig sind.
                $price = $known !== null && $known['unit_price'] !== null && $known['currency'] === 'CHF' ? (int) round($known['unit_price'] * 100) : null;
                $total += ($price ?? 0) * $row->getQuantity();
                $open = $open || ($known !== null && $price === null);
                $items[] = [
                    'id' => (string) $row->getId(),
                    'article_id' => (string) $article->getId(),
                    'title' => $article->getName(),
                    'sku' => $known['sku'] ?? null,
                    'quantity' => $row->getQuantity(),
                    'price_cents' => $price,
                    'problem' => $known === null ? 'gone' : null,
                ];
            }
            $companies[] = ['id' => (string) $companyId, 'name' => $company->getName(), 'reachable' => $this->notifier->companyRecipients($company) !== [], 'items' => $items, 'total_cents' => $total, 'open_prices' => $open];
        }

        return $companies;
    }

    /** Ist der Artikel für dieses Department im Shop sichtbar? */
    public function isAvailable(string $departmentId, string $articleId): bool
    {
        $article = $this->entityManager->find(SupplierCatalogItem::class, $articleId);

        return $article !== null && \in_array($articleId, array_column($this->shop->listShopCatalog($departmentId, $article->getSupplierCompanyId()), 'id'), true);
    }

    /**
     * Teil des Checkouts: eine Anfrage an eine Firma. Läuft in der Transaktion des Aufrufers; gemeldet wird danach mit {@see notifyNew()}.
     *
     * @param array{name: string, email: string, phone: string, address: string} $contact
     */
    public function request(string $departmentId, string $companyId, array $contact, ?string $note, int $expectedCents, string $key, User $user): SupplierOrder
    {
        $company = array_column($this->cart($departmentId), null, 'id')[$companyId] ?? null;
        $items = array_values(array_filter($company['items'] ?? [], static fn (array $item): bool => $item['problem'] === null));
        if ($company === null || $items === [] || $company['total_cents'] !== $expectedCents) {
            throw new ConflictHttpException('Artikel, Menge oder Preis haben sich geändert. Bitte prüfe die Positionen noch einmal.');
        }
        if (!$company['reachable']) {
            throw new ConflictHttpException('Diese Firma ist über eMatChef noch nicht erreichbar. Bitte bestelle direkt bei ihr.');
        }
        $order = new SupplierOrder($departmentId, $companyId, array_map(static fn (array $item): array => [
            'catalog_item_id' => $item['article_id'],
            'name' => $item['title'],
            'sku' => $item['sku'],
            'quantity' => $item['quantity'],
            'asked_cents' => $item['price_cents'],
            'price_cents' => $item['price_cents'],
        ], $items), $contact, $note, $key, (string) $user->getId());
        $this->entityManager->persist($order);
        $this->entityManager->flush();

        return $order;
    }

    public function notifyNew(SupplierOrder $order): void
    {
        $this->notifier->notifyCompany($order, 'new');
        $this->notifier->notifyBuyer($order, 'requested');
    }

    /** @return list<array<string, mixed>> neueste zuerst */
    public function forDepartment(string $departmentId): array
    {
        return $this->serialize(['departmentId' => $departmentId]);
    }

    /** @return list<array<string, mixed>> neueste zuerst */
    public function forCompany(string $companyId): array
    {
        return $this->serialize(['supplierCompanyId' => $companyId]);
    }

    /**
     * Die Firma antwortet, genau einmal. Weichen Preise oder Lieferkosten von der Anfrage ab, muss das Department erst annehmen.
     *
     * @param array<array-key, mixed> $data {prices: Rappen je Position, shipping_cents, reply}
     */
    public function confirm(string $companyId, string $orderId, array $data): void
    {
        $prices = $data['prices'] ?? null;
        $shipping = $data['shipping_cents'] ?? 0;
        $amounts = \is_array($prices) ? [...array_values($prices), $shipping] : [null];
        if ($amounts !== array_filter($amounts, static fn (mixed $cents): bool => \is_int($cents) && $cents >= 0 && $cents <= self::MAX_CENTS)) {
            throw new BadRequestHttpException('Bitte zu jeder Position einen Preis angeben');
        }
        $reply = self::text($data['reply'] ?? null);
        $order = $this->transition(['supplierCompanyId' => $companyId], $orderId, [SupplierOrder::STATUS_REQUESTED], function (SupplierOrder $order) use ($amounts, $reply): void {
            if (\count($amounts) !== \count($order->getLines()) + 1) {
                throw new BadRequestHttpException('Bitte zu jeder Position einen Preis angeben');
            }
            $order->price(\array_slice($amounts, 0, -1), $amounts[\count($amounts) - 1]);
            $order->setReply($reply);
            if ($order->isRepriced()) {
                $order->setStatus(SupplierOrder::STATUS_OFFERED);
            } else {
                $this->deliver($order);
            }
        });
        $this->notifier->notifyBuyer($order, $order->getStatus());
    }

    public function decline(string $companyId, string $orderId, mixed $reply): void
    {
        $reply = self::text($reply);
        $this->notifier->notifyBuyer($this->transition(['supplierCompanyId' => $companyId], $orderId, SupplierOrder::OPEN, static function (SupplierOrder $order) use ($reply): void {
            $order->setReply($reply);
            $order->setStatus(SupplierOrder::STATUS_DECLINED);
        }), 'declined');
    }

    /** @param mixed $totalCents angezeigtes Total: Bestellt wird nur, was die Person gesehen hat. */
    public function accept(string $departmentId, string $orderId, mixed $totalCents): void
    {
        $this->notifier->notifyCompany($this->transition(['departmentId' => $departmentId], $orderId, [SupplierOrder::STATUS_OFFERED], function (SupplierOrder $order) use ($totalCents): void {
            if ($order->getTotalCents() !== $totalCents) {
                throw new ConflictHttpException('Das Total hat sich geändert. Bitte prüfe das Angebot noch einmal.');
            }
            $this->deliver($order);
        }), 'accepted');
    }

    public function cancel(string $departmentId, string $orderId): void
    {
        $this->notifier->notifyCompany($this->transition(['departmentId' => $departmentId], $orderId, SupplierOrder::OPEN, static fn (SupplierOrder $order) => $order->setStatus(SupplierOrder::STATUS_CANCELLED)), 'cancelled');
    }

    /** Bestätigt und legt die Übergabe an: als Entwurf, damit die Firma Seriennummern und Lieferdatum ergänzt und sie dann übermittelt. */
    private function deliver(SupplierOrder $order): void
    {
        $company = $this->entityManager->find(SupplierCompany::class, $order->getSupplierCompanyId());
        $department = $this->entityManager->find(Department::class, $order->getDepartmentId());
        if ($company === null || $department === null) {
            throw new ConflictHttpException('Firma oder Department gibt es nicht mehr');
        }
        $delivery = (new SupplierDelivery())->setSupplierCompany($company)->setDepartment($department)->setDeliveryRef($order->getNumber());
        // Ohne Bereich «Übergaben» kann die Firma nichts übermitteln: Das Department übernimmt dann selbst, sobald die Ware da ist.
        if (!$company->hasCapability(SupplierCompany::CAPABILITY_DELIVERY)) {
            $delivery->setStatus(SupplierDelivery::STATUS_SUBMITTED);
        }
        // Zuerst die ID: Die Zeilen brauchen sie beim Hinzufügen.
        $this->entityManager->persist($delivery);
        foreach ($order->getLines() as $i => $line) {
            $article = $this->entityManager->find(SupplierCatalogItem::class, $line['catalog_item_id']);
            if ($article === null) {
                throw new ConflictHttpException(sprintf('Den Artikel «%s» gibt es im Katalog nicht mehr. Die Anfrage kann nur noch abgelehnt oder storniert werden.', $line['name']));
            }
            $delivery->addLine((new SupplierDeliveryLine())->setCatalogItem($article)->setQty($line['quantity'])->setUnitPrice(self::francs($line['price_cents']))->setSortOrder($i));
        }
        $order->setDeliveryId($delivery->getId());
        $order->setStatus(SupplierOrder::STATUS_CONFIRMED);
    }

    /**
     * @param array{departmentId?: string, supplierCompanyId?: string} $owner Wem die Anfrage gehören muss
     * @param list<string> $from
     * @param \Closure(SupplierOrder): void $apply
     */
    private function transition(array $owner, string $orderId, array $from, \Closure $apply): SupplierOrder
    {
        return $this->entityManager->getConnection()->transactional(function () use ($owner, $orderId, $from, $apply): SupplierOrder {
            $order = $this->entityManager->getRepository(SupplierOrder::class)->findOneBy(['id' => $orderId] + $owner) ?? throw new NotFoundHttpException('Anfrage nicht gefunden');
            // Firma und Department können gleichzeitig entscheiden: Wer zweiter ist, sieht den neuen Stand.
            $this->entityManager->refresh($order, LockMode::PESSIMISTIC_WRITE);
            if (!\in_array($order->getStatus(), $from, true)) {
                throw new ConflictHttpException('Der Stand der Anfrage hat sich geändert. Bitte lade die Seite neu.');
            }
            $apply($order);
            $this->entityManager->flush();

            return $order;
        });
    }

    /**
     * @param array{departmentId?: string, supplierCompanyId?: string} $owner
     * @return list<array<string, mixed>>
     */
    private function serialize(array $owner): array
    {
        return array_map(fn (SupplierOrder $order): array => $order->toArray() + [
            'company_name' => $this->entityManager->find(SupplierCompany::class, $order->getSupplierCompanyId())?->getName(),
            'department_name' => $this->entityManager->find(Department::class, $order->getDepartmentId())?->getName(),
            'delivery_status' => $order->getDeliveryId() === null ? null : $this->entityManager->find(SupplierDelivery::class, $order->getDeliveryId())?->getStatus(),
        ], $this->entityManager->getRepository(SupplierOrder::class)->findBy($owner, ['createdAt' => 'DESC', 'id' => 'DESC']));
    }

    /**
     * Vereinbarte Stückpreise einer Übergabe, die aus einer Bestellanfrage entstanden ist.
     *
     * @return array<string, string>|null Artikel => Franken; null = Übergabe ohne Bestellung
     */
    public function agreedPrices(?string $deliveryId): ?array
    {
        $order = $deliveryId === null ? null : $this->entityManager->getRepository(SupplierOrder::class)->findOneBy(['deliveryId' => $deliveryId]);

        return $order === null ? null : array_map(self::francs(...), array_column($order->getLines(), 'price_cents', 'catalog_item_id'));
    }

    private static function francs(?int $cents): string
    {
        return sprintf('%.2F', ($cents ?? 0) / 100);
    }

    /** Freie Bemerkung: gekürzt, leer = null */
    public static function text(mixed $value): ?string
    {
        $text = \is_string($value) ? mb_substr(trim(str_replace("\r\n", "\n", $value)), 0, 1000) : '';

        return $text !== '' ? $text : null;
    }
}
