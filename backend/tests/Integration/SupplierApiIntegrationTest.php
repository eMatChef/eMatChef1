<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Controller\Public\PublicSupplierApiController;
use App\Entity\Department;
use App\Entity\MaterialItem;
use App\Entity\SupplierCompany;
use App\Entity\User;
use App\Entity\WorkshopTicket;
use App\Service\Supplier\SupplierApiKeyService;
use App\Service\Workshop\RepairOrderService;
use App\Tests\Wiring\FreshKernel;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * Firmen-API (docs/supplier/firmen-api.md): Schlüssel gehasht, auf die eigene Firma beschränkt und widerrufbar; Auftrag vom Abholen
 * bis zum Versand, Preise einer Vorlage. Läuft nur mit EMATCHEF_TEST_DB_URL, endet mit Rollback.
 */
final class SupplierApiIntegrationTest extends TestCase
{
    public function testKeyIsHashedScopedToTheCompanyAndRevocable(): void
    {
        $this->withDb(function (object $c): void {
            $orderId = $c->order($c->company);
            $foreignOrderId = $c->order($c->other);
            self::assertSame(hash('sha256', $c->key), $c->conn->fetchOne('SELECT key_hash FROM supplier_api_key WHERE id = ?', [$c->keyId]));

            self::assertSame(401, $c->api->orders(new Request())->getStatusCode());
            self::assertSame(401, $c->api->orders($c->request('falsch'))->getStatusCode());
            self::assertSame([$orderId], array_column($c->json($c->api->orders($c->request($c->key)))['repair_orders'], 'id'));
            self::assertSame(404, $c->api->order($c->request($c->key), $foreignOrderId)->getStatusCode());
            $foreignTicket = (string) $c->conn->fetchOne('SELECT id FROM workshop_ticket WHERE repair_order_id = ?', [$foreignOrderId]);
            self::assertSame(404, $c->api->ticket($c->request($c->key), $foreignTicket)->getStatusCode());
            self::assertSame(404, $c->api->transitionTicket($c->request($c->key, ['status' => 'in_progress']), $foreignTicket)->getStatusCode());

            $c->company->setStatus(SupplierCompany::STATUS_SUSPENDED);
            self::assertSame(401, $c->api->orders($c->request($c->key))->getStatusCode());
            $c->company->setStatus(SupplierCompany::STATUS_ACTIVE);
            try {
                $c->keys->revoke((string) $c->other->getId(), $c->keyId);
                self::fail('Schlüssel einer anderen Firma darf nicht widerrufbar sein');
            } catch (\OutOfBoundsException) {
            }
            $c->keys->revoke((string) $c->company->getId(), $c->keyId);
            self::assertSame(401, $c->api->orders($c->request($c->key))->getStatusCode());
        });
    }

    public function testOrderFromPickupToShipping(): void
    {
        $this->withDb(function (object $c): void {
            $orderId = $c->order($c->company);
            $step = static fn (string $status, array $more = []): JsonResponse => $c->api->transitionOrder($c->request($c->key, ['status' => $status] + $more), $orderId);

            self::assertSame(200, $step('received')->getStatusCode());
            self::assertSame(422, $step('shipped', ['final_amount' => 90])->getStatusCode());
            self::assertSame(200, $step('in_progress')->getStatusCode());
            self::assertSame(400, $c->api->updateOrder($c->request($c->key, ['estimated_total' => 'viel']), $orderId)->getStatusCode());
            self::assertSame('quote_needed', $c->json($c->api->updateOrder($c->request($c->key, ['estimated_total' => 150]), $orderId))['repair_order']['status']);
            self::assertSame('in_progress', $c->json($c->api->updateOrder($c->request($c->key, ['estimated_total' => 95]), $orderId))['repair_order']['status']);

            $ticketId = $c->json($c->api->order($c->request($c->key), $orderId))['repair_order']['tickets'][0]['id'];
            $ticket = static fn (array $body): JsonResponse => $c->api->transitionTicket($c->request($c->key, $body), $ticketId);
            self::assertSame(400, $ticket(['status' => 'completed', 'actual_cost' => 'abc'])->getStatusCode());
            $ticket(['status' => 'in_progress']);
            $done = $ticket(['status' => 'completed', 'actual_cost' => 90, 'resolution_notes' => 'Riss geflickt']);
            self::assertSame(200, $done->getStatusCode(), (string) $done->getContent());

            $shipped = $c->json($step('shipped', ['final_amount' => 90]))['repair_order'];
            self::assertSame(['shipped', '90.00'], [$shipped['status'], $shipped['final_amount']]);
        });
    }

