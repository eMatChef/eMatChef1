<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Controller\DepartmentLabelShopController;
use App\Controller\LabelServiceController;
use App\Entity\User;
use App\Service\Label\LabelOrderService;
use App\Service\Public\PublicCodeBlockService;
use App\Tests\Wiring\FreshKernel;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/** Etiketten im Shop (knowledge/02_core/02): bestellen, annehmen, drucken, versenden; Rechte an beiden Enden. Endet mit Rollback. */
final class LabelOrderIntegrationTest extends TestCase
{
    private const D1 = 'odplo0000000000000a1';
    private const D2 = 'odplo0000000000000b1';

    private Connection $conn;
    private EntityManagerInterface $em;
    private LabelOrderService $orders;
    private PublicCodeBlockService $blocks;
    private DepartmentLabelShopController $shop;
    private LabelServiceController $service;
    /** @var array<string, User> */
    private array $users;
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
                $this->conn->executeStatement("INSERT INTO organisation (id,name,created_at,updated_at) VALUES ('orglo000000000000000','Org',now(),now())");
                foreach ([self::D1, self::D2] as $id) {
                    $this->conn->executeStatement("INSERT INTO department (id,organisation_id,name,created_at,updated_at,demo_mode,is_grossanlass) VALUES (?,'orglo000000000000000',?,now(),now(),false,false)", [$id, 'Test ' . $id]);
                }
                foreach (['mw' => ['ROLE_USER', self::D1, 'dep-mw'], 'fremd' => ['ROLE_USER', self::D2, 'dep-dc'], 'l1' => ['ROLE_USER', self::D1, 'dep-l1'], 'druck' => [LabelOrderService::SERVICE_ROLE, null, null]] as $key => [$role, $department, $memberRole]) {
                    $this->conn->executeStatement('INSERT INTO profile (id,email,first_name,last_name,roles,created_at,updated_at) VALUES (?,?,\'T\',\'T\',?,now(),now())', ['oprlo' . $key, "lo-$key@example.org", json_encode([$role])]);
                    $this->conn->executeStatement("INSERT INTO \"user\" (id,profile_id,state,password,email_verified,created_at,updated_at) VALUES (?,?,'active','pw',true,now(),now())", ['ouslo' . $key, 'oprlo' . $key]);
                    if ($department !== null) {
                        $this->conn->executeStatement('INSERT INTO membership (user_id,department_id,role,is_primary) VALUES (?,?,?,false)', ['ouslo' . $key, $department, $memberRole]);
                    }
                    $this->users[$key] = $em->find(User::class, 'ouslo' . $key);
                }
                $this->orders = $container->get(LabelOrderService::class);
                $this->blocks = $container->get(PublicCodeBlockService::class);
                $this->shop = $container->get(DepartmentLabelShopController::class);
                $this->service = $container->get(LabelServiceController::class);
                $this->product = (string) $this->orders->saveProduct(null, [
                    'name' => 'Polyester', 'size' => '50x25', 'shipping_cents' => 700, 'active' => true,
                    'prices' => [['quantity' => 5, 'price_cents' => 1000], ['quantity' => 3, 'price_cents' => 600]],
                ])->getId();
                $test();
            } finally {
                $this->conn->rollBack();
            }
        }, GrossanlassStaffingIntegrationTest::url(), [LabelOrderService::class, PublicCodeBlockService::class, DepartmentLabelShopController::class, LabelServiceController::class]);
    }

    /** @param array<string, mixed> $data */
    private function order(array $data = [], string $user = 'mw', string $department = self::D1): Response
    {
        return $this->shop->order($department, self::json($data + ['product_id' => $this->product, 'quantity' => 3, 'address' => "Pfadi Test\nWeg 1\n3000 Bern", 'total_cents' => 1300]), $this->users[$user]);
    }

    /** @param array<string, mixed> $data */
    private static function json(array $data): Request
    {
        return new Request(content: json_encode($data, JSON_THROW_ON_ERROR));
    }

    /** @return array<string, mixed> */
    private static function data(Response $response, int $status = 200): array
    {
        self::assertSame($status, $response->getStatusCode(), (string) $response->getContent());

        return json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR);
    }

    public function testShopApisNeedALogin(): void
    {
        FreshKernel::run(static function ($kernel): void {
            foreach (['label-shop', 'supplier-shop/companies', 'supplier-shop/catalog', 'supplier-shop/templates', 'supplier-deliveries'] as $path) {
                self::assertSame(401, $kernel->handle(Request::create('/api/departments/' . self::D1 . '/' . $path))->getStatusCode(), $path);
            }
            self::assertSame(401, $kernel->handle(Request::create('/api/label-service'))->getStatusCode());
            self::assertSame(200, $kernel->handle(Request::create('/api/public/ga-shop'))->getStatusCode());
        }, GrossanlassStaffingIntegrationTest::url(), []);
    }

    public function testOrderRunsFromShopToFreeLabels(): void
    {
        $this->withShop(function (): void {
            $id = self::data($this->order(), 201)['id'];
            self::assertSame(1, self::data($this->service->count($this->users['druck']))['submitted']);

            // Ein späterer Preis ändert die Bestellung nicht.
            $this->service->saveProduct(self::json(['name' => 'Neu', 'size' => '76x25', 'shipping_cents' => 0, 'active' => true, 'prices' => [['quantity' => 3, 'price_cents' => 9900]]]), $this->users['druck'], $this->product);

            // Doppelter Klick auf «Annehmen»: ein Block.
            self::data($this->service->accept(self::ids([$id]), $this->users['druck']));
            self::data($this->service->accept(self::ids([$id]), $this->users['druck']));
            $codes = $this->conn->fetchFirstColumn('SELECT public_code FROM public_code WHERE department_id = ? ORDER BY public_code', [self::D1]);
            self::assertCount(3, $codes);
            self::assertSame(0, self::data($this->shop->show(self::D1, $this->users['mw']))['stock']['free']);

            // Vor dem Versand frei wird nichts: weder ungedruckt versenden noch den Block direkt freigeben.
            self::data($this->service->ship(self::ids([$id]), $this->users['druck']), 409);
            $blockId = (string) $this->conn->fetchOne('SELECT block_id FROM label_order WHERE id = ?', [$id]);
            try {
                $this->blocks->release($blockId, $this->users['druck']);
                self::fail('Freigabe an der Bestellung vorbei');
            } catch (\Symfony\Component\HttpKernel\Exception\ConflictHttpException) {
            }

            $pdf = $this->service->print(self::ids([$id]), $this->users['druck']);
            self::assertStringStartsWith('%PDF', (string) $pdf->getContent());
            // Das PDF allein gilt nicht als Druck; ein Fehldruck nach der Bestätigung holt den Auftrag zurück.
            self::data($this->service->ship(self::ids([$id]), $this->users['druck']), 409);
            self::data($this->service->printed(self::ids([$id]), $this->users['druck']));
            self::assertSame(['new' => 0, 'print' => 0, 'ship' => 1, 'shipped' => 0, 'done' => 0], $this->counts());
            self::data($this->service->misprint($id, self::json(['code' => $codes[0]]), $this->users['druck']));
            self::data($this->service->ship(self::ids([$id]), $this->users['druck']), 409);
            self::data($this->service->printed(self::ids([$id]), $this->users['druck']), 409);
            $this->service->print(self::ids([$id]), $this->users['druck']);
            self::data($this->service->printed(self::ids([$id]), $this->users['druck']));
            self::data($this->service->printed(self::ids([$id]), $this->users['druck']));
            self::data($this->service->ship(self::ids([$id]), $this->users['druck']));
            // Verlorene Sendung: Nachdruck geht auch nach dem Versand, mit Eintrag im Protokoll; nach dem Eingang nicht mehr.
            self::assertStringStartsWith('%PDF', (string) $this->service->print(self::ids([$id], ['reprint' => true]), $this->users['druck'])->getContent());
            self::assertSame(1, (int) $this->conn->fetchOne("SELECT COUNT(*) FROM log_dep_material WHERE action = 'code_block.reprinted' AND department_id = ?", [self::D1]));

            self::data($this->service->paid($id, self::json(['paid' => true]), $this->users['druck']));
            self::data($this->shop->received(self::D1, $id, $this->users['mw']));
            self::data($this->service->print(self::ids([$id], ['reprint' => true]), $this->users['druck']), 409);
            $shop = self::data($this->shop->show(self::D1, $this->users['mw']));
            self::assertSame(['free' => 3, 'assigned' => 0, 'blocked' => 1], $shop['stock']);
            $order = $shop['orders'][0];
            self::assertSame(['received', 'Polyester', '50x25', 600, 700, "Pfadi Test\nWeg 1\n3000 Bern"], [$order['status'], $order['product_name'], $order['size'], $order['price_cents'], $order['shipping_cents'], $order['address']]);
            self::assertNotNull($order['paid_at']);
            self::assertEqualsCanonicalizing(
                ['label_order.submitted', 'label_order.accepted', 'label_order.printed', 'label_order.printed', 'label_order.shipped', 'label_order.paid', 'label_order.received'],
                $this->conn->fetchFirstColumn("SELECT action FROM log_dep_material WHERE subject_type = 'label_order' AND subject_id = ?", [$id]),
            );
        });
    }

    /**
     * @param list<string> $ids
     * @param array<string, mixed> $data
     */
    private static function ids(array $ids, array $data = []): Request
    {
        return self::json(['ids' => $ids] + $data);
    }

    /** @return array<string, int> */
    private function counts(string $query = ''): array
    {
        return self::data($this->service->overview(Request::create('/?' . $query), $this->users['druck']))['counts'];
    }

    public function testMailsAndMessagesFollowTheOrderOnce(): void
    {
        $this->withShop(function (): void {
            $mails = fn (): array => $this->conn->fetchFirstColumn("SELECT recipient || ': ' || replace(subject, (SELECT ' ET-' || SUBSTR(id, 4, 4) || '-' || UPPER(RIGHT(id, 8)) FROM label_order), '') FROM log_system_mail WHERE kind = 'label_order.notification' ORDER BY 1");
            $id = self::data($this->order(), 201)['id'];
            self::assertSame(['lo-druck@example.org: Neue Etikettenbestellung – eMatChef', 'lo-mw@example.org: Etikettenbestellung erhalten – eMatChef'], $mails());

            $this->conn->executeStatement('DELETE FROM log_system_mail');
            self::data($this->service->accept(self::ids([$id]), $this->users['druck']));
            self::data($this->service->accept(self::ids([$id]), $this->users['druck']));
            $this->service->print(self::ids([$id]), $this->users['druck']);
            self::data($this->service->printed(self::ids([$id]), $this->users['druck']));
            self::data($this->service->ship(self::ids([$id]), $this->users['druck']));
            self::data($this->service->ship(self::ids([$id]), $this->users['druck']));
            self::data($this->service->paid($id, self::json(['paid' => true]), $this->users['druck']));
            self::assertSame(['lo-mw@example.org: Etikettenbestellung angenommen – eMatChef', 'lo-mw@example.org: Etikettenbestellung versendet – eMatChef'], $mails());
            self::assertSame(2, (int) $this->conn->fetchOne("SELECT COUNT(*) FROM inbox_message WHERE type = 'label_order' AND recipient_user_id = ? AND body <> ''", [$this->users['mw']->getId()]));
        });
    }

    public function testMailErrorDoesNotStopTheOrder(): void
    {
        $before = $_ENV['MAILER_DSN'] ?? null;
        $_ENV['MAILER_DSN'] = $_SERVER['MAILER_DSN'] = 'smtp://127.0.0.1:1';
        try {
            $this->withShop(function (): void {
                $id = self::data($this->order(), 201)['id'];
                self::assertSame('accepted', self::data($this->service->accept(self::ids([$id]), $this->users['druck']))['orders'][0]['status']);
                self::assertSame(['failed'], $this->conn->fetchFirstColumn("SELECT DISTINCT status FROM log_system_mail WHERE kind = 'label_order.notification'"));
            });
        } finally {
            if ($before === null) {
                unset($_ENV['MAILER_DSN'], $_SERVER['MAILER_DSN']);
            } else {
                $_ENV['MAILER_DSN'] = $_SERVER['MAILER_DSN'] = $before;
            }
        }
    }

    public function testTabsSearchAndPages(): void
    {
        $this->withShop(function (): void {
            $ids = array_map(fn (): string => self::data($this->order(), 201)['id'], range(1, 3));
            self::data($this->service->cancel($ids[0], $this->users['druck']));
            $this->conn->executeStatement("UPDATE label_order SET status = 'received' WHERE id = ?", [$ids[1]]);

            // Erhalten, aber unbezahlt: bleibt unter «Versendet».
            self::assertSame(['new' => 1, 'print' => 0, 'ship' => 0, 'shipped' => 1, 'done' => 1], $this->counts());
            $year = (new \DateTime())->format('Y');
            $suffix = strtoupper(substr($ids[2], -8));
            self::assertSame("ET-$year-$suffix", $this->conn->fetchOne("SELECT changes->>'number' FROM log_dep_material WHERE subject_id = ?", [$ids[2]]));
            foreach (["ET-$year-$suffix", "et-$year-" . strtolower($suffix), "$year-$suffix", $suffix] as $search) {
                self::assertSame(1, array_sum($this->counts('q=' . $search)), $search);
            }
            self::assertSame(0, array_sum($this->counts("q=ET-1999-$suffix")));
            self::assertSame(0, array_sum($this->counts('q=' . urlencode('100%'))));
            self::assertSame(3, array_sum($this->counts('q=' . urlencode('test ' . self::D1))));

            // Geblättert wird nach Departments: Keines steht auf zwei Seiten.
            $this->conn->executeStatement("UPDATE label_order SET status = 'submitted', created_at = created_at - interval '1 hour'");
            $other = self::data($this->order([], 'fremd', self::D2), 201)['id'];
            $page = fn (int $offset): array => self::data($this->service->overview(Request::create("/?tab=new&limit=1&offset=$offset"), $this->users['druck']));
            [$first, $second] = [$page(0), $page(1)];
            self::assertSame([true, false], [$first['more'], $second['more']]);
            self::assertSame([[$other], 3], [array_column($first['groups'][0]['orders'], 'id'), $first['groups'][0]['labels']]);
            self::assertEqualsCanonicalizing($ids, array_column($second['groups'][0]['orders'], 'id'));
            self::assertSame(9, $second['groups'][0]['labels']);
        });
    }

    public function testOrdersOfADepartmentGoTogether(): void
    {
        $this->withShop(function (): void {
            $ids = [self::data($this->order(), 201)['id'], self::data($this->order(['quantity' => 5, 'total_cents' => 1700, 'address' => 'Anderswo 2']), 201)['id']];
            $other = self::data($this->order([], 'fremd', self::D2), 201)['id'];
            $this->conn->executeStatement('DELETE FROM log_system_mail');

            self::data($this->service->accept(self::ids([$ids[0], $other]), $this->users['druck']), 400);
            self::assertSame(3, $this->counts()['new']);
            self::data($this->service->accept(self::ids($ids), $this->users['druck']));
            self::assertSame(2, (int) $this->conn->fetchOne('SELECT COUNT(DISTINCT block_id) FROM label_order WHERE department_id = ?', [self::D1]));

            // Verschiedene Grössen nie im selben PDF; gleiche ergeben eines mit allen Etiketten.
            $this->conn->executeStatement("UPDATE label_order SET size = '76x25' WHERE id = ?", [$ids[1]]);
            $this->em->clear();
            self::data($this->service->print(self::ids($ids), $this->druck()), 400);
            $this->conn->executeStatement("UPDATE label_order SET size = '50x25'");
            $this->em->clear();
            self::assertSame(8, preg_match_all('~/Type /Page\b~', (string) $this->service->print(self::ids($ids), $this->druck())->getContent()));
            self::data($this->service->printed(self::ids($ids), $this->druck()));

            // Verschiedene Lieferadressen nur nach Bestätigung; danach eine Mail und eine Nachricht mit beiden Nummern.
            self::data($this->service->ship(self::ids($ids), $this->druck()), 409);
            self::data($this->service->ship(self::ids($ids, ['mixed_addresses' => true]), $this->druck()));
            self::assertSame(2, $this->counts()['shipped']);
            self::assertSame(1, (int) $this->conn->fetchOne("SELECT COUNT(*) FROM log_system_mail WHERE subject LIKE '%und 1 weitere versendet%'"));
            $body = (string) $this->conn->fetchOne("SELECT body FROM inbox_message WHERE subject LIKE '%versendet'");
            foreach ($ids as $id) {
                self::assertStringContainsString(strtoupper(substr($id, -8)), $body);
            }
        });
    }

    /** 100 × 1 ergibt 100 Codes, 10 × 5 ergibt 10 Codes auf 50 Seiten; der Preis folgt den Etiketten. */
    public function testCopiesShareACode(): void
    {
        $this->withShop(function (): void {
            $this->service->saveProduct(self::json(['name' => 'Sätze', 'size' => '50x25', 'shipping_cents' => 0, 'active' => true, 'prices' => [['quantity' => 50, 'price_cents' => 500], ['quantity' => 100, 'price_cents' => 900]]]), $this->users['druck'], $this->product);
            foreach ([[100, 1, 900, 100], [50, 5, 500, 10]] as [$labels, $copies, $price, $codes]) {
                $order = self::data($this->order(['quantity' => $labels, 'copies' => $copies, 'total_cents' => $price]), 201);
                self::assertSame([$labels, $copies, $codes], [$order['quantity'], $order['copies'], $order['codes']]);
                self::data($this->service->accept(self::ids([$order['id']]), $this->users['druck']));
                self::assertSame($codes, (int) $this->conn->fetchOne('SELECT COUNT(*) FROM public_code c JOIN label_order o ON o.block_id = c.block_id WHERE o.id = ?', [$order['id']]));
                $pdf = (string) $this->service->print(self::ids([$order['id']]), $this->users['druck'])->getContent();
                self::assertSame($labels, preg_match_all('~/Type /Page\b~', $pdf));
            }
            // Kopien eines Codes liegen direkt hintereinander.
            $block = (string) $this->conn->fetchOne('SELECT block_id FROM label_order WHERE copies = 5');
            $labels = [];
            $this->blocks->print([$block => 5], true, $this->users['druck'], static function (array $codes) use (&$labels): string {
                $labels = $codes;

                return 'pdf';
            });
            self::assertSame(array_fill(0, 10, 1), array_map(static fn (array $set): int => \count(array_unique($set)), array_chunk($labels, 5)));

            foreach ([0, 3, 11] as $copies) {
                self::data($this->order(['quantity' => 50, 'copies' => $copies, 'total_cents' => 500]), 400);
            }
        });
    }

    private function druck(): User
    {
        return $this->em->find(User::class, 'ouslodruck');
    }

    public function testRightsOnBothSides(): void
    {
        $this->withShop(function (): void {
            $id = self::data($this->order(), 201)['id'];

            // Etikettenservice: ohne Freigabe nichts, auch nicht für den Besteller.
            foreach (['mw', 'fremd'] as $user) {
                self::data($this->service->overview(new Request(), $this->users[$user]), 403);
                self::data($this->service->count($this->users[$user]), 403);
                self::data($this->service->accept(self::ids([$id]), $this->users[$user]), 403);
                self::data($this->service->saveProduct(self::json([]), $this->users[$user]), 403);
            }
            // Shop: nur mw und dc des eigenen Departments; die Freigabe öffnet kein Department.
            foreach (['fremd', 'l1', 'druck'] as $user) {
                self::data($this->shop->show(self::D1, $this->users[$user]), 403);
                self::data($this->order(user: $user), 403);
                self::data($this->shop->cancel(self::D1, $id, $this->users[$user]), 403);
            }
            // Fremde Bestellung über das eigene Department: nicht auffindbar.
            self::data($this->shop->cancel(self::D2, $id, $this->users['fremd']), 404);
            self::assertSame([], self::data($this->shop->show(self::D2, $this->users['fremd']))['orders']);

            // Die Freigabe sieht nur, was sie zum Drucken und Versenden braucht.
            self::assertSame(
                ['id', 'number', 'product_name', 'size', 'quantity', 'copies', 'codes', 'price_cents', 'shipping_cents', 'address', 'status', 'created_at', 'accepted_at', 'printed_at', 'shipped_at', 'received_at', 'paid_at', 'cancelled_at', 'free', 'unprinted'],
                array_keys(self::data($this->service->overview(new Request(), $this->users['druck']))['groups'][0]['orders'][0]),
            );
        });
    }

    public function testOrderNeedsTheShownPriceAndAnActiveOffer(): void
    {
        $this->withShop(function (): void {
            self::data($this->order(['total_cents' => 600]), 409);
            self::data($this->order(['quantity' => 4]), 409);
            self::data($this->order(['address' => ' ']), 400);
            self::data($this->service->saveProduct(self::json(['name' => 'X', 'size' => '50x25', 'shipping_cents' => 0, 'prices' => [['quantity' => 3, 'price_cents' => -1]]]), $this->users['druck']), 400);
            self::assertTrue($this->orders->hasOffers(self::D1));

            $id = self::data($this->order(), 201)['id'];
            self::data($this->shop->received(self::D1, $id, $this->users['mw']), 409);
            self::data($this->shop->cancel(self::D1, $id, $this->users['mw']));
            self::data($this->service->accept(self::ids([$id]), $this->users['druck']), 409);

            $this->conn->executeStatement('UPDATE label_product SET active = false');
            self::assertFalse($this->orders->hasOffers(self::D1));
            $this->conn->executeStatement('UPDATE department SET is_grossanlass = true WHERE id = ?', [self::D1]);
            self::assertFalse($this->orders->hasOffers(self::D1));
        });
    }
}
