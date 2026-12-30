<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Controller\SupplierOrderController;
use App\Entity\User;
use App\Service\Shop\ShopCartService;
use App\Service\Supplier\SupplierOrderService;
use App\Tests\Wiring\FreshKernel;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Uid\Uuid;

/** Bestellanfragen an Lieferantenfirmen (knowledge/02_core/02): vom Warenkorb bis zur Übergabe. Endet mit Rollback. */
final class SupplierOrderIntegrationTest extends TestCase
{
    private const D = 'odpso0000000000000a1';
    private const D2 = 'odpso0000000000000a2';
    private const CONTACT = ['name' => 'Eva', 'email' => 'eva@example.org', 'phone' => '079 000 00 00', 'address' => "Weg 1\n3000 Bern", 'note' => 'Bitte bis Juni'];

    private Connection $conn;
    private EntityManagerInterface $em;
    private ShopCartService $cart;
    private SupplierOrderService $orders;

    private function withShop(\Closure $test): void
    {
        FreshKernel::run(function ($kernel) use ($test): void {
            $container = $kernel->getContainer();
            /** @var EntityManagerInterface $em */
            $em = $container->get('doctrine')->getManager();
            $this->em = $em;
            $this->conn = $em->getConnection();
            $this->conn->setNestTransactionsWithSavepoints(true);
            $this->conn->beginTransaction();
            try {
                $this->conn->executeStatement("INSERT INTO organisation (id,name,created_at,updated_at) VALUES ('orgso000000000000000','Org',now(),now())");
                foreach ([self::D, self::D2] as $id) {
                    $this->conn->executeStatement("INSERT INTO department (id,organisation_id,name,created_at,updated_at,demo_mode,is_grossanlass) VALUES (?,'orgso000000000000000',?,now(),now(),false,false)", [$id, 'Test ' . $id]);
                }
                foreach (['mw', 'other', 'firm'] as $name) {
                    $this->conn->executeStatement("INSERT INTO profile (id,email,first_name,last_name,roles,created_at,updated_at) VALUES (?,?,'T','T','[\"ROLE_USER\"]',now(),now())", ["opr$name", "$name@example.org"]);
                    $this->conn->executeStatement("INSERT INTO \"user\" (id,profile_id,state,password,email_verified,created_at,updated_at) VALUES (?,?,'active','pw',true,now(),now())", ["ous$name", "opr$name"]);
                }
                foreach (['ousmw' => self::D, 'ousother' => self::D2] as $userId => $department) {
                    $this->conn->executeStatement("INSERT INTO membership (user_id,department_id,role,is_primary) VALUES (?,?,'dep-mw',false)", [$userId, $department]);
                }
                foreach (['xcozelte' => '["catalog","delivery"]', 'xcoleer' => '["catalog"]'] as $id => $capabilities) {
                    $this->conn->executeStatement("INSERT INTO supplier_company (id,name,status,capabilities,created_at,updated_at) VALUES (?,?,'active',?,now(),now())", [$id, 'Firma ' . $id, $capabilities]);
                }
                $this->conn->executeStatement("INSERT INTO supplier_membership (supplier_company_id,user_id,role,is_primary) VALUES ('xcozelte','ousfirm','admin',true)");
                foreach ([['xcizelt', 'xcozelte', '250.00', 'global'], ['xcibank', 'xcozelte', null, 'global'], ['xciintern', 'xcozelte', '1.00', 'private'], ['xciseil', 'xcoleer', '5.00', 'global']] as [$id, $company, $price, $visibility]) {
                    $this->conn->executeStatement("INSERT INTO supplier_catalog_item (id,supplier_company_id,name,sku,tracking_type,unit_price,currency,is_active,visibility,status,created_at,updated_at) VALUES (?,?,?,?,'bulk',?,'CHF',true,?,'published',now(),now())", [$id, $company, $id, 'S-' . $id, $price, $visibility]);
                }
                $this->cart = $container->get(ShopCartService::class);
                $this->orders = $container->get(SupplierOrderService::class);
                $test($container);
            } finally {
                $this->conn->rollBack();
            }
        }, GrossanlassStaffingIntegrationTest::url(), [ShopCartService::class, SupplierOrderService::class, SupplierOrderController::class]);
    }

    private function user(string $name = 'mw'): User
    {
        return $this->em->find(User::class, "ous$name") ?? throw new \LogicException();
    }

    /** @param array<string, int> $articles */
    private function put(array $articles): void
    {
        $this->cart->put(self::D, array_map(static fn (string $id, int $quantity): array => ['kind' => 'article', 'ref_id' => $id, 'quantity' => $quantity], array_keys($articles), $articles), $this->user());
    }

    /**
     * @param array<string, int> $expected
     * @return array<string, mixed>
     */
    private static function request(array $expected): array
    {
        return ['key' => Uuid::v4()->toRfc4122(), 'contact' => self::CONTACT, 'expected' => $expected];
    }

