<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Controller\ActivityWorkflowController;
use App\Controller\MaterialMovementController;
use App\Entity\Activity;
use App\Entity\ActivityPackContainerItem;
use App\Entity\ActivityPackItem;
use App\Entity\Department;
use App\Entity\MaterialBatch;
use App\Entity\MaterialItem;
use App\Entity\MaterialMovement;
use App\Entity\User;
use App\Service\Activity\ActivityNumberService;
use App\Service\Activity\ActivityPackLocks;
use App\Service\Material\InsufficientStockException;
use App\Service\Material\MaterialStockService;
use App\Tests\Wiring\FreshKernel;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

/**
 * Zwei echte Verbindungen: was die eine bucht, sieht die andere erst nach der Sperre, dann aber frisch
 * (knowledge/02_core/07_Material-Bestand-und-Chargen.md, «Sperren»). Schreibt fest und räumt am Ende auf.
 */
final class ConcurrentBookingIntegrationTest extends TestCase
{
    private const DEP = 'depconctest';
    private const LOCK_BATCH = "SELECT id FROM material_batch WHERE id = 'mbaconca' FOR UPDATE NOWAIT";

    /** @param callable(ContainerInterface, EntityManagerInterface, Connection): void $test */
    private function withTwoConnections(callable $test): void
    {
        FreshKernel::run(function ($kernel) use ($test): void {
            $c = $kernel->getContainer();
            /** @var EntityManagerInterface $em */
            $em = $c->get('doctrine')->getManager();
            $u = parse_url((string) getenv('EMATCHEF_TEST_DB_URL'));
            $other = DriverManager::getConnection([
                'driver' => 'pdo_pgsql', 'host' => $u['host'], 'port' => $u['port'] ?? 5432, 'user' => $u['user'],
                'password' => $u['pass'] ?? '', 'dbname' => ltrim($u['path'], '/'),
            ]);
            try {
                $this->seed($other);
                $test($c, $em, $other);
            } finally {
                while ($em->getConnection()->isTransactionActive()) {
                    $em->getConnection()->rollBack();
                }
                foreach (["DELETE FROM department WHERE id = 'depconctest'", "DELETE FROM \"user\" WHERE id = 'usrconctest'", "DELETE FROM profile WHERE id = 'proconctest'", "DELETE FROM organisation WHERE id = 'orgconctest'"] as $sql) {
                    $other->executeStatement($sql);
                }
                $other->close();
            }
        }, GrossanlassStaffingIntegrationTest::url(), [
            MaterialStockService::class, MaterialMovementController::class, ActivityPackLocks::class, ActivityNumberService::class, ActivityWorkflowController::class,
        ]);
    }

    private function seed(Connection $conn): void
    {
        foreach ([
            "INSERT INTO organisation (id,name,created_at,updated_at) VALUES ('orgconctest','Org',now(),now())",
            "INSERT INTO department (id,organisation_id,name,created_at,updated_at,demo_mode,is_grossanlass) VALUES ('depconctest','orgconctest','Dep',now(),now(),false,false)",
            "INSERT INTO profile (id,email,first_name,last_name,roles,created_at,updated_at) VALUES ('proconctest','conc@example.org','Mia','Wart','[\"ROLE_USER\"]',now(),now())",
            "INSERT INTO \"user\" (id,profile_id,state,password,email_verified,created_at,updated_at) VALUES ('usrconctest','proconctest','active','pw',true,now(),now())",
            "INSERT INTO membership (user_id,department_id,role,is_primary) VALUES ('usrconctest','depconctest','dep-mw',false)",
            "INSERT INTO material_item (id,department_id,name,created_at,updated_at) VALUES ('mitconctest','depconctest','Seil',now(),now())",
            "INSERT INTO material_batch (id,material_item_id,acquired_on,qty,created_at) VALUES ('mbaconca','mitconctest','2025-01-01',10,now()), ('mbaconcb','mitconctest','2026-01-01',5,now())",
            "INSERT INTO batch_storage_allocation (id,batch_id,qty,department_id) VALUES ('bsaconca','mbaconca',10,'depconctest')",
            "INSERT INTO activity (id,department_id,no,name,type,status,created_at,updated_at) VALUES ('actconctest','depconctest',4,'Pfila','camp','packing',now(),now())",
            "INSERT INTO activity_pack_item (id,activity_id,material_item_id,quantity_ordered,quantity_packed) VALUES ('apiconctest','actconctest','mitconctest',5,0)",
            "INSERT INTO activity_pack_container (id,activity_id,label,status,created_at,updated_at) VALUES ('apcconctest','actconctest','Kiste','draft',now(),now())",
            "INSERT INTO activity_pack_container_item (id,pack_container_id,material_item_id,quantity_packed,created_at,updated_at) VALUES ('aciconctest','apcconctest','mitconctest',0,now(),now())",
        ] as $sql) {
            $conn->executeStatement($sql);
        }
    }

    private static function assertLocked(Connection $other, string $sql): void
    {
        $other->beginTransaction();
        try {
            $other->fetchOne($sql);
            self::fail('Die Zeile muss für die andere Verbindung gesperrt sein: ' . $sql);
        } catch (DriverException $e) {
            self::assertSame('55P03', $e->getSQLState(), $e->getMessage());
        } finally {
            $other->rollBack();
        }
    }

