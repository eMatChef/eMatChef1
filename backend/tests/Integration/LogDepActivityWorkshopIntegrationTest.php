<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Controller\LogController;
use App\Entity\Activity;
use App\Entity\MaterialBatch;
use App\Entity\MaterialItem;
use App\Entity\RepairOrder;
use App\Entity\User;
use App\Entity\WorkshopTicket;
use App\Service\Log\LogService;
use App\Service\Workshop\RepairOrderService;
use App\Tests\Wiring\FreshKernel;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

/**
 * Verlauf aus log_dep_activity und log_dep_workshop: Einträge erscheinen über `related` auch bei Material und Charge, aber nur für
 * Benutzer, die die Aktivität sehen dürfen. Läuft nur mit EMATCHEF_TEST_DB_URL, endet mit Rollback.
 */
final class LogDepActivityWorkshopIntegrationTest extends TestCase
{
    private const DEP = 'odplogact0000000000a';
    private const MAT = 'mitlogact0000000000a';
    private const PART = 'mitlogactpart000000a';
    private const BATCH = 'mbalogact0000000000a';
    private const ACT = 'aaclogact0000000000a';

    public function testEntriesAppearAtRelatedObjectsAndRespectActivityAccess(): void
    {
        FreshKernel::run(function ($kernel): void {
            /** @var EntityManagerInterface $em */
            $em = $kernel->getContainer()->get('doctrine')->getManager();
            $conn = $em->getConnection();
            $conn->beginTransaction();
            try {
                $conn->executeStatement("INSERT INTO organisation (id,name,created_at,updated_at) VALUES ('orglogact0000000000a','Org',now(),now())");
                $conn->executeStatement("INSERT INTO department (id,organisation_id,name,created_at,updated_at,demo_mode,is_grossanlass) VALUES (?,'orglogact0000000000a','Dept',now(),now(),false,false)", [self::DEP]);
                foreach ([self::MAT => 'Zelt', self::PART => 'Schraube'] as $id => $name) {
                    $conn->executeStatement('INSERT INTO material_item (id,department_id,name,created_at,updated_at) VALUES (?,?,?,now(),now())', [$id, self::DEP, $name]);
                }
                foreach (['mw' => 'dep-mw', 'u' => 'dep-u', 'x' => null] as $key => $role) {
                    $conn->executeStatement("INSERT INTO profile (id,email,first_name,last_name,roles,created_at,updated_at) VALUES (?,?,'T',?,'[\"ROLE_USER\"]',now(),now())", ["oprlogact$key", "logact$key@example.org", $key]);
                    $conn->executeStatement("INSERT INTO \"user\" (id,profile_id,state,password,email_verified,created_at,updated_at) VALUES (?,?,'active','pw',true,now(),now())", ["ouslogact$key", "oprlogact$key"]);
                    if ($role !== null) {
                        $conn->executeStatement('INSERT INTO membership (user_id,department_id,role,is_primary) VALUES (?,?,?,false)', ["ouslogact$key", self::DEP, $role]);
                    }
                }
                $mw = $em->find(User::class, 'ouslogactmw');
                $material = $em->find(MaterialItem::class, self::MAT);
                self::assertTrue($mw instanceof User && $material instanceof MaterialItem);

                $batch = (new MaterialBatch())->setId(self::BATCH)->setMaterialItem($material)->setQty(1);
                $activity = (new Activity())->setId(self::ACT)->setDepartment($material->getDepartment())->setName('Pfila')->setType('activity')->setCreatedByUser($mw);
                $ticket = (new WorkshopTicket())->setDepartment($material->getDepartment())->setMaterialItem($material)->setMaterialBatch($batch)
                    ->setActivity($activity)->setTitle('Zelt flicken')->setType(WorkshopTicket::TYPE_REPAIR);
                foreach ([$batch, $activity, $ticket] as $entity) {
                    $em->persist($entity);
                }
                $em->flush();

                /** @var LogService $logs */
                $logs = $kernel->getContainer()->get(LogService::class);
                $logs->activity($activity, 'activity.pack_move', ['material_item_id' => self::MAT, 'quantity' => 2, 'source' => 'scan'], null, $mw);
                $logs->activity($activity, 'activity.updated', ['name' => ['old' => 'Lager', 'new' => 'Pfila']], null, $mw);
                $logs->workshop($ticket, 'workshop.completed', ['parts_consumed' => [['material_item_id' => self::PART, 'batch_id' => 'mbaverbrauch']], 'assigned_to_user_id' => ['old' => null, 'new' => $mw->getId()]], 'fertig', $mw);
                $em->flush();

                $actions = static function (string $type, string $id, ?callable $see = null, string $prefix = '') use ($logs): array {
                    $list = array_column($logs->forSubject($type, $id, self::DEP, null, 50, $prefix, $see)['items'], 'action');
                    sort($list);

                    return $list;
                };
                self::assertSame(['activity.pack_move', 'activity.updated'], $actions('activity', self::ACT));
                self::assertSame(['activity.pack_move'], $actions('activity', self::ACT, null, 'activity.pack_'));
                self::assertSame(['workshop.completed'], $actions('workshop_ticket', (string) $ticket->getId()));
                self::assertSame(['activity.pack_move', 'workshop.completed'], $actions('material', self::MAT));
                self::assertSame(['workshop.completed'], $actions('batch', self::BATCH));
                self::assertSame(['workshop.completed'], $actions('material', self::PART), 'ein Eintrag für Ticket, Material und Ersatzteil');
                self::assertSame(['workshop.completed'], $actions('material', self::MAT, static fn (): bool => false));

                $names = (array) $logs->forSubject('material', self::MAT, self::DEP, null)['names'];
                self::assertSame('Pfila', $names[self::ACT]);
                self::assertSame('Zelt flicken', $names[$ticket->getId()]);
                self::assertSame('T mw', $names['ouslogactmw']);

                $conn->executeStatement("UPDATE log_dep_workshop SET occurred_at = '2020-01-01'");
                // Reparaturauftrag: Abbruch steht im Verlauf des Tickets
                $order = new RepairOrder($material->getDepartment(), null, $mw);
                $em->persist($order);
                $ticket->setRepairOrder($order);
                $em->flush();
                // Private Dienste sind im Test-Container entfernt; für den Abbruch braucht es nur EntityManager und Verlauf
                $service = (new \ReflectionClass(RepairOrderService::class))->newInstanceWithoutConstructor();
                (function () use ($em, $logs): void {
                    $this->entityManager = $em;
                    $this->log = $logs;
                })->call($service);
                $service->departmentTransition($order, RepairOrder::STATUS_CANCELLED, $mw);
                $page = $logs->forSubject('workshop_ticket', (string) $ticket->getId(), self::DEP, null);
                self::assertSame('workshop.updated', $page['items'][0]['action']);
                self::assertSame(['old' => $order->getId(), 'new' => null], ((array) $page['items'][0]['changes'])['repair_order_id']);
                self::assertSame($order->getCreatedAt()->format('d.m.Y'), ((array) $page['names'])[$order->getId()]);
                $conn->executeStatement("DELETE FROM log_dep_workshop WHERE action = 'workshop.updated'");

                // Kombo: Reparatur eines Teils erscheint bei der Kombo, Reparatur der Kombo bei ihren Teilen
                foreach (['mitlogactkombo00000a' => 'Kombo', 'mitlogactandere0000a' => 'Kombo mit anderer Charge', 'mitlogactmast000000a' => 'Mast (selbst)'] as $id => $name) {
                    $conn->executeStatement('INSERT INTO material_item (id,department_id,name,created_at,updated_at) VALUES (?,?,?,now(),now())', [$id, self::DEP, $name]);
                }
                $conn->executeStatement("INSERT INTO material_batch (id,material_item_id,qty,batch_type,status,acquired_on,created_at) VALUES ('mbalogactandere0000a',?,1,'purchase','active',now(),now())", [self::MAT]);
                foreach ([
                    ['mitlogactkombo00000a', self::MAT, self::BATCH, 'stock'],
                    ['mitlogactkombo00000a', self::PART, null, 'stock'],
                    ['mitlogactkombo00000a', 'mitlogactmast000000a', null, 'self_provided'],
                    ['mitlogactandere0000a', self::MAT, 'mbalogactandere0000a', 'stock'],
                ] as $i => $row) {
                    $conn->executeStatement('INSERT INTO material_combo_component (id,parent_material_id,component_material_id,component_batch_id,component_source,created_at) VALUES (?,?,?,?,?,now())', ["mcclogact$i", ...$row]);
                }
                $kombo = $em->find(MaterialItem::class, 'mitlogactkombo00000a');
                self::assertTrue($kombo instanceof MaterialItem);
                $komboTicket = (new WorkshopTicket())->setDepartment($material->getDepartment())->setMaterialItem($kombo)->setTitle('Kombo prüfen')->setType(WorkshopTicket::TYPE_REPAIR);
                $em->persist($komboTicket);
                $logs->workshop($ticket, 'workshop.triaged', [], null, $mw);
                $logs->workshop($komboTicket, 'workshop.created', [], null, $mw);
                $em->flush();
                self::assertSame(['workshop.created', 'workshop.triaged'], $actions('material', 'mitlogactkombo00000a'));
                self::assertSame([], $actions('material', 'mitlogactandere0000a'), 'andere Charge ist verbaut');
                self::assertSame([], $actions('material', 'mitlogactmast000000a'), 'selbst mitgebracht');
                self::assertContains('workshop.created', $actions('material', self::PART));
                self::assertNotContains('workshop.triaged', $actions('material', self::PART), 'Geschwister-Teile bleiben draussen');
                self::assertContains('workshop.created', $actions('batch', self::BATCH));
                $conn->executeStatement("DELETE FROM log_dep_workshop WHERE action IN ('workshop.triaged', 'workshop.created')");

                // Nur aus ausgeblendeten Einträgen bestehende Seiten werden übersprungen
                $page = $logs->forSubject('material', self::MAT, self::DEP, null, 1, '', static fn (): bool => false);
                self::assertSame(['workshop.completed'], array_column($page['items'], 'action'));
                self::assertNull($page['next_cursor']);

                $controller = $kernel->getContainer()->get(LogController::class);
                $status = static function (string $key, string $subject) use ($em, $controller): array {
                    $em->clear();
                    $user = $em->find(User::class, "ouslogact$key");
                    self::assertInstanceOf(User::class, $user);
                    $tokens = new TokenStorage();
                    $tokens->setToken(new UsernamePasswordToken($user, 'main', $user->getRoles()));
                    $container = new Container();
                    $container->set('security.token_storage', $tokens);
                    $controller->setContainer($container);
                    $response = $controller->list(new Request(['subject' => $subject]));

                    return [$response->getStatusCode(), array_column(json_decode((string) $response->getContent(), true)['items'] ?? [], 'action')];
                };
                $ticketId = (string) $ticket->getId();
                self::assertSame(200, $status('mw', 'activity:' . self::ACT)[0]);
                self::assertCount(2, $status('mw', 'material:' . self::MAT)[1]);
                // Mitglied ohne Zugriff auf die Aktivität: Ticket und Material ja, Aktivität nein
                self::assertSame(403, $status('u', 'activity:' . self::ACT)[0]);
                self::assertSame([200, ['workshop.completed']], $status('u', 'material:' . self::MAT));
                self::assertSame(200, $status('u', 'workshop_ticket:' . $ticketId)[0]);
                self::assertSame(403, $status('x', 'workshop_ticket:' . $ticketId)[0]);
                self::assertSame(403, $status('x', 'activity:' . self::ACT)[0]);
            } finally {
                $conn->rollBack();
            }
        }, GrossanlassStaffingIntegrationTest::url(), [LogService::class, LogController::class]);
    }
}