    /**
     * @param array<string, int> $articles
     * @return string ID der Anfrage
     */
    private function order(array $articles, int $cents): string
    {
        $ids = fn (): array => array_column($this->orders->forCompany('xcozelte'), 'id');
        $before = $ids();
        $this->put($articles);
        self::assertSame([true], array_column($this->cart->checkout(self::request(['supplier:xcozelte' => $cents]), self::D, $this->user()), 'ok'));
        // Zwei Anfragen in derselben Sekunde haben keine feste Reihenfolge: die neue am Unterschied erkennen.
        $new = array_values(array_diff($ids(), $before));
        self::assertCount(1, $new);

        return $new[0];
    }

    /** @return array<string, mixed> */
    private function current(): array
    {
        return $this->orders->forDepartment(self::D)[0];
    }

    private static function httpStatus(\Closure $action): int
    {
        try {
            $action();
        } catch (HttpExceptionInterface $e) {
            return $e->getStatusCode();
        }

        return 200;
    }

    public function testCartSendsOneRequestPerReachableCompany(): void
    {
        $this->withShop(function (): void {
            $this->put(['xcizelt' => 1, 'xcibank' => 3, 'xciintern' => 1, 'xciseil' => 2]);
            $this->put(['xcizelt' => 2]);
            $cart = array_column($this->cart->cart(self::D, $this->user())['suppliers'], null, 'id');
            self::assertEquals(['xcizelt' => 2, 'xcibank' => 3], array_column($cart['xcozelte']['items'], 'quantity', 'article_id'), 'Private Artikel kommen nicht hinein');
            self::assertSame([50000, true, true], [$cart['xcozelte']['total_cents'], $cart['xcozelte']['open_prices'], $cart['xcozelte']['reachable']]);
            self::assertFalse($cart['xcoleer']['reachable'], 'Weder Person noch Adresse');

            $request = self::request(['supplier:xcozelte' => 50000, 'supplier:xcoleer' => 1000]);
            foreach ([1, 2] as $_) {
                $results = $this->cart->checkout($request, self::D, $this->user());
                self::assertSame([true, false], array_column($results, 'ok'));
                self::assertStringContainsString('nicht erreichbar', (string) $results[1]['message']);
                self::assertSame(1, (int) $this->conn->fetchOne('SELECT COUNT(*) FROM supplier_order'), 'Erneutes Senden fragt nicht doppelt an');
            }
            $order = $this->current();
            self::assertMatchesRegularExpression('/^BA-\d{4}-[0-9A-Z]{8}$/', $order['number']);
            self::assertSame([$order['number']], $results[0]['numbers']);
            self::assertSame(['requested', 'Bitte bis Juni', "Weg 1\n3000 Bern"], [$order['status'], $order['note'], $order['contact']['address']]);
            self::assertSame(['xcoleer'], array_column($this->cart->cart(self::D, $this->user())['suppliers'], 'id'));

            // Die Anfrage ist eine Momentaufnahme.
            $this->conn->executeStatement("UPDATE supplier_catalog_item SET unit_price = 999, name = 'anders' WHERE id = 'xcizelt'");
            $this->em->clear();
            self::assertEquals(['xcizelt' => 25000, 'xcibank' => null], array_column($this->current()['lines'], 'price_cents', 'name'));

            // Ohne Adresse der Firma gehen Mails an ihre Personen, mit Adresse genügt diese allein.
            $this->conn->executeStatement("INSERT INTO address (id,department_id,name,email,created_at,updated_at) VALUES ('adrso',?,'Firma','firma@example.org',now(),now())", [self::D]);
            $this->conn->executeStatement("UPDATE supplier_company SET supplier_address_id = 'adrso' WHERE id = 'xcoleer'");
            $this->em->clear();
            self::assertTrue($this->cart->cart(self::D, $this->user())['suppliers'][0]['reachable']);
        });
    }

    public function testUnchangedConfirmationCreatesTheDelivery(): void
    {
        $this->withShop(function (): void {
            $id = $this->order(['xcizelt' => 2], 50000);
            self::assertSame(400, self::httpStatus(fn () => $this->orders->confirm('xcozelte', $id, ['prices' => []])));
            self::assertSame(400, self::httpStatus(fn () => $this->orders->confirm('xcozelte', $id, ['prices' => [-1]])));
            $this->orders->confirm('xcozelte', $id, ['prices' => [25000], 'reply' => 'Lieferung in 2 Wochen']);
            $order = $this->current();
            self::assertSame(['confirmed', 'Lieferung in 2 Wochen'], [$order['status'], $order['reply']]);
            self::assertSame(
                [['id' => $order['delivery_id'], 'department_id' => self::D, 'status' => 'draft', 'delivery_ref' => $order['number'], 'catalog_item_id' => 'xcizelt', 'qty' => 2, 'unit_price' => '250.00']],
                $this->conn->fetchAllAssociative('SELECT d.id, d.department_id, d.status, d.delivery_ref, l.catalog_item_id, l.qty, l.unit_price FROM supplier_delivery d JOIN supplier_delivery_line l ON l.delivery_id = d.id'),
            );
            // Verbindlich: Danach ändert keine Seite mehr etwas an der Anfrage.
            self::assertSame(409, self::httpStatus(fn () => $this->orders->cancel(self::D, $id)));
            self::assertSame(409, self::httpStatus(fn () => $this->orders->confirm('xcozelte', $id, ['prices' => [30000]])));
            self::assertSame(409, self::httpStatus(fn () => $this->orders->decline('xcozelte', $id, null)));
        });
    }