    /**
     * @template T of object
     * @param T $controller
     * @return T
     */
    private static function login(EntityManagerInterface $em, object $controller): object
    {
        $user = $em->find(User::class, 'usrconctest');
        self::assertInstanceOf(User::class, $user);
        $tokens = new TokenStorage();
        $tokens->setToken(new UsernamePasswordToken($user, 'main', $user->getRoles()));
        $container = new Container();
        $container->set('security.token_storage', $tokens);
        $controller->setContainer($container);

        return $controller;
    }

    public function testBookingLocksTheBatchAndReadsItFresh(): void
    {
        $this->withTwoConnections(function (ContainerInterface $c, EntityManagerInterface $em, Connection $other): void {
            $stock = $c->get(MaterialStockService::class);
            $batch = $em->find(MaterialBatch::class, 'mbaconca');
            $material = $em->find(MaterialItem::class, 'mitconctest');
            self::assertSame([10, 1], [$batch?->getQty(), $batch?->getAllocations()->count()]);

            // Die andere Person bucht 6 Stück ab, nachdem hier schon 10 gelesen wurden
            $other->executeStatement("UPDATE material_batch SET qty = 4 WHERE id = 'mbaconca'");
            $other->executeStatement("UPDATE batch_storage_allocation SET qty = 4 WHERE id = 'bsaconca'");

            try {
                $stock->transactional(fn () => $stock->book($batch, -8, MaterialMovement::CONSUMED));
                self::fail('Es sind nur noch 4 Stück da');
            } catch (InsufficientStockException $e) {
                self::assertSame(4, $e->available);
            }
            self::assertFalse($em->getConnection()->isTransactionActive());

            // Ungespeicherte Änderungen an der Charge überleben das Nachlesen
            $batch->setNotes('bleibt');
            $stock->transactional(function () use ($stock, $batch, $em, $other): void {
                $stock->book($batch, -1, MaterialMovement::CONSUMED);
                $stock->book($batch, -1, MaterialMovement::CONSUMED);
                self::assertSame(2, $batch->getQty());
                self::assertLocked($other, self::LOCK_BATCH);
                $em->flush();
            });
            self::assertSame(['qty' => 2, 'notes' => 'bleibt', 'allocated' => 2], $other->fetchAssociative(
                "SELECT b.qty, b.notes, a.qty AS allocated FROM material_batch b JOIN batch_storage_allocation a ON a.batch_id = b.id WHERE b.id = 'mbaconca'",
            ));

            // Zählung: Differenz zum Stand nach der Sperre, nicht zum vorher gelesenen
            $other->executeStatement("UPDATE material_batch SET qty = 9 WHERE id = 'mbaconca'");
            $movement = $stock->transactional(function () use ($stock, $batch, $em): ?MaterialMovement {
                $movement = $stock->count($batch, 7, 'gezählt');
                $em->flush();

                return $movement;
            });
            self::assertSame([-2, 7], [$movement?->getQty(), $batch->getQty()]);

            // Abgang über mehrere Chargen: alle sind gesperrt, verteilt wird der frische Stand
            $other->executeStatement("UPDATE material_batch SET qty = 1 WHERE id = 'mbaconca'");
            $stock->transactional(function () use ($stock, $material, $em, $other): void {
                $movements = $stock->take($material, 3, MaterialMovement::CONSUMED);
                self::assertSame([-1, -2], array_map(static fn (MaterialMovement $m): int => $m->getQty(), $movements));
                self::assertLocked($other, self::LOCK_BATCH);
                self::assertLocked($other, "SELECT id FROM material_batch WHERE id = 'mbaconcb' FOR UPDATE NOWAIT");
                $em->flush();
            });

            // Über die API: dieselbe Antwort wie bisher, danach ist nichts gebucht und nichts gesperrt
            $other->executeStatement("UPDATE material_batch SET qty = 2 WHERE id = 'mbaconcb'");
            $api = self::login($em, $c->get(MaterialMovementController::class));
            $response = $api->create('mitconctest', new Request(content: '{"kind":"disposed","parts":[{"batch_id":"mbaconcb","qty":3}]}'));
            self::assertSame(409, $response->getStatusCode(), (string) $response->getContent());
            self::assertSame(2, $other->fetchOne("SELECT qty FROM material_batch WHERE id = 'mbaconcb' FOR UPDATE NOWAIT"));
        });
    }

    public function testReversalChecksUnderTheLock(): void
    {
        $this->withTwoConnections(function (ContainerInterface $c, EntityManagerInterface $em, Connection $other): void {
            $stock = $c->get(MaterialStockService::class);
            $batch = $em->find(MaterialBatch::class, 'mbaconca');
            self::assertInstanceOf(MaterialBatch::class, $batch);
            $movement = $stock->transactional(function () use ($stock, $batch, $em): ?MaterialMovement {
                $movement = $stock->book($batch, -3, MaterialMovement::CONSUMED);
                $em->flush();

                return $movement;
            });
            self::assertInstanceOf(MaterialMovement::class, $movement);
            $stock->transactional(function () use ($stock, $movement, $em, $other): void {
                $stock->reverse($movement, 'Irrtum');
                self::assertLocked($other, self::LOCK_BATCH);
                $em->flush();
            });
            self::assertSame(10, $batch->getQty());
            $this->expectException(\DomainException::class);
            $stock->transactional(fn () => $stock->reverse($movement, 'nochmals'));
        });
    }

