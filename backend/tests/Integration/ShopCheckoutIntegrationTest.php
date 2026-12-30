<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\User;
use App\Service\Label\LabelOrderService;
use App\Service\Shop\ShopCartService;
use App\Tests\Wiring\FreshKernel;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Uid\Uuid;

/** Ein Checkout für mehrere Anbieter (knowledge/02_core/02): Etiketten und Weiterverkauf zweier Anlässe. Endet mit Rollback. */
final class ShopCheckoutIntegrationTest extends TestCase
{
    private const D = 'odpsc0000000000000a1';
    private const GA = 'odpsc0000000000000g1';
    private const GA2 = 'odpsc0000000000000g2';
    private const CONTACT = ['name' => 'Eva', 'email' => 'eva@example.org', 'phone' => '079 000 00 00', 'address' => "Weg 1\n3000 Bern"];

    private Connection $conn;
    private EntityManagerInterface $em;
    private ShopCartService $cart;
    private string $product;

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
                $this->conn->executeStatement("INSERT INTO organisation (id,name,created_at,updated_at) VALUES ('orgsc000000000000000','Org',now(),now())");
                foreach ([self::D => false, self::GA => true, self::GA2 => true] as $id => $ga) {
                    $this->conn->executeStatement("INSERT INTO department (id,organisation_id,name,created_at,updated_at,demo_mode,is_grossanlass) VALUES (?,'orgsc000000000000000',?,now(),now(),false,?)", [$id, 'Test ' . $id, $ga ? 'true' : 'false']);
                    if ($ga) {
                        $this->conn->executeStatement("INSERT INTO department_grossanlass_config (department_id,planned_event_start,shop_name,shop_opens_at,shop_closes_at) VALUES (?,now(),?,now() - interval '1 day',now() + interval '9 days')", [$id, 'Shop ' . $id]);
                    }
                }
                foreach ([['gofbank', self::GA, 5, 'public'], ['gofzelt', self::GA, 2, 'public'], ['gofseil', self::GA2, 9, 'public'], ['gofintern', self::GA2, 9, 'organisation']] as [$id, $department, $quantity, $visibility]) {
                    $this->conn->executeStatement("INSERT INTO department_grossanlass_offer (id,department_id,title,price_chf,quantity,visibility,status,created_at,updated_at) VALUES (?,?,?,12.5,?,?,'published',now(),now())", [$id, $department, $id, $quantity, $visibility]);
                }
                $this->conn->executeStatement("INSERT INTO profile (id,email,first_name,last_name,roles,created_at,updated_at) VALUES ('oprsc','sc@example.org','T','T','[\"ROLE_USER\"]',now(),now())");
                $this->conn->executeStatement("INSERT INTO \"user\" (id,profile_id,state,password,email_verified,created_at,updated_at) VALUES ('oussc','oprsc','active','pw',true,now(),now())");
                $this->conn->executeStatement("INSERT INTO membership (user_id,department_id,role,is_primary) VALUES ('oussc',?,'dep-mw',false)", [self::D]);
                $this->cart = $container->get(ShopCartService::class);
                $this->product = (string) $container->get(LabelOrderService::class)->saveProduct(null, ['name' => 'Polyester', 'size' => '50x25', 'shipping_cents' => 700, 'active' => true, 'prices' => [['quantity' => 5, 'price_cents' => 1000]]])->getId();
                $test($kernel);
            } finally {
                $this->conn->rollBack();
            }
        }, GrossanlassStaffingIntegrationTest::url(), [ShopCartService::class, LabelOrderService::class]);
    }

    private function user(): User
    {
        return $this->em->find(User::class, 'oussc') ?? throw new \LogicException();
    }

    /** @param array<string, int> $offers */
    private function put(array $offers): void
    {
        $this->cart->put(self::D, array_map(static fn (string $id, int $quantity): array => ['kind' => 'offer', 'ref_id' => $id, 'quantity' => $quantity], array_keys($offers), $offers), $this->user());
    }

    /**
     * @param array<string, int> $expected
     * @return array<string, mixed>
     */
    private static function request(array $expected): array
    {
        return ['key' => Uuid::v4()->toRfc4122(), 'contact' => self::CONTACT, 'expected' => $expected];
    }

    /** @return array<string, int> reservierte Menge je Angebot */
    private function reserved(): array
    {
        return array_map(\intval(...), $this->conn->fetchAllKeyValue('SELECT offer_id, SUM(quantity) FROM department_grossanlass_offer_reservation GROUP BY offer_id ORDER BY offer_id'));
    }

    public function testOneFailingProviderDoesNotStopTheOthers(): void
    {
        $this->withShop(function (): void {
            $this->cart->put(self::D, [['kind' => 'label', 'ref_id' => $this->product, 'quantity' => 5]], $this->user());
            $this->put(['gofbank' => 1, 'gofzelt' => 1, 'gofseil' => 2, 'gofintern' => 1]);
            $this->put(['gofbank' => 3]);
            $cart = $this->cart->cart(self::D, $this->user());
            self::assertEquals([self::GA => 5000, self::GA2 => 3750], array_column($cart['shops'], 'total_cents', 'id'));
            self::assertSame([], $this->reserved(), 'Der Warenkorb reserviert nichts');

            // Der Preis beim ersten Anlass ändert sich zwischen Ansehen und Absenden.
            $this->conn->executeStatement("UPDATE department_grossanlass_offer SET price_chf = 20 WHERE id = 'gofzelt'");
            $this->em->clear();
            $request = self::request(['labels' => 1700, self::GA => 5000, self::GA2 => 3750]);
            $results = $this->cart->checkout($request, self::D, $this->user());
            self::assertSame(['labels' => true, self::GA => false, self::GA2 => true], array_column($results, 'ok', 'provider'));
            self::assertStringContainsString('geändert', (string) $results[1]['message']);
            self::assertSame(['gofintern' => 1, 'gofseil' => 2], $this->reserved());
            $cart = $this->cart->cart(self::D, $this->user());
            self::assertSame([[], [self::GA]], [$cart['labels']['blanks'], array_column($cart['shops'], 'id')]);

            // Dasselbe Absenden noch einmal: nichts doppelt.
            $again = $this->cart->checkout($request, self::D, $this->user());
            self::assertSame(['labels' => true, self::GA => false, self::GA2 => true], array_column($again, 'ok', 'provider'));
            self::assertSame(['gofintern' => 1, 'gofseil' => 2], $this->reserved());
            self::assertSame(1, (int) $this->conn->fetchOne('SELECT COUNT(*) FROM label_order'));

            // Mit dem neuen Preis geht der Rest durch.
            self::assertTrue($this->cart->checkout(self::request([self::GA => $cart['shops'][0]['total_cents']]), self::D, $this->user())[0]['ok']);
            self::assertSame(['gofbank' => 3, 'gofintern' => 1, 'gofseil' => 2, 'gofzelt' => 1], $this->reserved());
            self::assertSame([], $this->cart->cart(self::D, $this->user())['shops']);
        });
    }

    public function testUnavailablePositionsStayVisibleAndAreNotSent(): void
    {
        $this->withShop(function (): void {
            $this->put(['gofbank' => 5, 'gofzelt' => 2]);
            $this->conn->executeStatement("UPDATE department_grossanlass_offer SET quantity = 4 WHERE id = 'gofbank'");
            $this->em->clear();
            $shop = $this->cart->cart(self::D, $this->user())['shops'][0];
            self::assertEquals(['gofbank' => 'less', 'gofzelt' => null], array_column($shop['items'], 'problem', 'offer_id'));
            self::assertSame(2500, $shop['total_cents']);
            self::assertSame(['gofzelt'], $this->cart->checkout(self::request([self::GA => 2500]), self::D, $this->user())[0]['offers']);
            self::assertSame(['gofbank'], array_column($this->cart->cart(self::D, $this->user())['shops'][0]['items'], 'offer_id'));
            $this->conn->executeStatement("UPDATE department_grossanlass_offer SET status = 'closed' WHERE id = 'gofbank'");
            $this->em->clear();
            self::assertSame('gone', $this->cart->cart(self::D, $this->user())['shops'][0]['items'][0]['problem']);
        });
    }

    public function testBrowserCartSeesOnlyPublicOffersAndNeedsAContact(): void
    {
        $this->withShop(function (): void {
            $lines = ShopCartService::browserLines([['shop_id' => self::GA2, 'offer_id' => 'gofseil', 'quantity' => 2], ['shop_id' => self::GA2, 'offer_id' => 'gofintern', 'quantity' => 1]]);
            $items = $this->cart->shops($lines, null)[0]['items'];
            self::assertSame([null, 'gone'], array_column($items, 'problem'));
            self::assertNull($items[1]['title'], 'Interne Angebote verraten ohne Anmeldung nicht einmal den Titel');

            foreach ([['contact' => ['phone' => ''] + self::CONTACT], ['key' => 'x'], ['expected' => []]] as $wrong) {
                try {
                    $this->cart->checkout($wrong + self::request([self::GA2 => 2500]), null, null, $lines);
                    self::fail(json_encode($wrong, JSON_THROW_ON_ERROR));
                } catch (HttpExceptionInterface $e) {
                    self::assertSame(400, $e->getStatusCode());
                }
            }
            $request = self::request([self::GA2 => 2500, 'labels' => 1700]);
            foreach ([1, 2] as $_) {
                self::assertSame([self::GA2 => true, 'labels' => false], array_column($this->cart->checkout($request, null, null, $lines), 'ok', 'provider'));
                self::assertSame(['gofseil' => 2], $this->reserved());
            }
        });
    }

    /** 20 je Minute und Adresse: Jede Position zählt wie eine einzelne Reservierung. */
    public function testPublicCheckoutKeepsTheRateLimit(): void
    {
        $this->withShop(function ($kernel): void {
            $items = array_map(static fn (int $i): array => ['shop_id' => self::GA, 'offer_id' => "fehlt$i", 'quantity' => 1], range(1, 12));
            $send = static fn (): int => $kernel->handle(Request::create('/api/public/ga-shop/checkout', 'POST', server: ['REMOTE_ADDR' => '203.0.113.1'], content: json_encode(['items' => $items] + self::request([self::GA => 100]), JSON_THROW_ON_ERROR)))->getStatusCode();
            self::assertSame([200, 429], [$send(), $send()]);
        });
    }
}
