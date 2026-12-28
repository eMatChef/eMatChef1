<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\Activity;
use App\Entity\Department;
use App\Entity\InventoryTask;
use App\Entity\InventoryTaskLine;
use App\Entity\MaterialItem;
use App\Entity\User;
use App\Service\ActivityItemPipelineStatusService;
use App\Service\Integrity\IntegrityChecker;
use App\Service\Inventory\InventoryCountService;
use App\Service\Inventory\InventoryTaskView;
use App\Service\Material\MaterialCheckService;
use App\Service\Material\MaterialStockService;
use App\Tests\Wiring\FreshKernel;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

/**
 * Inventur nach Lagerorten und Kontrolle von Kisten (knowledge/02_core/07_Material-Bestand-und-Chargen.md).
 * Läuft nur mit EMATCHEF_TEST_DB_URL, endet mit Rollback.
 */
final class InventoryCountIntegrationTest extends TestCase
{
    private const DEP = 'odpinvtest000000000a';

    public function testCountMoveAndComplete(): void
    {
        $this->withDb(function (EntityManagerInterface $em, Connection $conn, object $c): void {
            $before = $c->get(IntegrityChecker::class)->check();
            $inventory = $c->get(InventoryCountService::class);
            $view = $c->get(InventoryTaskView::class);
            $user = $em->find(User::class, 'ousinvtest');
            self::assertInstanceOf(User::class, $user);

            self::assertSame(['materials' => 4, 'places' => 3, 'positions' => 5, 'unplaced' => 0], $inventory->preview(self::DEP, ['type' => 'places', 'ids' => ['r:mriinvtest']]));

            $task = (new InventoryTask())->setDepartment($em->find(Department::class, self::DEP) ?? throw new \LogicException())->setTitle('Jahr');
            $inventory->fill($task, ['type' => 'places', 'ids' => ['r:mriinvtest']]);
            $em->persist($task);
            $em->flush();
            $line = static function (string $item, string $place) use ($task): InventoryTaskLine {
                foreach ($task->getLines() as $l) {
                    if ($l->getMaterialItem()?->getId() === $item && $l->getPlaceKey() === $place) {
                        return $l;
                    }
                }
                self::fail("Position $item an $place fehlt");
            };

            // Seil im Fach: 10 eingetragen, 2 davon an einer Aktivität
            $rope = $line('mitinvrope', 's:mslinv1');
            self::assertSame([8, 2], [$rope->getExpectedQty(), $rope->getAwayQty()]);
            $inventory->count($task, (string) $rope->getId(), 5, $user);
            self::assertSame([-3, 'in_progress'], [$rope->difference(), $task->getStatus()]);
            try {
                $inventory->book($task, $user);
                self::fail('Ohne Grund kein Abschluss');
            } catch (\InvalidArgumentException) {
            }
            $inventory->setReason($task, (string) $rope->getId(), InventoryTaskLine::REASON_LOSS, null);

            // Seil in der Kiste vollständig, das Zelt aus Fach 1 liegt in Fach 2
            $inventory->count($task, (string) $line('mitinvrope', 'c:mbainvbox')->getId(), 4, $user);
            $inventory->misplaced($task, 'move', 'mitinvtent', 'mbainvtent', 's:mslinv1', 's:mslinv2', 1, $user);
            $tent = $line('mitinvtent', 's:mslinv2');
            self::assertSame([1, 1], [$tent->getExpectedQty(), $tent->getCountedQty()]);
            self::assertSame('mslinv2', $conn->fetchOne("SELECT slot_id FROM batch_storage_allocation WHERE batch_id = 'mbainvtent'"));

            // Hering: 6 in Fach 2 gefunden, dort war nichts eingetragen
            $inventory->misplaced($task, 'move', 'mitinvpeg', null, 's:mslinv1', 's:mslinv2', 6, $user);
            self::assertSame([6, 6], [$line('mitinvpeg', 's:mslinv2')->getExpectedQty(), $line('mitinvpeg', 's:mslinv2')->getCountedQty()]);
            $inventory->misplaced($task, 'put_back', 'mitinvpeg', null, 's:mslinv1', 's:mslinv2', 1, $user);
            self::assertSame(1, $line('mitinvpeg', 's:mslinv1')->getPutBackQty());
            $inventory->count($task, (string) $line('mitinvpeg', 's:mslinv1')->getId(), 16, $user);
            $inventory->setReason($task, (string) $line('mitinvpeg', 's:mslinv1')->getId(), InventoryTaskLine::REASON_FOUND, null);

            $detail = $view->detail($task);
            self::assertCount(6, $detail['lines']);
            self::assertSame(['Lager'], $detail['lines'][array_search((string) $rope->getId(), array_column($detail['lines'], 'id'), true)]['activities']);

            $inventory->complete($task, $user);
            $em->clear();
            $qty = static fn (string $item): int => (int) $conn->fetchOne('SELECT SUM(qty) FROM material_batch WHERE material_item_id = ?', [$item]);
            // Seil: 14 - 3, zuerst die früher ablaufende Charge; Hering: 20 + 2; Kiste nicht gezählt
            self::assertSame([11, 22, 1, 1], [$qty('mitinvrope'), $qty('mitinvpeg'), $qty('mitinvtent'), $qty('mitinvbox')]);
            self::assertSame(['mbainvrope2' => -3], $conn->fetchAllKeyValue("SELECT material_batch_id, qty FROM material_movement WHERE ref_id = ? AND material_item_id = 'mitinvrope'", [$task->getId()]));
            self::assertSame(['misplaced', 'moved', 'moved'], array_map(static fn (string $a): string => explode('.', $a)[1], $conn->fetchFirstColumn("SELECT action FROM log_dep_material WHERE action IN ('material.misplaced','batch.moved') AND related::text LIKE ? ORDER BY action DESC", ['%' . $task->getId() . '%'])));

            // Der Inhalt der Kiste ist ganz gezählt: sie gilt als kontrolliert
            $checks = $c->get(MaterialCheckService::class)->latest(self::DEP);
            self::assertSame([['mbainvbox', 'inventory', 'complete', 'Jahr', null]], array_map(static fn (array $r): array => [$r['container_batch_id'], $r['occasion'], $r['result'], $r['inventory_title'], $r['unchecked_since']], $checks));
            self::assertSame($before, $c->get(IntegrityChecker::class)->check());

            $this->expectException(\DomainException::class);
            $task = $em->find(InventoryTask::class, $task->getId()) ?? throw new \LogicException();
            $inventory->count($task, (string) $task->getLines()->first()->getId(), 1, $em->find(User::class, 'ousinvtest') ?? throw new \LogicException());
        });
    }

