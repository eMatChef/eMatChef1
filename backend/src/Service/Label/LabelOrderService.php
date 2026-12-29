<?php

declare(strict_types=1);

namespace App\Service\Label;

use App\Entity\Department;
use App\Entity\LabelOrder;
use App\Entity\LabelProduct;
use App\Entity\LogDepMaterial;
use App\Entity\User;
use App\Service\Log\LogService;
use App\Service\Print\BlankLabelPdfService;
use App\Service\Public\PublicCodeBlockService;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Etikettenservice (knowledge/02_core/02_Public-Codes-und-QR.md): Departments bestellen im Shop, Personen mit der Freigabe
 * nehmen an, drucken und versenden. Rechte des Departments prüft der Aufrufer.
 */
final class LabelOrderService
{
    /** Freigabe am Benutzer, vergibt nur der Superadmin; öffnet ausschliesslich den Etikettenservice. */
    public const SERVICE_ROLE = 'ROLE_LABELSERVICE';

    private const MAX_CENTS = 1_000_000;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly PublicCodeBlockService $blocks,
        private readonly BlankLabelPdfService $labels,
        private readonly LogService $logs,
    ) {
    }

    public static function canServe(User $user): bool
    {
        return array_intersect([self::SERVICE_ROLE, 'ROLE_SUPERADMIN'], $user->getRoles()) !== [];
    }

    public function hasOffers(string $departmentId): bool
    {
        return $this->canOrder($departmentId) && $this->entityManager->getRepository(LabelProduct::class)->findOneBy(['active' => true]) !== null;
    }

    /** @return array<string, mixed> Angebot, Bestellungen und Vorrat eines Departments */
    public function shop(string $departmentId): array
    {
        $orders = $this->entityManager->getRepository(LabelOrder::class)->findBy(['departmentId' => $departmentId], ['createdAt' => 'DESC', 'id' => 'DESC']);
        $stock = ['free' => 0, 'assigned' => 0, 'blocked' => 0];
        foreach ($this->blocks->list($departmentId) as $block) {
            // Erst mit der Freigabe gehören die Etiketten zum Vorrat; Ausschuss der Produktion zählt vorher nicht.
            if ($block['released_at'] !== null) {
                foreach (array_keys($stock) as $key) {
                    $stock[$key] += $block[$key];
                }
            }
        }

        return [
            'products' => $this->canOrder($departmentId) ? $this->products(['active' => true]) : [],
            'orders' => array_map(static fn (LabelOrder $order): array => $order->toArray(), $orders),
            'stock' => $stock,
            'address' => ($orders[0] ?? null)?->getAddress() ?? $this->billingAddress($departmentId),
        ];
    }

    /** `$expectedCents` ist der angezeigte Gesamtpreis: Hat er sich seither geändert, wird nicht bestellt. */
    public function order(string $departmentId, string $productId, int $quantity, string $address, int $expectedCents, User $actor): LabelOrder
    {
        if (!$this->canOrder($departmentId)) {
            throw new BadRequestHttpException('Etiketten gibt es nur für aktive, normale Departments');
        }
        $address = trim(str_replace("\r\n", "\n", $address));
        if ($address === '' || mb_strlen($address) > 500) {
            throw new BadRequestHttpException('Lieferadresse fehlt oder ist länger als 500 Zeichen');
        }
        $product = $this->entityManager->find(LabelProduct::class, $productId);
        $price = $product?->isActive() ? $product->priceFor($quantity) : null;
        if ($product === null || $price === null) {
            throw new ConflictHttpException('Dieses Angebot gibt es nicht mehr');
        }
        if ($price + $product->getShippingCents() !== $expectedCents) {
            throw new ConflictHttpException('Der Preis hat sich geändert. Bitte prüfe die Bestellung noch einmal.');
        }
        $order = new LabelOrder($departmentId, $product, $quantity, $price, $address, $actor->getId());
        $this->entityManager->persist($order);
        $this->log($order, 'label_order.submitted', $order->toArray(), $actor);
        $this->entityManager->flush();

        return $order;
    }

    public function receive(string $orderId, string $departmentId, User $actor): LabelOrder
    {
        return $this->change($orderId, [LabelOrder::STATUS_SHIPPED], 'label_order.received', $actor, static fn (LabelOrder $order) => $order->receive(), $departmentId, LabelOrder::STATUS_RECEIVED);
    }

    /** Nur solange niemand angenommen hat; durch das Department oder den Etikettenservice. */
    public function cancel(string $orderId, ?string $departmentId, User $actor): LabelOrder
    {
        return $this->change($orderId, [LabelOrder::STATUS_SUBMITTED], 'label_order.cancelled', $actor, static fn (LabelOrder $order) => $order->cancel(), $departmentId, LabelOrder::STATUS_CANCELLED);
    }

    /** Annehmen reserviert die Codes; ein zweiter Klick ändert nichts. */
    public function accept(string $orderId, User $actor): LabelOrder
    {
        return $this->change($orderId, [LabelOrder::STATUS_SUBMITTED], 'label_order.accepted', $actor, function (LabelOrder $order) use ($actor): void {
            $order->accept($this->blocks->reserve($order->getDepartmentId(), 'Bestellung ' . $order->getId(), $order->getQuantity(), $actor));
        }, null, LabelOrder::STATUS_ACCEPTED);
    }

    /** Versenden gibt die Codes frei; vorher müssen alle Etiketten gedruckt sein, auch der Ersatz für Fehldrucke. */
    public function ship(string $orderId, User $actor): LabelOrder
    {
        return $this->change($orderId, [LabelOrder::STATUS_ACCEPTED], 'label_order.shipped', $actor, function (LabelOrder $order) use ($actor): void {
            $blockId = $this->blockId($order);
            if ($this->blocks->countUnprinted($blockId) > 0) {
                throw new ConflictHttpException('Es sind noch nicht alle Etiketten gedruckt');
            }
            $order->ship();
            $this->entityManager->flush();
            $this->blocks->release($blockId, $actor);
        }, null, LabelOrder::STATUS_SHIPPED);
    }

    public function setPaid(string $orderId, bool $paid, User $actor): LabelOrder
    {
        return $this->change(
            $orderId,
            [LabelOrder::STATUS_SUBMITTED, LabelOrder::STATUS_ACCEPTED, LabelOrder::STATUS_SHIPPED, LabelOrder::STATUS_RECEIVED],
            $paid ? 'label_order.paid' : 'label_order.unpaid',
            $actor,
            static fn (LabelOrder $order) => $order->isPaid() === $paid ? false : $order->setPaid($paid),
        );
    }

    public function print(string $orderId, bool $reprint, User $actor): string
    {
        $order = $this->inProduction($orderId);

        return $this->blocks->print($this->blockId($order), $reprint, $actor, fn (array $codes): string => $this->labels->render($codes, $order->getSize()));
    }

    public function replaceMisprint(string $orderId, string $code, User $actor): void
    {
        $this->blocks->replaceMisprint($this->blockId($this->inProduction($orderId)), $code, $actor);
    }

    public function countSubmitted(): int
    {
        return $this->entityManager->getRepository(LabelOrder::class)->count(['status' => LabelOrder::STATUS_SUBMITTED]);
    }

    /** @return array<string, mixed> alles, was die Freigabe zeigt: Aufträge und Produkte, sonst keine Daten der Departments */
    public function overview(): array
    {
        $blocks = array_column($this->blocks->list(), null, 'id');
        $rows = $this->entityManager->createQueryBuilder()
            ->select('o AS label_order', 'd.name AS department_name')
            ->from(LabelOrder::class, 'o')
            ->leftJoin(Department::class, 'd', 'WITH', 'd.id = o.departmentId')
            ->orderBy('o.createdAt', 'DESC')
            ->addOrderBy('o.id', 'DESC')
            ->getQuery()->getResult();

        return [
            'orders' => array_map(static function (array $row) use ($blocks): array {
                $block = $blocks[$row['label_order']->getBlock()?->getId() ?? ''] ?? null;

                return $row['label_order']->toArray() + [
                    'department_name' => $row['department_name'],
                    'free' => $block['free'] ?? 0,
                    'unprinted' => $block['unprinted'] ?? 0,
                ];
            }, $rows),
            'products' => $this->products([]),
        ];
    }

    /** @param array<array-key, mixed> $data */
    public function saveProduct(?string $id, array $data): LabelProduct
    {
        $product = $id === null ? new LabelProduct() : $this->entityManager->find(LabelProduct::class, $id);
        if ($product === null) {
            throw new NotFoundHttpException('Produkt nicht gefunden');
        }
        $name = \is_string($data['name'] ?? null) ? trim($data['name']) : '';
        if ($name === '' || mb_strlen($name) > 120) {
            throw new BadRequestHttpException('Name fehlt oder ist länger als 120 Zeichen');
        }
        $size = $data['size'] ?? null;
        if (!\is_string($size) || !isset(BlankLabelPdfService::SIZES[$size])) {
            throw new BadRequestHttpException('Unbekannte Etikettengrösse');
        }
        $prices = [];
        foreach (\is_array($data['prices'] ?? null) ? $data['prices'] : [] as $row) {
            $quantity = \is_array($row) ? ($row['quantity'] ?? null) : null;
            if (!\is_int($quantity) || $quantity < 1 || $quantity > PublicCodeBlockService::MAX_QUANTITY || isset($prices[$quantity])) {
                throw new BadRequestHttpException(sprintf('Jede Menge nur einmal, zwischen 1 und %d', PublicCodeBlockService::MAX_QUANTITY));
            }
            $prices[$quantity] = ['quantity' => $quantity, 'price_cents' => $this->cents($row['price_cents'] ?? null)];
        }
        if ($prices === []) {
            throw new BadRequestHttpException('Mindestens eine Menge mit Preis ist nötig');
        }
        ksort($prices);
        $product->update($name, $size, array_values($prices), $this->cents($data['shipping_cents'] ?? null), ($data['active'] ?? false) === true);
        $this->entityManager->persist($product);
        $this->entityManager->flush();

        return $product;
    }

    private function cents(mixed $value): int
    {
        if (!\is_int($value) || $value < 0 || $value > self::MAX_CENTS) {
            throw new BadRequestHttpException('Preis und Versandkosten müssen zwischen 0 und 10’000 Franken liegen');
        }

        return $value;
    }

    /**
     * Statuswechsel unter Zeilensperre. Ist `$target` schon erreicht (doppelter Klick), bleibt alles, wie es ist.
     *
     * @param list<string> $from
     * @param \Closure(LabelOrder): mixed $apply `false` = nichts zu ändern
     */
    private function change(string $orderId, array $from, string $action, User $actor, \Closure $apply, ?string $departmentId = null, ?string $target = null): LabelOrder
    {
        return $this->entityManager->getConnection()->transactional(function () use ($orderId, $from, $action, $actor, $apply, $departmentId, $target): LabelOrder {
            $order = $this->entityManager->find(LabelOrder::class, $orderId);
            if ($order !== null) {
                $this->entityManager->refresh($order, LockMode::PESSIMISTIC_WRITE);
            }
            if ($order === null || ($departmentId !== null && $order->getDepartmentId() !== $departmentId)) {
                throw new NotFoundHttpException('Bestellung nicht gefunden');
            }
            if ($order->getStatus() === $target) {
                return $order;
            }
            if (!\in_array($order->getStatus(), $from, true)) {
                throw new ConflictHttpException('Die Bestellung hat inzwischen einen anderen Stand');
            }
            $before = $order->getStatus();
            if ($apply($order) === false) {
                return $order;
            }
            $this->log($order, $action, ['status' => ['old' => $before, 'new' => $order->getStatus()]], $actor);
            $this->entityManager->flush();

            return $order;
        });
    }

    private function inProduction(string $orderId): LabelOrder
    {
        $order = $this->entityManager->find(LabelOrder::class, $orderId) ?? throw new NotFoundHttpException('Bestellung nicht gefunden');
        if ($order->getStatus() !== LabelOrder::STATUS_ACCEPTED) {
            throw new ConflictHttpException('Drucken geht nur zwischen Annehmen und Versenden');
        }

        return $order;
    }

    private function blockId(LabelOrder $order): string
    {
        return $order->getBlock()?->getId() ?? throw new \LogicException('Angenommene Bestellung ohne Code-Block');
    }

    private function canOrder(string $departmentId): bool
    {
        $department = $this->entityManager->find(Department::class, $departmentId);

        return $department !== null && !$department->isGrossanlass() && !$department->isArchived();
    }

    /**
     * @param array<string, mixed> $criteria
     * @return list<array<string, mixed>>
     */
    private function products(array $criteria): array
    {
        return array_map(static fn (LabelProduct $product): array => $product->toArray(), $this->entityManager->getRepository(LabelProduct::class)->findBy($criteria, ['name' => 'ASC', 'id' => 'ASC']));
    }

    private function billingAddress(string $departmentId): string
    {
        $department = $this->entityManager->find(Department::class, $departmentId);
        $address = $department?->getBillingAddress();
        if ($department === null || $address === null) {
            return '';
        }

        return implode("\n", array_filter([$address->getCompany() ?: $department->getName(), $address->getContactFullName(), $address->getAddressLine2(), $address->getStreetLine(), $address->getCityLine()]));
    }

    /** @param array<string, mixed> $changes */
    private function log(LabelOrder $order, string $action, array $changes, User $actor): void
    {
        $this->logs->complete(new LogDepMaterial($action, 'label_order', (string) $order->getId(), [], $changes, null), $order->getDepartmentId(), $actor);
    }
}
