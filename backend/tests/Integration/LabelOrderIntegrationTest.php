<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Controller\DepartmentLabelShopController;
use App\Controller\DepartmentShopCartController;
use App\Controller\LabelServiceController;
use App\Controller\PrintTaskController;
use App\Entity\MaterialBatch;
use App\Entity\User;
use App\Service\Label\LabelOrderService;
use App\Service\Label\LabelOverviewService;
use App\Service\Public\PublicCodeBlockService;
use App\Tests\Wiring\FreshKernel;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Uid\Uuid;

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
    private DepartmentShopCartController $cart;
    private LabelServiceController $service;
    private PrintTaskController $print;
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
                $this->cart = $container->get(DepartmentShopCartController::class);
                $this->service = $container->get(LabelServiceController::class);
                $this->print = $container->get(PrintTaskController::class);
                $tokens = new TokenStorage();
                $tokens->setToken(new UsernamePasswordToken($this->users['mw'], 'main', ['ROLE_USER']));
                $locator = new Container();
                $locator->set('security.token_storage', $tokens);
                $this->print->setContainer($locator);
                $this->product = (string) $this->orders->saveProduct(null, [
                    'name' => 'Polyester', 'size' => '50x25', 'shipping_cents' => 700, 'active' => true,
                    'prices' => [['quantity' => 5, 'price_cents' => 1000], ['quantity' => 3, 'price_cents' => 600]],
                ])->getId();
                $test();
            } finally {
                $this->conn->rollBack();
            }
        }, GrossanlassStaffingIntegrationTest::url(), [LabelOrderService::class, PublicCodeBlockService::class, DepartmentLabelShopController::class, DepartmentShopCartController::class, LabelServiceController::class, PrintTaskController::class]);
    }

    /**
     * Vorgedruckte Etiketten in den Warenkorb und absenden.
     *
     * @param array<string, mixed> $data
     */
    private function order(array $data = [], string $user = 'mw', string $department = self::D1): Response
    {
        $data += ['product_id' => $this->product, 'quantity' => 3, 'copies' => 1, 'address' => "Pfadi Test\nWeg 1\n3000 Bern", 'total_cents' => 1300];
        $put = $this->cart->put($department, self::json(['items' => [['kind' => 'label', 'ref_id' => $data['product_id'], 'quantity' => $data['quantity'], 'copies' => $data['copies']]]]), $this->users[$user]);

        return $put->getStatusCode() === 200 ? $this->checkout($data['address'], $data['total_cents'], $user, $department) : $put;
    }

    /** Checkout nur mit Etiketten: 201 mit der Bestellung, sonst der Fehler. */
    private function checkout(string $address, int $cents, string $user = 'mw', string $department = self::D1): Response
    {
        $response = $this->cart->checkout($department, self::json(['key' => Uuid::v4()->toRfc4122(), 'contact' => ['address' => $address], 'expected' => ['labels' => $cents]]), $this->users[$user]);
        if ($response->getStatusCode() !== 200) {
            return $response;
        }
        $result = self::data($response)['results'][0];
        if (!$result['ok']) {
            return new JsonResponse(['error' => $result['message']], 409);
        }
        self::assertCount(1, $result['numbers']);

        return new JsonResponse(array_column(self::data($this->shop->show($department, $this->users[$user]))['orders'], null, 'number')[$result['numbers'][0]], 201);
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
            foreach (['label-shop', 'label-shop/objects', 'label-shop/cart', 'shop-cart', 'supplier-shop/companies', 'supplier-shop/catalog', 'supplier-shop/templates', 'supplier-deliveries'] as $path) {
                self::assertSame(401, $kernel->handle(Request::create('/api/departments/' . self::D1 . '/' . $path))->getStatusCode(), $path);
            }
            self::assertSame(401, $kernel->handle(Request::create('/api/label-service'))->getStatusCode());
            self::assertSame(200, $kernel->handle(Request::create('/api/public/ga-shop'))->getStatusCode());
        }, GrossanlassStaffingIntegrationTest::url(), []);
    }

    /** Beispiel aus #590: 10 Kisten zu je 5 Etiketten sind 50 Etiketten, 10 Codes, kein neues Material und kein Bestand. */
    public function testNamedLabelsForExistingCrates(): void
    {
        $this->withShop(function (): void {
            $this->conn->executeStatement("INSERT INTO material_item (id,department_id,name,material_type,tracking_type,is_container,is_rentable,rental_external_allowed,rental_requires_approval,is_js_material,is_consumable,is_food,onboarding_sandbox,created_at,updated_at) VALUES ('mitlo000000000000001',?,'Küchenkiste','physical','serialized',true,false,false,false,false,false,false,false,now(),now())", [self::D1]);
            foreach (range(1, 10) as $i) {
                $this->conn->executeStatement("INSERT INTO material_batch (id,material_item_id,qty,is_initial,batch_type,status,serial_number,is_container,acquired_on,created_at,currency) VALUES (?,'mitlo000000000000001',1,true,'initial','active',?,false,now(),now(),'CHF')", [sprintf('mbalo%015d', $i), sprintf('K-%02d', $i)]);
            }
            $crate = self::data($this->service->saveProduct(self::json(['name' => 'Kiste', 'template' => 'crate', 'shipping_cents' => 700, 'active' => true, 'prices' => [['quantity' => 1, 'price_cents' => 100], ['quantity' => 50, 'price_cents' => 2500]]]), $this->users['druck']));
            self::assertSame('100x50', $crate['size'], 'Die Vorlage bestimmt die Grösse');
            $shop = self::data($this->shop->show(self::D1, $this->users['mw']));
            self::assertTrue($shop['named']);
            self::assertSame(['Polyester'], array_column($shop['products'], 'name'), 'Vorlagen stehen nicht bei den Etiketten auf Vorrat');
            self::data($this->order(['product_id' => $crate['id'], 'quantity' => 50, 'total_cents' => 3200]), 409);

            $objects = self::data($this->shop->objects(self::D1, $this->users['mw']))['objects'];
            self::assertCount(10, $objects);
            self::assertSame(['crate', 'Küchenkiste', 'K-01', 'none'], [$objects[0]['kind'], $objects[0]['title'], $objects[0]['detail'], $objects[0]['origin']]);
            self::data($this->shop->objects(self::D1, $this->users['l1']), 403);
            self::data($this->shop->objects(self::D1, $this->users['fremd']), 403);

            $items = array_map(static fn (array $o): array => ['entity_type' => $o['entity_type'], 'entity_id' => $o['entity_id'], 'product_id' => $crate['id'], 'copies' => 5], $objects);
            self::data($this->shop->addToCart(self::D1, self::json(['items' => $items]), $this->users['mw']));
            $cart = self::data($this->shop->addToCart(self::D1, self::json(['items' => $items]), $this->users['mw']));
            self::assertSame([50, 10, 2500, 700], [$cart['labels'], $cart['codes'], $cart['price_cents'], $cart['shipping_cents']], 'Ein zweiter Klick legt nichts doppelt an');
            // Der Druckkorb erkennt dieselben Kisten.
            $this->conn->executeStatement("INSERT INTO print_task_item (id,department_id,entity_type,entity_id,label,public_url,status,created_at) VALUES ('pptk1',?,'batch','mbalo000000000000001','K','https://qr.example.org/x','pending',now()), ('pptk2',?,'activity','mbalo000000000000001','A','https://qr.example.org/x','pending',now())", [self::D1, self::D1]);
            self::assertEqualsCanonicalizing(['batch' => true, 'activity' => false], array_column(self::data($this->print->list(new Request(['department_id' => self::D1]))), 'is_crate', 'entity_type'));
            // Ein fremdes Department kann das Objekt nicht bestellen.
            self::data($this->shop->addToCart(self::D2, self::json(['items' => $items]), $this->users['fremd']), 404);

            $before = $this->conn->fetchAssociative('SELECT (SELECT COUNT(*) FROM material_batch) AS batches, (SELECT SUM(qty) FROM material_batch) AS qty, (SELECT COUNT(*) FROM public_code_block) AS blocks');
            $checkout = fn (int $cents): Response => $this->checkout("Pfadi Test\n3000 Bern", $cents);
            self::data($checkout(1), 409);
            $order = self::data($checkout(3200), 201);
            self::assertSame([50, 10, true], [$order['quantity'], $order['codes'], $order['named']]);
            self::data($checkout(3200), 409);
            self::assertSame(['ordered'], $this->origins());

            // Codes der Bestellung: beide Seiten sehen die Namen auf den Etiketten, nur das Department den Verweis.
            $codes = self::data($this->shop->codes(self::D1, $order['id'], new Request(['q' => 'k-01']), $this->users['mw']));
            self::assertSame([5, null], [$codes['codes'][0]['copies'], $codes['codes'][0]['qty']]);
            self::assertSame([1, 'Küchenkiste', 'K-01', 'assigned', 'mitlo000000000000001'], [$codes['total'], $codes['codes'][0]['title'], $codes['codes'][0]['detail'], $codes['codes'][0]['status'], $codes['codes'][0]['material_id']]);
            $codes = self::data($this->service->codes($order['id'], new Request(), $this->users['druck']));
            self::assertSame([10, 'Küchenkiste', null], [$codes['total'], $codes['codes'][0]['title'], $codes['codes'][0]['material_id']]);

            // Bestellt, aber noch nicht da: Es zählt, was heute klebt.
            $overview = new LabelOverviewService($this->em);
            self::assertSame([], $overview->materialLabels(self::D1));
            $this->conn->executeStatement("UPDATE label_item SET previous_origin = 'self' WHERE entity_id = 'mbalo000000000000001'");
            self::assertSame(['mitlo000000000000001' => ['self' => 1, 'delivered' => 0, 'other' => 9]], $overview->materialLabels(self::D1));
            $label = $overview->batchLabels(self::D1, ['mbalo000000000000001'])['mbalo000000000000001'];
            self::assertSame(['ordered', 'self', null, $order['number'], 'submitted'], [$label['origin'], $label['stuck'], $label['since'], $label['order']['number'] ?? null, $label['order']['status'] ?? null]);

            // Spätere Namen ändern den Auftrag nicht; gedruckt wird erst nach dem Annehmen.
            $this->conn->executeStatement("UPDATE material_item SET name = 'Anders' WHERE id = 'mitlo000000000000001'");
            $ids = self::ids([$order['id']]);
            self::data($this->service->labels($ids, $this->users['druck']), 409);
            self::data($this->service->accept($ids, $this->users['druck']));
            self::data($this->service->labels($ids, $this->users['mw']), 403);
            $labels = self::data($this->service->labels($ids, $this->users['druck']))['labels'];
            self::assertCount(10, $labels);
            self::assertSame(50, array_sum(array_column($labels, 'copies')));
            self::assertCount(10, array_unique(array_column($labels, 'public_code')));
            self::assertSame(['Küchenkiste', 'K-01'], [$labels[0]['title'], $labels[0]['detail']]);
            self::assertEqualsCanonicalizing(['number', 'copies', 'public_code', 'public_url', 'template', 'version', 'size', 'title', 'detail', 'contents'], array_keys($labels[0]), 'Keine weiteren Daten des Departments');

            self::data($this->service->ship($ids, $this->users['druck']), 409);
            self::data($this->service->printed($ids, $this->users['druck']));
            self::data($this->service->ship($ids, $this->users['druck']));
            self::data($this->shop->received(self::D1, $order['id'], $this->users['mw']));
            self::assertSame(['delivered'], $this->origins());
            self::assertSame(['mitlo000000000000001' => ['self' => 0, 'delivered' => 10, 'other' => 0]], $overview->materialLabels(self::D1));
            $label = $overview->batchLabels(self::D1, ['mbalo000000000000001'])['mbalo000000000000001'];
            self::assertSame(['delivered', 'delivered', null], [$label['origin'], $label['stuck'], $label['order']]);
            self::assertSame([$order['number'], 'received', 5, 1], [$label['latest']['number'] ?? null, $label['latest']['status'] ?? null, $label['latest']['labels'] ?? null, $label['orders']]);
            self::assertNotNull($label['since']);

            // Verlauf: ein Eintrag je Material und Vorgang; Storno durch den Etikettenservice ohne Person, nur alter Bestand ist von Hand setzbar.
            $crates = array_map(static fn (int $i): array => ['entity_type' => 'batch', 'entity_id' => sprintf('mbalo%015d', $i)], [1, 2]);
            $this->em->clear();
            self::data($this->shop->origin(self::D1, self::json(['items' => $crates, 'origin' => 'none']), $this->users['mw']), 409);
            $this->setOrigin(null);
            self::data($this->shop->origin(self::D1, self::json(['items' => $crates, 'origin' => 'delivered']), $this->users['mw']), 400);
            self::data($this->shop->origin(self::D1, self::json(['items' => $crates, 'origin' => 'none']), $this->users['mw']));
            self::data($this->shop->addToCart(self::D1, self::json(['items' => [$items[0]]]), $this->users['mw']));
            $second = self::data($checkout(1200), 201);
            self::data($this->service->cancel($second['id'], $this->users['druck']));
            $log = $this->conn->fetchAllAssociative("SELECT action, actor_user_id, actor_kind, changes, related FROM log_dep_material WHERE subject_id = 'mitlo000000000000001' AND action LIKE 'batch.label%' ORDER BY id");
            self::assertEqualsCanonicalizing(['batch.label_ordered', 'batch.label_delivered', 'batch.label_origin', 'batch.label_ordered', 'batch.label_cancelled'], array_column($log, 'action'));
            $entries = array_column($log, null, 'action');
            self::assertSame([null, 'label_service'], [$entries['batch.label_cancelled']['actor_user_id'], $entries['batch.label_cancelled']['actor_kind']]);
            self::assertSame(['ouslomw', 'user'], [$entries['batch.label_origin']['actor_user_id'], $entries['batch.label_origin']['actor_kind']]);
            $changes = json_decode((string) $entries['batch.label_origin']['changes'], true);
            self::assertSame([['unknown', 'none'], ['unknown', 'none']], array_map(static fn (array $l): array => [$l['old'], $l['new']], $changes['labels']));
            $changes = json_decode((string) $entries['batch.label_delivered']['changes'], true);
            self::assertSame([$order['number'], 10, 5, 'Kiste'], [$changes['order_number'], \count($changes['labels']), $changes['labels'][0]['copies'], $changes['labels'][0]['product']]);
            self::assertCount(10, json_decode((string) $entries['batch.label_delivered']['related'], true));
            self::assertSame($before, $this->conn->fetchAssociative('SELECT (SELECT COUNT(*) FROM material_batch) AS batches, (SELECT SUM(qty) FROM material_batch) AS qty, (SELECT COUNT(*) FROM public_code_block) AS blocks'));
        });
    }

    public function testCancelledNamedOrderRestoresTheOrigin(): void
    {
        $this->withShop(function (): void {
            $this->conn->executeStatement("INSERT INTO address (id,department_id,name,type,created_at,updated_at) VALUES ('oadlo000000000000001',?,'Hauptlager','storage',now(),now())", [self::D1]);
            $place = ['entity_type' => 'storage_address', 'entity_id' => 'oadlo000000000000001'];
            self::data($this->shop->origin(self::D1, self::json(['items' => [$place], 'origin' => 'ordered']), $this->users['mw']), 400);
            // Zwei Formate für dasselbe Objekt: zwei Positionen, ein Code.
            $items = array_map(fn (string $template): array => $place + ['copies' => 1, 'product_id' => self::data($this->service->saveProduct(self::json(['name' => $template, 'template' => $template, 'shipping_cents' => 0, 'active' => true, 'prices' => [['quantity' => 1, 'price_cents' => 100]]]), $this->users['druck']))['id']], ['crate', 'shelf_barcode']);
            $cart = self::data($this->shop->addToCart(self::D1, self::json(['items' => $items]), $this->users['mw']));
            self::assertSame([2, 1, 200], [$cart['labels'], $cart['codes'], $cart['price_cents']]);
            self::assertEqualsCanonicalizing(['100x50', '76x25'], array_column($cart['products'], 'size'));
            $order = self::data($this->checkout('Bern', 200), 201);
            self::assertSame(['ordered'], $this->origins());
            self::data($this->shop->cancel(self::D1, $order['id'], $this->users['mw']));
            self::assertSame(['none'], $this->origins());
            // Von Hand nur bei altem Bestand ohne Angabe.
            $this->em->clear();
            self::data($this->shop->origin(self::D1, self::json(['items' => [$place], 'origin' => 'self']), $this->users['mw']), 409);
            $this->setOrigin(null);
            self::data($this->shop->origin(self::D1, self::json(['items' => [$place], 'origin' => 'self']), $this->users['mw']));
            self::assertSame(['self'], $this->origins());
            $cart = self::data($this->shop->addToCart(self::D1, self::json(['items' => $items]), $this->users['mw']));
            self::assertCount(1, self::data($this->shop->removeFromCart(self::D1, self::json(['ids' => [$cart['items'][0]['id']]]), $this->users['mw']))['items']);
            self::assertSame([], self::data($this->shop->removeFromCart(self::D1, self::json([]), $this->users['mw']))['items']);
        });
    }

    /** «Selbst drucken und später bestellen»: Druckkorb und Warenkorb tragen denselben Code, in jeder Reihenfolge. */
    public function testPrintedAndOrderedLabelKeepsTheRightOrigin(): void
    {
        $this->withShop(function (): void {
            $this->conn->executeStatement("INSERT INTO address (id,department_id,name,type,created_at,updated_at) VALUES ('oadlo000000000000001',?,'Hauptlager','storage',now(),now())", [self::D1]);
            $place = ['entity_type' => 'storage_address', 'entity_id' => 'oadlo000000000000001'];
            $product = self::data($this->service->saveProduct(self::json(['name' => 'Standard', 'template' => 'standard', 'shipping_cents' => 0, 'active' => true, 'prices' => [['quantity' => 1, 'price_cents' => 100]]]), $this->users['druck']))['id'];
            $fill = fn () => self::data($this->shop->addToCart(self::D1, self::json(['items' => [$place + ['copies' => 1, 'product_id' => $product]]]), $this->users['mw']));
            $print = function () use ($place): void {
                $this->conn->executeStatement("INSERT INTO print_task_item (id,department_id,entity_type,entity_id,label,public_url,status,created_at) VALUES ('pptlo',?,?,?,'Hauptlager','https://qr.example.org/x','pending',now()) ON CONFLICT (id) DO UPDATE SET status = 'pending'", [self::D1, ...array_values($place)]);
                $this->em->clear();
                self::data($this->print->markPrinted('pptlo'));
            };

            // Zuerst bestellt, dann gedruckt: «Bestellt» bleibt; nach einem Storno gilt das selbst gedruckte.
            $fill();
            $order = self::data($this->checkout('Bern', 100), 201);
            $print();
            self::assertSame(['ordered'], $this->origins());
            self::data($this->shop->cancel(self::D1, $order['id'], $this->users['mw']));
            self::assertSame(['self'], $this->origins());

            // Nur im Warenkorb: Der Druck zählt, der Warenkorb bleibt.
            $this->setOrigin('none');
            self::assertCount(1, $fill()['items']);
            $print();
            self::assertSame(['self'], $this->origins());
            self::data($this->checkout('Bern', 100), 201);
            self::assertSame(['ordered'], $this->origins());
            self::assertSame(1, (int) $this->conn->fetchOne('SELECT COUNT(DISTINCT public_code) FROM label_item'));

            // Wer ein geliefertes Etikett selbst neu druckt, klebt das selbst gedruckte auf.
            $this->setOrigin('delivered');
            $print();
            self::assertSame(['self'], $this->origins());
        });
    }

    /** Stand direkt im Register setzen; null = Bestand vor dieser Angabe. */
    private function setOrigin(?string $origin): void
    {
        $this->conn->executeStatement('UPDATE public_code SET label_origin = ? WHERE department_id = ?', [$origin, self::D1]);
        $this->em->clear();
    }

    /** @return list<string|null> */
    private function origins(): array
    {
        return $this->conn->fetchFirstColumn('SELECT DISTINCT label_origin FROM public_code WHERE department_id = ?', [self::D1]);
    }

    public function testOrderRunsFromShopToFreeLabels(): void
    {
        $this->withShop(function (): void {
            $id = self::data($this->order(), 201)['id'];
            self::assertSame(1, self::data($this->service->count($this->users['druck']))['count']);

            // Ein späterer Preis ändert die Bestellung nicht.
            $this->service->saveProduct(self::json(['name' => 'Neu', 'size' => '76x25', 'shipping_cents' => 0, 'active' => true, 'prices' => [['quantity' => 3, 'price_cents' => 9900]]]), $this->users['druck'], $this->product);

            self::assertSame(['codes' => [], 'total' => 0, 'counts' => ['free' => 0, 'assigned' => 0, 'blocked' => 0], 'assignable' => false], self::data($this->shop->codes(self::D1, $id, new Request(), $this->users['mw'])), 'Vor dem Annehmen gibt es keine Codes');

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

            // Der Fehldruck zeigt seinen Ersatz; zugeordnetes Material sieht nur das Department.
            $this->conn->executeStatement("INSERT INTO material_item (id,department_id,name,material_type,tracking_type,is_container,is_rentable,rental_external_allowed,rental_requires_approval,is_js_material,is_consumable,is_food,onboarding_sandbox,created_at,updated_at) VALUES ('mitlo000000000000001',?,'Beil','physical','bulk',false,false,false,false,false,false,false,false,now(),now())", [self::D1]);
            $this->conn->executeStatement("INSERT INTO material_batch (id,material_item_id,qty,is_initial,batch_type,status,label,is_container,acquired_on,created_at,currency) VALUES ('mbalo000000000000001','mitlo000000000000001',1,true,'initial','active','Neu',false,now(),now(),'CHF')");
            $this->blocks->assignToBatch($codes[1], $this->em->find(MaterialBatch::class, 'mbalo000000000000001'), $this->users['mw']);
            $list = fn (string $q = ''): array => self::data($this->shop->codes(self::D1, $id, new Request(['q' => $q]), $this->users['mw']));
            self::assertSame([4, ['free' => 2, 'assigned' => 1, 'blocked' => 1], true], [$list()['total'], $list()['counts'], $list()['assignable']]);
            // Die Menge ist die heutige, nicht die beim Zuordnen.
            $this->conn->executeStatement("UPDATE material_batch SET qty = 4 WHERE id = 'mbalo000000000000001'");
            [$misprint] = $list(strtolower($codes[0]))['codes'];
            self::assertSame('blocked', $misprint['status']);
            self::assertSame('free', $list($misprint['replaced_by'])['codes'][0]['status']);
            self::assertSame([['code' => substr($codes[1], 0, 9) . '-' . substr($codes[1], 9), 'status' => 'assigned', 'replaced_by' => null, 'copies' => 1, 'title' => 'Beil', 'detail' => 'Neu', 'material_id' => 'mitlo000000000000001', 'qty' => 4, 'pack_unit' => null, 'place' => null]], $list('beil')['codes']);
            self::assertSame([], self::data($this->service->codes($id, new Request(['q' => 'beil']), $this->users['druck']))['codes']);
            self::assertSame([null, null, null, null, null], array_values(array_intersect_key(self::data($this->service->codes($id, new Request(['q' => $codes[1]]), $this->users['druck']))['codes'][0], ['title' => 1, 'detail' => 1, 'material_id' => 1, 'qty' => 1, 'place' => 1])));
            // Klebt später ein anderes Etikett, zeigt der alte Code nur noch den neuen.
            $this->blocks->assignToBatch($codes[2], $this->em->find(MaterialBatch::class, 'mbalo000000000000001'), $this->users['mw'], true);
            self::assertSame(['blocked', substr($codes[2], 0, 9) . '-' . substr($codes[2], 9), null, null], array_values(array_intersect_key($list($codes[1])['codes'][0], ['status' => 1, 'replaced_by' => 1, 'material_id' => 1, 'qty' => 1])));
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

    /** Vorgedruckte und beschriftete Etiketten zusammen: je Druckweg eine Bestellung, der Versand einmal; storniert wandert er weiter. */
    public function testOneCheckoutPaysShippingOnce(): void
    {
        $this->withShop(function (): void {
            $this->conn->executeStatement("INSERT INTO address (id,department_id,name,type,created_at,updated_at) VALUES ('oadlo000000000000001',?,'Hauptlager','storage',now(),now())", [self::D1]);
            $named = self::data($this->service->saveProduct(self::json(['name' => 'Standard', 'template' => 'standard', 'shipping_cents' => 900, 'active' => true, 'prices' => [['quantity' => 1, 'price_cents' => 100]]]), $this->users['druck']))['id'];
            self::data($this->shop->addToCart(self::D1, self::json(['items' => [['entity_type' => 'storage_address', 'entity_id' => 'oadlo000000000000001', 'product_id' => $named, 'copies' => 2]]]), $this->users['mw']));
            $put = fn (int $quantity, int $copies = 1): array => self::data($this->cart->put(self::D1, self::json(['items' => [['kind' => 'label', 'ref_id' => $this->product, 'quantity' => $quantity, 'copies' => $copies]]]), $this->users['mw']))['labels'];
            $put(3);
            self::assertCount(1, $put(5)['blanks'], 'Dieselbe Wahl ändert nur die Anzahl');
            $cart = $put(3, 3);
            self::assertEqualsCanonicalizing([1000, 600], array_column($cart['blanks'], 'price_cents'));
            self::assertSame([1800, 900], [$cart['price_cents'], $cart['shipping_cents']]);

            // Doppelter Klick: dieselben Bestellungen, eine Meldung.
            $request = self::json(['key' => Uuid::v4()->toRfc4122(), 'contact' => ['address' => 'Bern'], 'expected' => ['labels' => 2700]]);
            $first = self::data($this->cart->checkout(self::D1, $request, $this->users['mw']));
            self::assertSame([[], []], [$first['labels']['blanks'], $first['labels']['items']]);
            self::assertEqualsCanonicalizing($first['results'][0]['numbers'], self::data($this->cart->checkout(self::D1, $request, $this->users['mw']))['results'][0]['numbers']);
            self::assertSame(2, (int) $this->conn->fetchOne("SELECT COUNT(*) FROM log_system_mail WHERE kind = 'label_order.notification'"));

            $orders = fn (): array => array_column(self::data($this->shop->show(self::D1, $this->users['mw']))['orders'], 'shipping_cents', 'id');
            self::assertCount(3, $orders());
            self::assertSame(900, array_sum($orders()));
            $carrier = (string) array_search(900, $orders(), true);
            self::data($this->shop->cancel(self::D1, $carrier, $this->users['mw']));
            self::assertSame([0, 900], [$orders()[$carrier], array_sum($orders())]);

            // Eingestelltes Angebot: bleibt sichtbar, zählt nicht zum Total.
            $put(3);
            $this->conn->executeStatement('UPDATE label_product SET active = false WHERE id = ?', [$this->product]);
            $this->em->clear();
            $cart = self::data($this->cart->show(self::D1, $this->users['mw']))['labels'];
            self::assertSame([null, 0], [$cart['blanks'][0]['price_cents'], $cart['price_cents']]);
        });
    }

    /** Ausgeschaltet: keine neuen Bestellungen; Offenes läuft weiter, der Warenkorb bleibt liegen. Umschalten darf nur der Superadmin. */
    public function testServiceCanBeSwitchedOff(): void
    {
        $this->withShop(function (): void {
            $open = self::data($this->order(), 201)['id'];
            self::data($this->cart->put(self::D1, self::json(['items' => [['kind' => 'label', 'ref_id' => $this->product, 'quantity' => 3, 'copies' => 1]]]), $this->users['mw']));
            $switch = fn (bool $on, string $user): Response => $this->service->settings(self::json(['enabled' => $on, 'note' => 'Bis Montag']), $this->users[$user]);
            self::data($switch(false, 'druck'), 403);
            self::data($switch(false, 'mw'), 403);
            $this->conn->executeStatement("INSERT INTO profile (id,email,first_name,last_name,roles,created_at,updated_at) VALUES ('oprloadmin','lo-admin@example.org','T','T','[\"ROLE_SUPERADMIN\"]',now(),now())");
            $this->conn->executeStatement("INSERT INTO \"user\" (id,profile_id,state,password,email_verified,created_at,updated_at) VALUES ('ousloadmin','oprloadmin','active','pw',true,now(),now())");
            $this->users['admin'] = $this->em->find(User::class, 'ousloadmin');
            try {
                $state = self::data($switch(false, 'admin'));
                self::assertSame([false, 'Bis Montag', 1, 1], [$state['enabled'], $state['note'], $state['open_orders'], $state['cart_items']]);
                $shop = self::data($this->shop->show(self::D1, $this->users['mw']));
                self::assertSame([false, [], false, 1], [$shop['enabled'], $shop['products'], $shop['named'], \count($shop['orders'])]);
                $cart = self::data($this->cart->show(self::D1, $this->users['mw']))['labels'];
                self::assertSame([false, 1], [$cart['enabled'], \count($cart['blanks'])]);
                self::data($this->cart->put(self::D1, self::json(['items' => [['kind' => 'label', 'ref_id' => $this->product, 'quantity' => 5, 'copies' => 1]]]), $this->users['mw']), 409);
                self::data($this->checkout('Bern', 1300), 409);

                self::data($this->service->accept(self::ids([$open]), $this->users['druck']));
                self::assertSame(200, $this->service->print(self::ids([$open]), $this->users['druck'])->getStatusCode());
                self::data($this->service->printed(self::ids([$open]), $this->users['druck']));
                self::data($this->service->ship(self::ids([$open]), $this->users['druck']));
                self::data($this->shop->received(self::D1, $open, $this->users['mw']));
            } finally {
                $this->orders->setEnabled(true, '', $this->users['mw']);
            }
            self::data($this->checkout('Bern', 1300), 201);
            self::assertEqualsCanonicalizing(['ousloadmin', 'ouslomw'], $this->conn->fetchFirstColumn("SELECT actor_user_id FROM log_dep_material WHERE action = 'label_service.changed'"));
        });
    }

    /** «Nur zugewiesene Aufträge»: sieht, druckt und versendet nur Eigenes, ohne Preise; das Department erfährt keinen Namen. */
    public function testAssignedPrinterSeesOnlyOwnOrders(): void
    {
        $this->withShop(function (): void {
            foreach (['printer' => LabelOrderService::PRINTER_ROLE, 'other' => LabelOrderService::PRINTER_ROLE] as $key => $role) {
                $this->conn->executeStatement("INSERT INTO profile (id,email,first_name,last_name,roles,created_at,updated_at) VALUES (?,?,'Paula',?,?,now(),now())", ['oprlo' . $key, "lo-$key@example.org", $key, json_encode([$role])]);
                $this->conn->executeStatement("INSERT INTO \"user\" (id,profile_id,state,password,email_verified,created_at,updated_at) VALUES (?,?,'active','pw',true,now(),now())", ['ouslo' . $key, 'oprlo' . $key]);
                $this->conn->executeStatement("INSERT INTO membership (user_id,department_id,role,is_primary) VALUES (?,?,'dep-mw',true)", ['ouslo' . $key, self::D2]);
                $this->users[$key] = $this->em->find(User::class, 'ouslo' . $key);
            }
            [$mine, $foreign] = [self::data($this->order(), 201)['id'], self::data($this->order(), 201)['id']];
            // Katalogpreis zum Zeitpunkt der Bestellung (Entscheid PO, 2026-12-30): Neue Preise ändern keine bestehende Bestellung, der Preis im Body einer Aktion zählt nicht.
            $price = $this->conn->fetchOne('SELECT price_cents FROM label_order WHERE id = ?', [$mine]);
            self::data($this->service->saveProduct(self::json(['name' => 'Teurer', 'size' => '50x25', 'prices' => [['quantity' => 3, 'price_cents' => 99900]], 'shipping_cents' => 5000, 'active' => true]), $this->users['druck'], $this->product));
            $assign = fn (array $ids, ?string $to, string $by = 'druck'): Response => $this->service->assign(self::ids($ids, ['user_id' => $to]), $this->users[$by]);
            self::data($assign([$mine], 'ousloprinter'), 409);
            self::data($this->service->accept(self::ids([$mine, $foreign], ['price_cents' => 1]), $this->users['druck']));
            self::data($assign([$mine], 'ouslomw'), 400);
            self::data($assign([$mine], 'ousloprinter', 'printer'), 403);
            $mails = (int) $this->conn->fetchOne('SELECT COUNT(*) FROM log_system_mail');
            self::data($assign([$mine], 'ousloprinter'));
            self::data($assign([$mine], 'ousloprinter'));
            self::assertSame($mails + 1, (int) $this->conn->fetchOne('SELECT COUNT(*) FROM log_system_mail'), 'Ein zweiter Klick meldet nichts');
            self::assertSame([self::D2], $this->conn->fetchFirstColumn("SELECT department_id FROM inbox_message WHERE recipient_user_id = 'ousloprinter'"));

            $view = self::data($this->service->overview(Request::create('/?tab=print'), $this->users['printer']));
            self::assertSame([$mine], array_column($view['groups'][0]['orders'], 'id'));
            self::assertSame([0, 1, [], [], null], [$view['counts']['new'], $view['counts']['print'], $view['products'], $view['people'], $view['service']]);
            self::assertSame([], array_intersect(['price_cents', 'shipping_cents', 'paid_at', 'assigned_to'], array_keys($view['groups'][0]['orders'][0])));
            self::assertSame(['count' => 1], self::data($this->service->count($this->users['printer'])));
            self::assertSame(['count' => 0], self::data($this->service->count($this->users['other'])));

            // Fremde Aufträge gibt es für diese Person nicht, auch nicht zusammen mit eigenen.
            foreach ([[$foreign], [$mine, $foreign]] as $ids) {
                self::data($this->service->print(self::ids($ids), $this->users['printer']), 404);
                self::data($this->service->printed(self::ids($ids), $this->users['printer']), 404);
                self::data($this->service->ship(self::ids($ids), $this->users['printer']), 404);
                self::data($this->service->labels(self::ids($ids), $this->users['printer']), 404);
            }
            self::data($this->service->codes($foreign, new Request(), $this->users['printer']), 404);
            self::data($this->service->misprint($foreign, self::json(['code' => 'x']), $this->users['printer']), 404);
            self::data($this->service->accept(self::ids([$mine]), $this->users['printer']), 403);
            self::data($this->service->cancel($mine, $this->users['printer']), 403);
            self::data($this->service->paid($mine, self::json(['paid' => true]), $this->users['printer']), 403);
            self::data($this->service->saveProduct(self::json([]), $this->users['printer']), 403);
            self::data($this->service->settings(self::json(['enabled' => false]), $this->users['printer']), 403);

            $filter = fn (string $assigned): array => array_column(self::data($this->service->overview(Request::create('/?tab=print&assigned=' . $assigned), $this->users['druck']))['groups'][0]['orders'] ?? [], 'id');
            self::assertSame([[], [$foreign]], [$filter('me'), $filter('none')]);

            self::assertSame(200, $this->service->print(self::ids([$mine]), $this->users['printer'])->getStatusCode());
            self::data($this->service->printed(self::ids([$mine], ['price_cents' => 1]), $this->users['printer']));
            self::assertSame($price, $this->conn->fetchOne('SELECT price_cents FROM label_order WHERE id = ?', [$mine]));
            self::assertArrayNotHasKey('price_cents', self::data($this->service->ship(self::ids([$mine]), $this->users['printer']))['orders'][0]);
            $shop = array_column(self::data($this->shop->show(self::D1, $this->users['mw']))['orders'], null, 'id')[$mine];
            self::assertNotNull($shop['assigned_at']);
            self::assertArrayNotHasKey('assigned_to', $shop);

            // Entzogene Freigabe: Offenes geht zurück, Erledigtes bleibt stehen.
            self::data($assign([$foreign], 'ousloprinter'));
            $this->orders->releaseAssignments('ousloprinter');
            $this->em->flush();
            self::assertSame([$foreign => null, $mine => 'ousloprinter'], array_replace([$foreign => null, $mine => null], $this->conn->fetchAllKeyValue('SELECT id, assigned_user_id FROM label_order')));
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
                self::data($this->service->codes($id, new Request(), $this->users[$user]), 403);
                self::data($this->service->accept(self::ids([$id]), $this->users[$user]), 403);
                self::data($this->service->saveProduct(self::json([]), $this->users[$user]), 403);
            }
            // Shop: nur mw und dc des eigenen Departments; die Freigabe öffnet kein Department.
            foreach (['fremd', 'l1', 'druck'] as $user) {
                self::data($this->shop->show(self::D1, $this->users[$user]), 403);
                self::data($this->order(user: $user), 403);
                self::data($this->checkout('Bern', 1300, $user), 403);
                self::data($this->shop->cancel(self::D1, $id, $this->users[$user]), 403);
                self::data($this->shop->codes(self::D1, $id, new Request(), $this->users[$user]), 403);
            }
            // Fremde Bestellung über das eigene Department: nicht auffindbar.
            self::data($this->shop->cancel(self::D2, $id, $this->users['fremd']), 404);
            self::data($this->shop->codes(self::D2, $id, new Request(), $this->users['fremd']), 404);
            self::assertSame([], self::data($this->shop->show(self::D2, $this->users['fremd']))['orders']);

            // Die Freigabe sieht nur, was sie zum Drucken und Versenden braucht.
            self::assertSame(
                ['id', 'number', 'product_name', 'size', 'quantity', 'copies', 'codes', 'named', 'price_cents', 'shipping_cents', 'address', 'status', 'created_at', 'accepted_at', 'assigned_at', 'printed_at', 'shipped_at', 'received_at', 'paid_at', 'cancelled_at', 'free', 'unprinted', 'assigned_to'],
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