    public function testReturnedCrateIsMarkedUntilItIsChecked(): void
    {
        $this->withDb(function (EntityManagerInterface $em, Connection $conn, object $c): void {
            $checks = $c->get(MaterialCheckService::class);
            $sync = $c->get(ActivityItemPipelineStatusService::class);
            $state = static fn (): array => array_map(static fn (array $r): array => [$r['result'], $r['returned_activity_name']], $checks->latest(self::DEP));
            $conn->executeStatement("INSERT INTO activity_pack_container (id,activity_id,container_batch_id,label,created_at,updated_at) VALUES ('apcinvtest','actinvtest','mbainvbox','Kiste',now(),now())");
            $conn->executeStatement("INSERT INTO activity_pack_item (id,activity_id,material_item_id,quantity_ordered,quantity_packed,quantity_issued,quantity_returned) VALUES ('apiinvbox','actinvtest','mitinvbox',1,1,1,0)");
            $run = static function (int $returned) use ($em, $conn, $sync): void {
                $conn->executeStatement("UPDATE activity_pack_item SET quantity_returned = ? WHERE id = 'apiinvbox'", [$returned]);
                $em->clear();
                $sync->syncForActivity($em->find(Activity::class, 'actinvtest') ?? throw new \LogicException());
                $em->flush();
            };

            $run(0);
            self::assertSame([], $state());
            $run(1);
            $run(1);
            self::assertSame([[null, 'Lager']], $state());
            self::assertSame(1, (int) $conn->fetchOne("SELECT COUNT(*) FROM material_check WHERE department_id = ?", [self::DEP]));
            $run(0);
            self::assertSame([], $state());

            $run(1);
            $checks->recordCrateCheck(
                $em->find(Activity::class, 'actinvtest') ?? throw new \LogicException(),
                $em->find(MaterialItem::class, 'mitinvbox') ?? throw new \LogicException(),
                'mbainvbox', 'return', true, $em->find(User::class, 'ousinvtest'),
            );
            $em->flush();
            self::assertSame([['complete', null]], $state());
        });
    }

