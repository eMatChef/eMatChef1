<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Controller\MaterialMovementController;
use App\Entity\Activity;
use App\Entity\User;
use App\Entity\WorkshopTicket;
use App\Service\Activity\ActivityReturnStockService;
use App\Service\Workshop\WorkshopTicketCompletionService;
use App\Tests\Wiring\FreshKernel;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

/**
 * Verkauf, Entsorgung, Verbrauch und Verlust (knowledge/02_core/07_Material-Bestand-und-Chargen.md).
 * Läuft nur mit EMATCHEF_TEST_DB_URL, endet mit Rollback.
 */
final class MaterialRemovalIntegrationTest extends TestCase
{
    private const DEP = 'odpremtest0000000000';

    public function testSaleAndActivityRemovals(): void
    {
        FreshKernel::run(function ($kernel): void {
            /** @var EntityManagerInterface $em */
            $em = $kernel->getContainer()->get('doctrine')->getManager();
            $conn = $em->getConnection();
            $conn->setNestTransactionsWithSavepoints(true);
            $conn->beginTransaction();
            try {
                $conn->executeStatement("INSERT INTO organisation (id,name,created_at,updated_at) VALUES ('orgremtest0000000000','Org',now(),now())");
                $conn->executeStatement("INSERT INTO department (id,organisation_id,name,created_at,updated_at,demo_mode,is_grossanlass) VALUES (?,'orgremtest0000000000','Abt',now(),now(),false,false)", [self::DEP]);
                foreach (['mw', 'dc'] as $role) {
                    $conn->executeStatement("INSERT INTO profile (id,email,first_name,last_name,roles,created_at,updated_at) VALUES (?,?,'T','T','[\"ROLE_USER\"]',now(),now())", ["oprrem$role", "rem$role@example.org"]);
                    $conn->executeStatement("INSERT INTO \"user\" (id,profile_id,state,password,email_verified,created_at,updated_at) VALUES (?,?,'active','pw',true,now(),now())", ["ousrem$role", "oprrem$role"]);
                    $conn->executeStatement('INSERT INTO membership (user_id,department_id,role,is_primary) VALUES (?,?,?,false)', ["ousrem$role", self::DEP, "dep-$role"]);
                }
                $conn->executeStatement("INSERT INTO address (id,department_id,type,name,created_at,updated_at) VALUES ('adrremtest',?,'other','Pfadi Muster',now(),now())", [self::DEP]);
                $conn->executeStatement("INSERT INTO material_item (id,department_id,name,created_at,updated_at) VALUES ('mitremtest',?,'Seil',now(),now())", [self::DEP]);
                foreach ([['old', '2025-01-01', 12, '2.00', 'self'], ['new', '2026-01-01', 16, '3.00', 'self'], ['loan', '2026-02-01', 5, '1.00', 'external']] as [$id, $date, $qty, $value, $owner]) {
                    $conn->executeStatement("INSERT INTO material_batch (id,material_item_id,acquired_on,qty,unit_value,owner_kind,owner_address_id,created_at) VALUES (?,'mitremtest',?,?,?,?,?,now())", ["mbarem$id", $date, $qty, $value, $owner, $owner === 'external' ? 'adrremtest' : null]);
                }
                $conn->executeStatement("INSERT INTO activity (id,department_id,name,created_at,updated_at) VALUES ('actremtest',?,'Pfila',now(),now())", [self::DEP]);

                $services = $kernel->getContainer();
                $as = static function (string $role) use ($em, $services): MaterialMovementController {
                    $user = $em->find(User::class, "ousrem$role");
                    self::assertInstanceOf(User::class, $user);
                    $tokens = new TokenStorage();
                    $tokens->setToken(new UsernamePasswordToken($user, 'main', $user->getRoles()));
                    $container = new Container();
                    $container->set('security.token_storage', $tokens);
                    $controller = $services->get(MaterialMovementController::class);
                    $controller->setContainer($container);

                    return $controller;
                };
                $book = static fn (array $data, string $role = 'mw'): JsonResponse => $as($role)->create('mitremtest', new Request(content: json_encode($data, JSON_THROW_ON_ERROR)));
                $part = static fn (string $id, int $qty): array => ['batch_id' => "mbarem$id", 'qty' => $qty];
                $stock = static fn (): int => (int) $conn->fetchOne("SELECT SUM(qty) FROM material_batch WHERE material_item_id = 'mitremtest'");
                $sale = ['kind' => 'sold', 'parts' => [$part('old', 12), $part('new', 7)], 'sale_price' => '4', 'buyer_address_id' => 'adrremtest'];

                self::assertSame(403, $book($sale, 'dc')->getStatusCode());
                self::assertSame(400, $book(['buyer_address_id' => null] + $sale)->getStatusCode());
                self::assertSame(400, $book(['kind' => 'received'] + $sale)->getStatusCode());
                self::assertSame(400, $book(['parts' => [$part('loan', 1)]] + $sale)->getStatusCode());
                self::assertSame(400, $book(['parts' => [$part('old', -1)]] + $sale)->getStatusCode());
                // Zweite Charge reicht nicht: auch die erste ist nicht gebucht
                self::assertSame(409, $book(['parts' => [$part('old', 12), $part('new', 17)]] + $sale)->getStatusCode());
                self::assertSame(33, $stock());

                $response = $book($sale);
                self::assertSame(201, $response->getStatusCode(), (string) $response->getContent());
                self::assertSame(14, $stock());
                $list = json_decode((string) $as('dc')->list('mitremtest', new Request())->getContent(), true);
                self::assertSame(['qty' => 19, 'cost' => '45.00', 'revenue' => '76.00', 'difference' => '31.00'], $list['sales']);
                self::assertSame(['4.00', 'Pfadi Muster'], [$list['items'][0]['sale_price'], $list['items'][0]['buyer_name']]);
                foreach ($list['items'] as $item) {
                    self::assertSame(201, $as('mw')->reverse('mitremtest', $item['id'], new Request(content: '{"reason":"Irrtum"}'))->getStatusCode());
                }
                $list = json_decode((string) $as('mw')->list('mitremtest', new Request())->getContent(), true);
                self::assertNull($list['sales']);
                self::assertSame(33, $stock());

                // Aktivität: 3 verbraucht, 2 + 4 + 1 verloren; das zweite Ticket ist vor dem Abschluss schon abgeschrieben
                $reports = ['use' => ['consumption', 3], 'open' => ['loss', 2], 'done' => ['loss', 4], 'back' => ['loss', 1], 'defect' => ['damage', 9]];
                foreach ($reports as $id => [$type, $qty]) {
                    $conn->executeStatement("INSERT INTO activity_issue_report (id,activity_id,material_item_id,type,quantity) VALUES (?,'actremtest','mitremtest',?,?)", ["airrem$id", $type, $qty]);
                    if ($type === 'loss') {
                        $conn->executeStatement("INSERT INTO workshop_ticket (id,department_id,material_item_id,issue_report_id,activity_id,title,type) VALUES (?,?,'mitremtest',?,'actremtest','Verlust','writeoff')", ["wtkrem$id", self::DEP, "airrem$id"]);
                    }
                }
                $tickets = $services->get(WorkshopTicketCompletionService::class);
                $close = static function (string $id, string $action, int $qty) use ($em, $tickets): void {
                    $ticket = $em->find(WorkshopTicket::class, "wtkrem$id");
                    self::assertInstanceOf(WorkshopTicket::class, $ticket);
                    $ticket->setStatus(WorkshopTicket::STATUS_COMPLETED);
                    $tickets->applyCompletion($ticket, $action, ['writeoff_qty' => $qty], new \DateTime(), null);
                    $em->flush();
                };
                $close('done', 'writeoff', 4);
                self::assertSame(29, $stock());

                $activity = $em->find(Activity::class, 'actremtest');
                self::assertInstanceOf(Activity::class, $activity);
                $service = $services->get(ActivityReturnStockService::class);
                self::assertCount(3, $service->bookCompletion($activity, null));
                $em->flush();
                self::assertSame(23, $stock());
                self::assertSame('6', (string) $conn->fetchOne("SELECT -SUM(qty) FROM material_movement WHERE ref_type = 'activity' AND ref_id = 'actremtest'"));
                self::assertStringContainsString('actremtest', (string) $conn->fetchOne("SELECT related::text FROM log_dep_material WHERE subject_id = 'mitremtest' AND note = 'Aktivität «Pfila»' LIMIT 1"));

                $close('open', 'writeoff', 2);
                self::assertSame(23, $stock(), 'Der Verlust darf nicht doppelt abgezogen werden');
                $close('back', 'ok', 1);
                self::assertSame(24, $stock(), 'Gefundenes kommt zurück in den Bestand');

                // Mehr gemeldet als vorhanden: Abschluss geht trotzdem, der Rest wird ausgewiesen
                $conn->executeStatement("INSERT INTO activity (id,department_id,name,created_at,updated_at) VALUES ('actremtestb',?,'Sola',now(),now())", [self::DEP]);
                $conn->executeStatement("INSERT INTO activity_issue_report (id,activity_id,material_item_id,type,quantity) VALUES ('airremmuch','actremtestb','mitremtest','consumption',30)");
                $activity = $em->find(Activity::class, 'actremtestb');
                self::assertInstanceOf(Activity::class, $activity);
                $result = $service->bookCompletion($activity, null);
                $em->flush();
                self::assertSame([30, 24, 0], [$result[0]['reported'], $result[0]['booked'], $stock()]);
            } finally {
                $conn->rollBack();
            }
        }, GrossanlassStaffingIntegrationTest::url(), [MaterialMovementController::class, ActivityReturnStockService::class, WorkshopTicketCompletionService::class]);
    }
}
