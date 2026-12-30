<?php

declare(strict_types=1);

namespace App\Service\Label;

use App\Entity\Department;
use App\Entity\LabelItem;
use App\Entity\LabelOrder;
use App\Entity\LabelProduct;
use App\Entity\LogDepMaterial;
use App\Entity\PublicCode;
use App\Entity\ShopCartItem;
use App\Entity\User;
use App\Service\Integration\IntegrationSettingsStore;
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
    /** Freigabe «Alle Aufträge», vergibt nur der Superadmin; öffnet ausschliesslich den Etikettenservice. */
    public const SERVICE_ROLE = 'ROLE_LABELSERVICE';
    /** Freigabe «Nur zugewiesene Aufträge»: drucken und versenden, was {@see assign()} dieser Person gibt. */
    public const PRINTER_ROLE = 'ROLE_LABELPRINTER';
    /** Stufe der Freigabe in der Benutzerverwaltung => Rolle */
    public const LEVELS = ['none' => null, 'assigned' => self::PRINTER_ROLE, 'all' => self::SERVICE_ROLE];

    public const MAX_COPIES = 10;
    private const PAGE_SIZE = 25;
    private const MAX_PAGE_SIZE = 200;

    /** Reiter des Etikettenservice; jede Bestellung steht in genau einem. Versendet und unbezahlt bleibt unter «Versendet». */
    private const TABS = [
        'new' => "o.status = 'submitted'",
        'print' => "o.status = 'accepted' AND o.printedAt IS NULL",
        'ship' => "o.status = 'accepted' AND o.printedAt IS NOT NULL",
        'shipped' => "(o.status = 'shipped' OR (o.status = 'received' AND o.paidAt IS NULL))",
        'done' => "(o.status = 'cancelled' OR (o.status = 'received' AND o.paidAt IS NOT NULL))",
    ];

    private const MAX_CENTS = 1_000_000;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly PublicCodeBlockService $blocks,
        private readonly BlankLabelPdfService $labels,
        private readonly LogService $logs,
        private readonly LabelOrderNotifier $notifier,
        private readonly LabelLog $labelLog,
        private readonly IntegrationSettingsStore $settings,
    ) {
    }

    public static function canServe(User $user): bool
    {
        return array_intersect([self::SERVICE_ROLE, 'ROLE_SUPERADMIN'], $user->getRoles()) !== [];
    }

    /**
     * @param array<array-key, string> $roles
     * @return key-of<self::LEVELS>
     */
    public static function level(array $roles): string
    {
        return match (true) {
            \in_array(self::SERVICE_ROLE, $roles, true) => 'all',
            \in_array(self::PRINTER_ROLE, $roles, true) => 'assigned',
            default => 'none',
        };
    }

    /** @return array<string, mixed> für den Etikettenservice; Preise und Zahlung nur mit der vollen Freigabe */
    public static function row(LabelOrder $order, User $user): array
    {
        return array_diff_key($order->toArray(), self::canServe($user) ? [] : ['price_cents' => true, 'shipping_cents' => true, 'paid_at' => true]);
    }

    public static function canPrint(User $user): bool
    {
        return self::canServe($user) || \in_array(self::PRINTER_ROLE, $user->getRoles(), true);
    }

    /**
     * Wer nur zugewiesene Aufträge sieht, bekommt für alle anderen dieselbe Antwort wie für unbekannte.
     *
     * @param list<string> $orderIds
     */
    public function assertVisible(array $orderIds, User $user): void
    {
        if (!self::canServe($user) && $this->entityManager->getRepository(LabelOrder::class)->count(['id' => $orderIds, 'assignedUserId' => $user->getId()]) !== \count($orderIds)) {
            throw new NotFoundHttpException('Bestellung nicht gefunden');
        }
    }

    /**
     * Angenommene Bestellungen jemandem mit Freigabe geben, umhängen oder (`null`) zurücknehmen. Meldung nur an die Person.
     *
     * @param list<string> $orderIds
     * @return list<LabelOrder>
     */
    public function assign(array $orderIds, ?string $userId, User $actor): array
    {
        $user = $userId === null ? null : $this->entityManager->find(User::class, $userId);
        if ($userId !== null && ($user === null || $user->getState() !== 'active' || !self::canPrint($user))) {
            throw new BadRequestHttpException('Diese Person hat keine Freigabe für den Etikettenservice');
        }
        $new = [];
        $orders = $this->change($orderIds, [LabelOrder::STATUS_ACCEPTED], 'label_order.assigned', $actor, static function (LabelOrder $order) use ($userId, &$new): ?bool {
            if ($order->getAssignedUserId() === $userId) {
                return false;
            }
            $order->assignTo($userId);
            $new[] = $order;

            return null;
        });
        if ($new !== [] && $user !== null && $user->getId() !== $actor->getId()) {
            $this->notifier->assigned($new, $user);
        }

        return $orders;
    }

    /** Ohne Freigabe druckt die Person nichts mehr: Offenes geht zurück an alle. Speichert der Aufrufer. */
    public function releaseAssignments(string $userId): void
    {
        foreach ($this->entityManager->getRepository(LabelOrder::class)->findBy(['assignedUserId' => $userId, 'status' => LabelOrder::STATUS_ACCEPTED]) as $order) {
            $order->assignTo(null);
        }
    }

    /** @return list<array{id: string, name: string}> aktive Personen mit Freigabe */
    private function people(): array
    {
        $people = $this->entityManager->getRepository(User::class)->findBy(['id' => $this->notifier->userIdsWithRole([self::SERVICE_ROLE, self::PRINTER_ROLE, 'ROLE_SUPERADMIN'])]);
        $rows = array_map(static fn (User $user): array => ['id' => (string) $user->getId(), 'name' => (string) $user->getProfile()?->getDisplayName()], $people);
        usort($rows, static fn (array $a, array $b): int => [$a['name'], $a['id']] <=> [$b['name'], $b['id']]);

        return $rows;
    }

    public function isEnabled(): bool
    {
        return $this->settings->isLabelServiceEnabled();
    }

    public function assertEnabled(): void
    {
        if (!$this->isEnabled()) {
            throw new ConflictHttpException('Etiketten von eMatChef sind zurzeit nicht bestellbar');
        }
    }

    /** Aus = keine neuen Bestellungen; offene laufen weiter, gelieferte Etiketten bleiben gültig. Nur der Superadmin, prüft der Aufrufer. */
    public function setEnabled(bool $enabled, string $note, User $actor): void
    {
        $note = trim($note);
        if (mb_strlen($note) > 300) {
            throw new BadRequestHttpException('Der Hinweis ist länger als 300 Zeichen');
        }
        $before = ['enabled' => $this->isEnabled(), 'note' => $this->settings->getLabelServiceNote()];
        $this->settings->setLabelService($enabled, $note);
        $changes = array_filter(['enabled' => ['old' => $before['enabled'], 'new' => $enabled], 'note' => ['old' => $before['note'], 'new' => $note]], static fn (array $change): bool => $change['old'] !== $change['new']);
        if ($changes !== []) {
            $this->logs->complete(new LogDepMaterial('label_service.changed', 'label_service', 'label_service', [], $changes, null), null, $actor);
            $this->entityManager->flush();
        }
    }

    /** @return array{enabled: bool, note: string, open_orders: int, cart_items: int} */
    public function service(): array
    {
        return [
            'enabled' => $this->isEnabled(),
            'note' => $this->settings->getLabelServiceNote(),
            'open_orders' => $this->entityManager->getRepository(LabelOrder::class)->count(['status' => [LabelOrder::STATUS_SUBMITTED, LabelOrder::STATUS_ACCEPTED, LabelOrder::STATUS_SHIPPED]]),
            'cart_items' => $this->entityManager->getRepository(LabelItem::class)->count(['order' => null]) + $this->entityManager->getRepository(ShopCartItem::class)->count(['kind' => ShopCartItem::KIND_LABEL]),
        ];
    }

    public function hasOrders(string $departmentId): bool
    {
        return $this->entityManager->getRepository(LabelOrder::class)->findOneBy(['departmentId' => $departmentId]) !== null;
    }

    public function hasOffers(string $departmentId): bool
    {
        return $this->canOrder($departmentId) && $this->entityManager->getRepository(LabelProduct::class)->findOneBy(['active' => true, 'template' => null]) !== null;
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
            'products' => $this->canOrder($departmentId) ? $this->products(['active' => true, 'template' => null]) : [],
            'named' => $this->namedProducts($departmentId) !== [],
            'enabled' => $this->isEnabled(),
            'note' => $this->settings->getLabelServiceNote(),
            'orders' => array_map(static fn (LabelOrder $order): array => $order->toArray(), $orders),
            'stock' => $stock,
            'address' => $this->defaultAddress($departmentId),
        ];
    }

    public function receive(string $orderId, string $departmentId, User $actor): LabelOrder
    {
        return $this->change([$orderId], [LabelOrder::STATUS_SHIPPED], 'label_order.received', $actor, function (LabelOrder $order) use ($actor): void {
            $order->receive();
            $this->labelLog->order($order, 'batch.label_delivered', $actor);
            $this->entityManager->getConnection()->executeStatement('UPDATE public_code SET label_origin = ? WHERE public_code IN (SELECT public_code FROM label_item WHERE order_id = ?)', [PublicCode::LABEL_DELIVERED, $order->getId()]);
        }, $departmentId, LabelOrder::STATUS_RECEIVED)[0];
    }

    /** Nur solange niemand angenommen hat; durch das Department oder den Etikettenservice. */
    public function cancel(string $orderId, ?string $departmentId, User $actor): LabelOrder
    {
        return $this->change([$orderId], [LabelOrder::STATUS_SUBMITTED], 'label_order.cancelled', $actor, function (LabelOrder $order) use ($actor, $departmentId): void {
            $order->cancel();
            $this->labelLog->order($order, 'batch.label_cancelled', $actor, $departmentId === null);
            $this->moveShipping($order);
            $this->entityManager->getConnection()->executeStatement('UPDATE public_code c SET label_origin = i.previous_origin FROM label_item i WHERE i.order_id = ? AND c.public_code = i.public_code AND c.label_origin = ?', [$order->getId(), PublicCode::LABEL_ORDERED]);
        }, $departmentId, LabelOrder::STATUS_CANCELLED)[0];
    }

    /** Der Versand eines Checkouts steht nur bei einer Bestellung; wird sie storniert, trägt ihn eine andere. */
    private function moveShipping(LabelOrder $order): void
    {
        if ($order->getCheckoutKey() === null || $order->getShippingCents() === 0) {
            return;
        }
        foreach ($this->entityManager->getRepository(LabelOrder::class)->findBy(['checkoutKey' => $order->getCheckoutKey(), 'departmentId' => $order->getDepartmentId()], ['id' => 'ASC']) as $other) {
            if ($other === $order) {
                continue;
            }
            $this->entityManager->refresh($other, LockMode::PESSIMISTIC_WRITE);
            if ($other->getStatus() !== LabelOrder::STATUS_CANCELLED) {
                $order->moveShippingTo($other);

                return;
            }
        }
    }

    /**
     * Annehmen reserviert die Codes; ein zweiter Klick ändert nichts. Beschriftete Etiketten tragen bestehende Codes.
     *
     * @param list<string> $orderIds
     * @return list<LabelOrder>
     */
    public function accept(array $orderIds, User $actor): array
    {
        return $this->change($orderIds, [LabelOrder::STATUS_SUBMITTED], 'label_order.accepted', $actor, function (LabelOrder $order) use ($actor): void {
            $order->accept($order->isNamed() ? null : $this->blocks->reserve($order->getDepartmentId(), 'Bestellung ' . $order->getNumber(), $order->getCodes(), $actor));
        }, null, LabelOrder::STATUS_ACCEPTED);
    }

    /**
     * Bestätigt den gelungenen Druck; das PDF allein sagt nicht, ob die Etiketten brauchbar sind.
     *
     * @param list<string> $orderIds
     * @return list<LabelOrder>
     */
    public function markPrinted(array $orderIds, User $actor): array
    {
        return $this->change($orderIds, [LabelOrder::STATUS_ACCEPTED], 'label_order.printed', $actor, function (LabelOrder $order): ?bool {
            if ($order->isPrinted()) {
                return false;
            }
            if (!$order->isNamed() && $this->blocks->countUnprinted($this->blockId($order)) > 0) {
                throw new ConflictHttpException($order->getNumber() . ': Es sind noch nicht alle Etiketten im PDF');
            }
            $order->setPrinted(true);

            return null;
        });
    }

    /**
     * Versenden gibt die Codes frei; vorher müssen alle Etiketten gedruckt sein, auch der Ersatz für Fehldrucke.
     *
     * @param list<string> $orderIds
     * @param bool $mixedAddresses bestätigt, dass Bestellungen mit verschiedenen Lieferadressen zusammen als versendet gelten
     * @return list<LabelOrder>
     */
    public function ship(array $orderIds, bool $mixedAddresses, User $actor): array
    {
        if (!$mixedAddresses && \count(array_unique(array_map(fn (string $id): ?string => $this->entityManager->find(LabelOrder::class, $id)?->getAddress(), $orderIds))) > 1) {
            throw new ConflictHttpException('Die Bestellungen haben verschiedene Lieferadressen');
        }

        return $this->change($orderIds, [LabelOrder::STATUS_ACCEPTED], 'label_order.shipped', $actor, function (LabelOrder $order) use ($actor): void {
            $blockId = $order->isNamed() ? null : $this->blockId($order);
            if (!$order->isPrinted() || ($blockId !== null && $this->blocks->countUnprinted($blockId) > 0)) {
                throw new ConflictHttpException($order->getNumber() . ': Es sind noch nicht alle Etiketten gedruckt');
            }
            $order->ship();
            $this->entityManager->flush();
            if ($blockId !== null) {
                $this->blocks->release($blockId, $actor);
            }
        }, null, LabelOrder::STATUS_SHIPPED);
    }

    public function setPaid(string $orderId, bool $paid, User $actor): LabelOrder
    {
        return $this->change(
            [$orderId],
            [LabelOrder::STATUS_SUBMITTED, LabelOrder::STATUS_ACCEPTED, LabelOrder::STATUS_SHIPPED, LabelOrder::STATUS_RECEIVED],
            $paid ? 'label_order.paid' : 'label_order.unpaid',
            $actor,
            static fn (LabelOrder $order) => $order->isPaid() === $paid ? false : $order->setPaid($paid),
        )[0];
    }

    /**
     * Ein PDF, mehrere Bestellungen eines Departments nacheinander; ein PDF hat genau eine Etikettengrösse.
     * Nach dem Versand nur noch als Ersatz: Gedruckt werden dann die freien, noch keinem Material zugeordneten Codes.
     *
     * @param list<string> $orderIds
     */
    public function print(array $orderIds, bool $reprint, User $actor): string
    {
        $orders = array_map(fn (string $id): LabelOrder => $this->withStatus($id, [LabelOrder::STATUS_ACCEPTED, LabelOrder::STATUS_SHIPPED]), $orderIds);
        $this->assertOneDepartment($orders);
        if (array_filter($orders, static fn (LabelOrder $order): bool => $order->isNamed()) !== []) {
            throw new BadRequestHttpException('Beschriftete Etiketten haben ein eigenes PDF');
        }
        $sizes = array_values(array_unique(array_map(static fn (LabelOrder $order): string => $order->getSize(), $orders)));
        if (\count($sizes) !== 1) {
            throw new BadRequestHttpException('Ein PDF kann nur eine Etikettengrösse enthalten');
        }

        return $this->blocks->print(array_combine(array_map($this->blockId(...), $orders), array_map(static fn (LabelOrder $order): int => $order->getCopies(), $orders)), $reprint, $actor, fn (array $codes): string => $this->labels->render($codes, $sizes[0]));
    }

    public function replaceMisprint(string $orderId, string $code, User $actor): void
    {
        $order = $this->withStatus($orderId, [LabelOrder::STATUS_ACCEPTED]);
        if ($order->isNamed()) {
            throw new BadRequestHttpException('Beschriftete Etiketten behalten ihren Code: einfach nochmals drucken');
        }
        $this->blocks->replaceMisprint($this->blockId($order), $code, $actor);
        // Der Ersatz ist noch nicht gedruckt.
        $order->setPrinted(false);
        $this->entityManager->flush();
    }

    /** Zahl am Menüpunkt: neue Bestellungen, oder was der Person zum Drucken und Versenden zugewiesen ist. */
    public function countOpen(User $user): int
    {
        return $this->entityManager->getRepository(LabelOrder::class)->count(self::canServe($user)
            ? ['status' => LabelOrder::STATUS_SUBMITTED]
            : ['status' => LabelOrder::STATUS_ACCEPTED, 'assignedUserId' => $user->getId()]);
    }

    /**
     * Alles, was die Freigabe zeigt: Aufträge eines Reiters je Department, Anzahl je Reiter und Produkte, sonst keine Daten der
     * Departments. Geblättert wird nach Departments. Die Suche (Department oder Bestellnummer) gilt auch für die Anzahl; so zeigt
     * sich, in welchem Reiter die Treffer stehen. Mit der Freigabe «Nur zugewiesene Aufträge» nur die eigenen, ohne Preise, Produkte
     * und Personen. `$assigned`: `me` oder `none`.
     *
     * @return array<string, mixed>
     */
    public function overview(User $user, string $tab = 'new', string $search = '', bool $unpaid = false, int $offset = 0, int $limit = self::PAGE_SIZE, string $assigned = ''): array
    {
        $all = self::canServe($user);
        // Ob bezahlt ist, geht nur die volle Freigabe etwas an.
        $tabs = $all ? self::TABS : array_replace(self::TABS, ['shipped' => "o.status = 'shipped'", 'done' => "o.status IN ('received', 'cancelled')"]);
        $query = $this->entityManager->createQueryBuilder()
            ->from(LabelOrder::class, 'o')
            ->leftJoin(Department::class, 'd', 'WITH', 'd.id = o.departmentId');
        $like = static fn (string $text): string => addcslashes(mb_strtolower($text), '%_\\');
        $search = trim($search);
        if (preg_match('/^(?:ET-)?(\d{4})-(.*)$/i', $search, $number) === 1) {
            $query->where('o.id LIKE :search')->setParameter('search', 'plo' . $number[1] . '%' . $like($number[2]) . '%');
        } elseif ($search !== '') {
            $query->where('(LOWER(d.name) LIKE :search OR o.id LIKE :search)')->setParameter('search', '%' . $like($search) . '%');
        }
        if (!$all || $assigned === 'me') {
            $query->andWhere('o.assignedUserId = :me')->setParameter('me', $user->getId());
        } elseif ($assigned === 'none') {
            $query->andWhere('o.assignedUserId IS NULL');
        }
        $counts = clone $query;
        foreach ($tabs as $key => $condition) {
            $counts->addSelect("SUM(CASE WHEN $condition THEN 1 ELSE 0 END) AS tab_$key");
        }
        $counts = $counts->getQuery()->getSingleResult();

        $query->andWhere($tabs[$tab] ?? $tabs['new']);
        if ($unpaid && $all) {
            $query->andWhere('o.paidAt IS NULL');
        }
        $limit = max(1, min(self::MAX_PAGE_SIZE, $limit));
        $departments = (clone $query)
            ->select('o.departmentId AS id', 'd.name AS name', 'MAX(o.createdAt) AS HIDDEN latest')
            ->groupBy('o.departmentId, d.name')
            ->orderBy('latest', 'DESC')
            ->addOrderBy('o.departmentId')
            ->setFirstResult(max(0, $offset))
            ->setMaxResults($limit + 1)
            ->getQuery()->getArrayResult();
        $more = \count($departments) > $limit;
        $departments = \array_slice($departments, 0, $limit);
        // shortcut: ein Department kommt immer ganz, auch unter «Abgeschlossen»; ab einigen hundert Aufträgen je Department dort nach Jahr trennen
        /** @var list<LabelOrder> $orders */
        $orders = $departments === [] ? [] : $query
            ->select('o')
            ->andWhere('o.departmentId IN (:departments)')
            ->setParameter('departments', array_column($departments, 'id'))
            ->orderBy('o.createdAt', 'DESC')
            ->addOrderBy('o.id', 'DESC')
            ->getQuery()->getResult();
        $blocks = array_column($this->blocks->list(null, array_values(array_filter(array_map(static fn (LabelOrder $order): ?string => $order->getBlock()?->getId(), $orders)))), null, 'id');
        $people = $all ? $this->people() : [];
        $names = array_column($people, 'name', 'id');
        $rows = [];
        foreach ($orders as $order) {
            $block = $blocks[$order->getBlock()?->getId() ?? ''] ?? null;
            $row = self::row($order, $user) + ['free' => $block['free'] ?? 0, 'unprinted' => $block['unprinted'] ?? 0];
            if ($all) {
                $assignee = $order->getAssignedUserId();
                // Wer keine Freigabe mehr hat, steht nur noch an erledigten Aufträgen.
                $row['assigned_to'] = $assignee === null ? null : ['id' => $assignee, 'name' => $names[$assignee] ??= (string) $this->entityManager->find(User::class, $assignee)?->getProfile()?->getDisplayName()];
            }
            $rows[$order->getDepartmentId()][] = $row;
        }

        return [
            'counts' => array_combine(array_keys(self::TABS), array_map(static fn (string $key): int => (int) $counts['tab_' . $key], array_keys(self::TABS))),
            'more' => $more,
            'groups' => array_map(static fn (array $department): array => [
                'department_id' => $department['id'],
                'department_name' => $department['name'],
                'labels' => array_sum(array_column($rows[$department['id']], 'quantity')),
                'orders' => $rows[$department['id']],
            ], $departments),
            'products' => $all ? $this->products([]) : [],
            'people' => $people,
            'service' => $all ? $this->service() : null,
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
        $template = $data['template'] ?? null;
        if ($template !== null && (!\is_string($template) || !isset(LabelItemService::TEMPLATES[$template]))) {
            throw new BadRequestHttpException('Unbekannte Vorlage');
        }
        $size = $template === null ? $data['size'] ?? null : LabelItemService::TEMPLATES[$template][1];
        if (!\is_string($size) || ($template === null && !isset(BlankLabelPdfService::SIZES[$size]))) {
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
        $product->update($name, $size, array_values($prices), $this->cents($data['shipping_cents'] ?? null), ($data['active'] ?? false) === true, $template);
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
     * Statuswechsel unter Zeilensperre, bei mehreren Bestellungen alle oder keine. Ist `$target` schon erreicht (doppelter Klick),
     * bleibt alles, wie es ist.
     *
     * @param list<string> $orderIds
     * @param list<string> $from
     * @param \Closure(LabelOrder): mixed $apply `false` = nichts zu ändern
     * @return list<LabelOrder>
     */
    private function change(array $orderIds, array $from, string $action, User $actor, \Closure $apply, ?string $departmentId = null, ?string $target = null): array
    {
        sort($orderIds);
        $changed = [];
        $orders = $this->entityManager->getConnection()->transactional(function () use ($orderIds, $from, $action, $actor, $apply, $departmentId, $target, &$changed): array {
            $orders = [];
            foreach ($orderIds as $orderId) {
                $order = $this->entityManager->find(LabelOrder::class, $orderId);
                if ($order !== null) {
                    $this->entityManager->refresh($order, LockMode::PESSIMISTIC_WRITE);
                }
                if ($order === null || ($departmentId !== null && $order->getDepartmentId() !== $departmentId)) {
                    throw new NotFoundHttpException('Bestellung nicht gefunden');
                }
                $orders[] = $order;
            }
            $this->assertOneDepartment($orders);
            foreach ($orders as $order) {
                $before = $order->getStatus();
                $assigned = $order->getAssignedUserId();
                if ($before === $target) {
                    continue;
                }
                if (!\in_array($before, $from, true)) {
                    throw new ConflictHttpException($order->getNumber() . ': Die Bestellung hat inzwischen einen anderen Stand');
                }
                if ($apply($order) === false) {
                    continue;
                }
                $this->log($order, $action, ['number' => $order->getNumber(), 'status' => ['old' => $before, 'new' => $order->getStatus()]] + ($assigned === $order->getAssignedUserId() ? [] : ['assigned_user_id' => ['old' => $assigned, 'new' => $order->getAssignedUserId()]]), $actor);
                $this->entityManager->flush();
                $changed[] = $order;
            }

            return $orders;
        });
        // Erst nach dem Speichern und nur, was sich geändert hat: ein doppelter Klick meldet nichts zweimal.
        if ($changed !== []) {
            $this->notifier->notify($changed, substr($action, \strlen('label_order.')));
        }

        return $orders;
    }

    /** @param list<LabelOrder> $orders */
    private function assertOneDepartment(array $orders): void
    {
        if (\count(array_unique(array_map(static fn (LabelOrder $order): string => $order->getDepartmentId(), $orders))) !== 1) {
            throw new BadRequestHttpException('Zusammen geht es nur für Bestellungen eines Departments');
        }
    }

    /** @param list<string> $statuses */
    private function withStatus(string $orderId, array $statuses): LabelOrder
    {
        $order = $this->entityManager->find(LabelOrder::class, $orderId) ?? throw new NotFoundHttpException('Bestellung nicht gefunden');
        if (!\in_array($order->getStatus(), $statuses, true)) {
            throw new ConflictHttpException('Das geht beim jetzigen Stand der Bestellung nicht');
        }

        return $order;
    }

    private function blockId(LabelOrder $order): string
    {
        return $order->getBlock()?->getId() ?? throw new \LogicException('Angenommene Bestellung ohne Code-Block');
    }

    public function canOrder(string $departmentId): bool
    {
        $department = $this->entityManager->find(Department::class, $departmentId);

        return $this->isEnabled() && $department !== null && !$department->isGrossanlass() && !$department->isArchived();
    }

    /** @return list<array<string, mixed>> Vorlagen für beschriftete Etiketten */
    public function namedProducts(string $departmentId): array
    {
        return $this->canOrder($departmentId) ? array_values(array_filter($this->products(['active' => true]), static fn (array $product): bool => $product['template'] !== null)) : [];
    }

    /** Vorschlag: Adresse der letzten Bestellung, sonst die Rechnungsadresse. */
    public function defaultAddress(string $departmentId): string
    {
        return $this->entityManager->getRepository(LabelOrder::class)->findOneBy(['departmentId' => $departmentId], ['createdAt' => 'DESC', 'id' => 'DESC'])?->getAddress() ?? $this->billingAddress($departmentId);
    }

    public function deliveryAddress(string $address): string
    {
        $address = trim(str_replace("\r\n", "\n", $address));
        if ($address === '' || mb_strlen($address) > 500) {
            throw new BadRequestHttpException('Lieferadresse fehlt oder ist länger als 500 Zeichen');
        }

        return $address;
    }

    /** Beschriftete Bestellung, die gedruckt werden darf: angenommen, als Ersatz auch nach dem Versand. */
    public function printable(string $orderId): LabelOrder
    {
        $order = $this->withStatus($orderId, [LabelOrder::STATUS_ACCEPTED, LabelOrder::STATUS_SHIPPED]);
        if (!$order->isNamed()) {
            throw new BadRequestHttpException('Diese Bestellung enthält keine beschrifteten Etiketten');
        }

        return $order;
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