    /** @param callable(EntityManagerInterface, Connection, object): void $test */
    private function withDb(callable $test): void
    {
        FreshKernel::run(function ($kernel) use ($test): void {
            $c = $kernel->getContainer();
            /** @var EntityManagerInterface $em */
            $em = $c->get('doctrine')->getManager();
            $conn = $em->getConnection();
            $conn->beginTransaction();
            try {
                $conn->executeStatement("INSERT INTO organisation (id,name,created_at,updated_at) VALUES ('orginvtest','Org',now(),now())");
                $conn->executeStatement("INSERT INTO department (id,organisation_id,name,created_at,updated_at,demo_mode,is_grossanlass) VALUES (?,'orginvtest','Dep',now(),now(),false,false)", [self::DEP]);
                $conn->executeStatement("INSERT INTO profile (id,email,first_name,last_name,roles,created_at,updated_at) VALUES ('oprinvtest','inv@example.org','Mia','Wart','[\"ROLE_USER\"]',now(),now())");
                $conn->executeStatement("INSERT INTO \"user\" (id,profile_id,state,password,email_verified,created_at,updated_at) VALUES ('ousinvtest','oprinvtest','active','pw',true,now(),now())");
                $conn->executeStatement("INSERT INTO membership (user_id,department_id,role,is_primary) VALUES ('ousinvtest',?,'dep-mw',false)", [self::DEP]);
                $conn->executeStatement("INSERT INTO address (id,department_id,type,name,created_at,updated_at) VALUES ('oadinvtest',?,'storage','Lagerraum',now(),now())", [self::DEP]);
                $conn->executeStatement("INSERT INTO storage_rack (id,department_id,storage_address_id,name,created_at,updated_at) VALUES ('mriinvtest',?,'oadinvtest','A',now(),now())", [self::DEP]);
                $conn->executeStatement("INSERT INTO storage_slot (id,rack_id,name,created_at,updated_at) VALUES ('mslinv1','mriinvtest','1',now(),now()), ('mslinv2','mriinvtest','2',now(),now())");
                foreach ([['mitinvrope', 'Seil', 'bulk'], ['mitinvpeg', 'Hering', 'bulk'], ['mitinvtent', 'Zelt', 'serialized'], ['mitinvbox', 'Kiste', 'serialized']] as [$id, $name, $tracking]) {
                    $conn->executeStatement('INSERT INTO material_item (id,department_id,name,tracking_type,is_container,created_at,updated_at) VALUES (?,?,?,?,?,now(),now())', [$id, self::DEP, $name, $tracking, $id === 'mitinvbox' ? 'true' : 'false']);
                }
                foreach ([
                    ['mbainvrope1', 'mitinvrope', 9, null, 'mslinv1', null], ['mbainvrope2', 'mitinvrope', 5, '2027-06-01', 'mslinv1', null],
                    ['mbainvpeg', 'mitinvpeg', 20, null, 'mslinv1', null], ['mbainvtent', 'mitinvtent', 1, null, 'mslinv1', 'Z-1'], ['mbainvbox', 'mitinvbox', 1, null, 'mslinv2', 'K-1'],
                ] as [$id, $item, $qty, $expiry, $slot, $serial]) {
                    $conn->executeStatement("INSERT INTO material_batch (id,material_item_id,acquired_on,qty,expiry_date,rack_id,slot_id,serial_number,is_container,created_at) VALUES (?,?,'2026-01-01',?,?,'mriinvtest',?,?,?,now())", [$id, $item, $qty, $expiry, $slot, $serial, $id === 'mbainvbox' ? 'true' : 'false']);
                }
                // 4 der 9 Seile liegen in der Kiste
                $conn->executeStatement("INSERT INTO batch_storage_allocation (id,batch_id,department_id,container_batch_id,qty) VALUES ('bsainvtest','mbainvrope1',?,'mbainvbox',4)", [self::DEP]);
                $conn->executeStatement("INSERT INTO activity (id,department_id,name,type,status,created_at,updated_at) VALUES ('actinvtest',?,'Lager','camp','approved',now(),now())", [self::DEP]);
                $conn->executeStatement("INSERT INTO activity_pack_item (id,activity_id,material_item_id,quantity_ordered,quantity_packed,quantity_issued) VALUES ('apiinvrope','actinvtest','mitinvrope',2,2,0)");
                $c->get(MaterialStockService::class)->openMissing();
                $test($em, $conn, $c);
            } finally {
                $conn->rollBack();
            }
        }, GrossanlassStaffingIntegrationTest::url(), [InventoryCountService::class, InventoryTaskView::class, MaterialCheckService::class, MaterialStockService::class, ActivityItemPipelineStatusService::class, IntegrityChecker::class]);
    }
}