    public function testTemplatesAndPrices(): void
    {
        $this->withDb(function (object $c): void {
            $created = $c->json($c->api->createTemplate($c->request($c->key, [
                'name' => 'Hajk 6', 'structure_json' => ['sections' => [['key' => 'dach', 'label' => 'Dach', 'items' => [['key' => 'riss', 'label' => 'Riss']]]]],
            ])))['repair_template'];
            $patch = static fn (array $body): JsonResponse => $c->api->updateTemplate($c->request($c->key, $body), $created['template_key']);

            $row = $c->json($patch(['prices_json' => ['riss' => ['unit_price_chf' => '18.50', 'is_active' => true]], 'flat_rate_chf' => '99,50']))['repair_template'];
            self::assertSame(['18.50', '99.50'], [$row['prices_json']['riss']['unit_price_chf'], $row['flat_rate_chf']]);
            self::assertSame(400, $patch(['prices_json' => ['riss' => ['unit_price_chf' => 'gratis']]])->getStatusCode());
            self::assertSame(400, $patch(['services_json' => ['services' => [['label' => 'ohne Schlüssel']]]])->getStatusCode());
            self::assertSame(400, $patch(['flat_rate_chf' => -1])->getStatusCode());
            self::assertSame(404, $c->api->updateTemplate($c->request($c->key, []), 'unbekannt')->getStatusCode());
        });
    }

    private function withDb(callable $fn): void
    {
        FreshKernel::run(static function ($kernel) use ($fn): void {
            $services = $kernel->getContainer();
            /** @var EntityManagerInterface $em */
            $em = $services->get('doctrine')->getManager();
            $conn = $em->getConnection();
            $conn->beginTransaction();
            try {
                $conn->executeStatement("INSERT INTO organisation (id,name,created_at,updated_at) VALUES ('orgapitest000000000a','Org',now(),now())");
                $conn->executeStatement("INSERT INTO department (id,organisation_id,name,created_at,updated_at,demo_mode,is_grossanlass) VALUES ('odpapitest000000000a','orgapitest000000000a','Dept',now(),now(),false,false)");
                $conn->executeStatement("INSERT INTO profile (id,email,first_name,last_name,roles,created_at,updated_at) VALUES ('oprapitest000000000a','api@example.org','Api','Test','[\"ROLE_USER\"]',now(),now())");
                $conn->executeStatement("INSERT INTO \"user\" (id,profile_id,state,password,email_verified,created_at,updated_at) VALUES ('ousapitest000000000a','oprapitest000000000a','active','pw',true,now(),now())");
                $c = new class($em, $conn, $services->get(RepairOrderService::class)) {
                    public SupplierCompany $company;
                    public SupplierCompany $other;
                    public SupplierApiKeyService $keys;
                    public PublicSupplierApiController $api;
                    public string $key;
                    public string $keyId;

                    public function __construct(private EntityManagerInterface $em, public Connection $conn, private RepairOrderService $orders)
                    {
                    }

                    public function newCompany(string $name): SupplierCompany
                    {
                        $company = (new SupplierCompany())->setName($name)->setStatus(SupplierCompany::STATUS_ACTIVE)->setCapabilities([SupplierCompany::CAPABILITY_REPAIRS]);
                        $this->em->persist($company);
                        $this->em->flush();

                        return $company;
                    }

                    /** Erteilter Auftrag mit einem Ticket, Kostendach CHF 100 */
                    public function order(SupplierCompany $company): string
                    {
                        $department = $this->em->find(Department::class, 'odpapitest000000000a');
                        $user = $this->em->find(User::class, 'ousapitest000000000a');
                        $material = (new MaterialItem())->setDepartment($department)->setName('Zelt');
                        $this->em->persist($material);
                        $ticket = (new WorkshopTicket())->setDepartment($department)->setMaterialItem($material)->setTitle('Riss')->setType(WorkshopTicket::TYPE_REPAIR)
                            ->setStrategy(WorkshopTicket::STRATEGY_EXTERNAL_REPAIR)->setPhase(WorkshopTicket::PHASE_PLANNING);
                        $this->em->persist($ticket);
                        $this->em->flush();
                        $order = $this->orders->create($department, $user, ['supplier_company_id' => $company->getId(), 'ticket_ids' => [$ticket->getId()], 'cost_cap' => 100]);

                        return (string) $this->orders->departmentTransition($order, 'submitted', $user)->getId();
                    }

                    /** @param array<string, mixed>|null $body */
                    public function request(string $key, ?array $body = null): Request
                    {
                        $request = new Request(content: $body === null ? null : json_encode($body, JSON_THROW_ON_ERROR));
                        $request->headers->set('X-Api-Key', $key);

                        return $request;
                    }

                    /** @return array<string, mixed> */
                    public function json(JsonResponse $response): array
                    {
                        TestCase::assertLessThan(300, $response->getStatusCode(), (string) $response->getContent());

                        return json_decode((string) $response->getContent(), true, 512, JSON_THROW_ON_ERROR);
                    }
                };
                $c->company = $c->newCompany('Zeltflick');
                $c->other = $c->newCompany('Andere Firma');
                $c->keys = $services->get(SupplierApiKeyService::class);
                $c->api = $services->get(PublicSupplierApiController::class);
                $made = $c->keys->create($c->company, $em->find(User::class, 'ousapitest000000000a'), 'Eigenes Tool');
                $c->key = $made['key'];
                $c->keyId = (string) $made['id'];
                $fn($c);
            } finally {
                $conn->rollBack();
            }
        }, GrossanlassStaffingIntegrationTest::url(), [RepairOrderService::class, SupplierApiKeyService::class, PublicSupplierApiController::class]);
    }
}