    public function testPackingLocksTheListAndReadsItFresh(): void
    {
        $this->withTwoConnections(function (ContainerInterface $c, EntityManagerInterface $em, Connection $other): void {
            $activity = $em->find(Activity::class, 'actconctest');
            $line = $em->find(ActivityPackItem::class, 'apiconctest');
            $crate = $em->find(ActivityPackContainerItem::class, 'aciconctest');
            self::assertInstanceOf(Activity::class, $activity);
            self::assertSame([0, 0], [$line?->getQuantityPacked(), $crate?->getQuantityPacked()]);

            // Die andere Person packt 4 von 5 Stück, nachdem hier schon gelesen wurde
            $other->executeStatement("UPDATE activity_pack_item SET quantity_packed = 4 WHERE id = 'apiconctest'");
            $other->executeStatement("UPDATE activity_pack_container_item SET quantity_packed = 4 WHERE id = 'aciconctest'");

            $c->get(ActivityPackLocks::class)->locked($activity, function () use ($line, $crate, $other): void {
                self::assertSame([4, 4], [$line->getQuantityPacked(), $crate->getQuantityPacked()]);
                foreach (['activity' => 'actconctest', 'activity_pack_item' => 'apiconctest', 'activity_pack_container_item' => 'aciconctest'] as $table => $id) {
                    self::assertLocked($other, "SELECT id FROM $table WHERE id = '$id' FOR UPDATE NOWAIT");
                }
            });

            $other->executeStatement("UPDATE activity_pack_item SET quantity_packed = 3 WHERE id = 'apiconctest'");
            $api = self::login($em, $c->get(ActivityWorkflowController::class));
            $move = static fn (int $qty) => $api->movePackItem('actconctest', 'apiconctest', new Request(content: json_encode(['stage' => 'packed', 'quantity' => $qty], JSON_THROW_ON_ERROR)));
            $response = $move(3);
            self::assertSame(422, $response->getStatusCode(), (string) $response->getContent());
            $response = $move(2);
            self::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
            self::assertSame(5, $other->fetchOne("SELECT quantity_packed FROM activity_pack_item WHERE id = 'apiconctest' FOR UPDATE NOWAIT"));

            // Zurücknehmen ebenso: hier waren 5 gelesen, vorhanden sind nur noch 2
            $other->executeStatement("UPDATE activity_pack_item SET quantity_packed = 2 WHERE id = 'apiconctest'");
            $response = $api->moveBackPackItem('actconctest', 'apiconctest', new Request(content: '{"stage":"packed","quantity":3}'));
            self::assertSame(422, $response->getStatusCode(), (string) $response->getContent());
        });
    }

    public function testActivityNumbersAreUniquePerDepartment(): void
    {
        $this->withTwoConnections(function (ContainerInterface $c, EntityManagerInterface $em, Connection $other): void {
            $numbers = $c->get(ActivityNumberService::class);
            $new = static fn (): Activity => (new Activity())->setDepartment($em->find(Department::class, self::DEP))->setName('Neu')->setType('activity');
            $tryLock = "SELECT pg_try_advisory_xact_lock(hashtext('activity-no:depconctest'))";

            $numbers->transactional(function () use ($numbers, $new, $em, $other, $tryLock): void {
                $first = $new();
                $numbers->assign($first);
                $em->persist($first);
                $em->flush();
                self::assertSame(5, $first->getNo());
                self::assertFalse($other->fetchOne($tryLock), 'Bis zum Speichern vergibt niemand sonst eine Nummer');
            });
            self::assertTrue($other->fetchOne($tryLock));

            $other->executeStatement("INSERT INTO activity (id,department_id,no,name,created_at,updated_at) VALUES ('actconcb','depconctest',9,'Andere',now(),now()), ('actconcn','depconctest',NULL,'Ohne',now(),now()), ('actconcm','depconctest',NULL,'Ohne',now(),now())");
            $next = $new();
            $numbers->persist($next);
            self::assertSame(10, $next->getNo());

            // Feste Nummern der Demo-Daten: frei = wie gewünscht, belegt = nächste freie
            $numbers->transactional(function () use ($numbers, $new): void {
                [$free, $taken] = [$new(), $new()];
                $numbers->assign($free, 7);
                $numbers->assign($taken, 4);
                self::assertSame([7, 11], [$free->getNo(), $taken->getNo()]);
            });

            $this->expectException(UniqueConstraintViolationException::class);
            $other->executeStatement("INSERT INTO activity (id,department_id,no,name,created_at,updated_at) VALUES ('actconcd','depconctest',10,'Doppelt',now(),now())");
        });
    }
}