    public function testNewPriceNeedsTheDepartment(): void
    {
        $this->withShop(function (): void {
            $id = $this->order(['xcizelt' => 2, 'xcibank' => 1], 50000);
            $prices = fn (int $zelt): array => array_map(static fn (array $line): int => $line['name'] === 'xcizelt' ? $zelt : 4000, $this->current()['lines']);
            $this->orders->confirm('xcozelte', $id, ['prices' => $prices(25000), 'shipping_cents' => 1500]);
            self::assertSame(['offered', 55500, null], [$this->current()['status'], $this->current()['total_cents'], $this->current()['delivery_id']]);
            self::assertSame(0, (int) $this->conn->fetchOne('SELECT COUNT(*) FROM supplier_delivery'));

            // Die Firma ändert ihr Angebot, während das Department noch das alte sieht.
            $this->orders->confirm('xcozelte', $id, ['prices' => $prices(26000), 'shipping_cents' => 1500]);
            self::assertSame(409, self::httpStatus(fn () => $this->orders->accept(self::D, $id, 55500)));
            $this->orders->accept(self::D, $id, 57500);
            self::assertSame('confirmed', $this->current()['status']);
            self::assertEquals(['xcizelt' => '260.00', 'xcibank' => '40.00'], $this->conn->fetchAllKeyValue('SELECT catalog_item_id, unit_price FROM supplier_delivery_line'));
        });
    }

    public function testDepartmentCancelsAndCompanyDeclinesOpenRequests(): void
    {
        $this->withShop(function (): void {
            $this->orders->cancel(self::D, $this->order(['xcizelt' => 1], 25000));
            self::assertSame('cancelled', $this->current()['status']);
            $id = $this->order(['xcizelt' => 1], 25000);
            $this->orders->confirm('xcozelte', $id, ['prices' => [26000]]);
            $this->orders->decline('xcozelte', $id, 'Ausverkauft');
            self::assertContains('declined', array_column($this->orders->forDepartment(self::D), 'status'));
            self::assertSame(409, self::httpStatus(fn () => $this->orders->accept(self::D, $id, 26000)));
            // Angebot und Absage liegen als Nachricht bei der bestellenden Person.
            self::assertSame(2, (int) $this->conn->fetchOne("SELECT COUNT(*) FROM inbox_message WHERE type = 'supplier_order' AND recipient_user_id = 'ousmw'"));
        });
    }

    public function testEachSideSeesOnlyItsOwnRequests(): void
    {
        $this->withShop(function ($container): void {
            $id = $this->order(['xcizelt' => 1], 25000);
            $controller = $container->get(SupplierOrderController::class);
            $confirm = new Request(content: '{"prices": [25000]}');
            self::assertSame(200, $controller->departmentList(self::D, $this->user())->getStatusCode());
            self::assertSame(200, $controller->companyList('xcozelte', $this->user('firm'))->getStatusCode());
            foreach ([
                'fremdes Department' => [403, static fn (self $t) => $controller->departmentList(self::D, $t->user('other'))],
                'Firma liest Department' => [403, static fn (self $t) => $controller->departmentList(self::D, $t->user('firm'))],
                'Department liest Firma' => [403, static fn (self $t) => $controller->companyList('xcozelte', $t->user())],
                'Department bestätigt selbst' => [403, static fn (self $t) => $controller->confirm('xcozelte', $id, $confirm, $t->user())],
                'fremde Firma' => [403, static fn (self $t) => $controller->decline('xcoleer', $id, new Request(), $t->user('firm'))],
                'fremde Anfrage' => [404, static fn (self $t) => $controller->cancel(self::D2, $id, $t->user('other'))],
            ] as $case => [$status, $call]) {
                self::assertSame($status, $call($this)->getStatusCode(), $case);
            }
            self::assertSame(404, self::httpStatus(fn () => $this->orders->confirm('xcoleer', $id, ['prices' => [25000]])));
            self::assertSame('requested', $this->current()['status']);
        });
    }
}
