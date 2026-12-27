<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Controller\MaterialController;
use App\Controller\MaterialMovementController;
use App\Entity\BatchStorageAllocation;
use App\Entity\MaterialBatch;
use App\Entity\InventoryTask;
use App\Entity\MaterialItem;
use App\Entity\MaterialMovement;
use App\Entity\User;
use App\Service\Integrity\IntegrityChecker;
use App\Service\Material\InsufficientStockException;
use App\Service\Inventory\InventoryTaskLinkService;
use App\Service\Material\MaterialStockService;
use App\Tests\Wiring\FreshKernel;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

/**
 * Bewegungsbuch: Menge der Charge folgt aus den Buchungen (knowledge/02_core/07_Material-Bestand-und-Chargen.md).
 * Läuft nur mit EMATCHEF_TEST_DB_URL, endet mit Rollback.
 */
final class MaterialStockIntegrationTest extends TestCase
{
    private const ITEM = 'mitstktest000000000a';

    public function testEveryQuantityChangeIsBooked(): void
    {
        FreshKernel::run(function ($kernel): void {
            /** @var EntityManagerInterface $em */
            $em = $kernel->getContainer()->get('doctrine')->getManager();
            $stock = $kernel->getContainer()->get(MaterialStockService::class);
            $checker = $kernel->getContainer()->get(IntegrityChecker::class);
            $conn = $em->getConnection();
            $conn->beginTransaction();
            try {
                $conn->executeStatement("INSERT INTO organisation (id,name,created_at,updated_at) VALUES ('orgstktest0000000000','Org',now(),now())");
                $conn->executeStatement("INSERT INTO department (id,organisation_id,name,created_at,updated_at,demo_mode,is_grossanlass) VALUES ('odpstktest000000000a','orgstktest0000000000','Dep',now(),now(),false,false)");
                $conn->executeStatement("INSERT INTO profile (id,email,first_name,last_name,roles,created_at,updated_at) VALUES ('oprstktest','mw@example.org','Mia','Wart','[\"ROLE_USER\"]',now(),now())");
                $conn->executeStatement("INSERT INTO \"user\" (id,profile_id,state,password,email_verified,created_at,updated_at) VALUES ('ousstktest','oprstktest','active','pw',true,now(),now())");
                $conn->executeStatement("INSERT INTO membership (user_id,department_id,role,is_primary) VALUES ('ousstktest','odpstktest000000000a','dep-mw',false)");
                $conn->executeStatement("INSERT INTO material_item (id,department_id,name,created_at,updated_at) VALUES ('" . self::ITEM . "','odpstktest000000000a','Hering',now(),now())");
                $before = $checker->check();

                $material = $em->find(MaterialItem::class, self::ITEM);
                self::assertInstanceOf(MaterialItem::class, $material);
                $batch = static fn (string $date): MaterialBatch => (new MaterialBatch())->setMaterialItem($material)->setAcquiredOn(new \DateTime($date));
                $new = $batch('2026-05-01');
                $old = $batch('2025-05-01');
                $stock->receive($new, 16);
                $stock->receive($old, 12);
                foreach ([5, 7] as $qty) {
                    $old->addAllocation((new BatchStorageAllocation())->setQty($qty)->setDepartmentId('odpstktest000000000a'));
                }
                $em->flush();

                // 19 Stück über zwei Chargen: älteste zuerst; die leere Charge belegt keinen Lagerplatz mehr
                $movements = $stock->take($material, 19, MaterialMovement::CONSUMED, 'Lager');
                $em->flush();
                self::assertSame([-12, -7], array_map(static fn (MaterialMovement $m): int => $m->getQty(), $movements));
                self::assertSame([0, 9, 0], [$old->getQty(), $new->getQty(), $old->getAllocations()->count()]);

                try {
                    $stock->take($material, 10, MaterialMovement::CONSUMED);
                    self::fail('Mehr als der Bestand darf nicht buchbar sein');
                } catch (InsufficientStockException) {
                    self::assertSame(9, $new->getQty());
                }

                // Gegenbuchung, nur einmal
                $stock->reverse($movements[1], 'Irrtum');
                $em->flush();
                self::assertSame(16, $new->getQty());
                try {
                    $stock->reverse($movements[1], 'nochmals');
                    self::fail('Doppelte Gegenbuchung');
                } catch (\DomainException) {
                }

                // Inventur über die API: Grund ist Pflicht und steht im Verlauf
                $user = $em->find(User::class, 'ousstktest');
                self::assertInstanceOf(User::class, $user);
                $tokens = new TokenStorage();
                $tokens->setToken(new UsernamePasswordToken($user, 'main', $user->getRoles()));
                $container = new Container();
                $container->set('security.token_storage', $tokens);
                $api = $kernel->getContainer()->get(MaterialController::class);
                $api->setContainer($container);
                $book = $kernel->getContainer()->get(MaterialMovementController::class);
                $book->setContainer($container);
                $count = static fn (array $data) => $api->updateBatch(self::ITEM, (string) $new->getId(), new Request(content: json_encode($data, JSON_THROW_ON_ERROR)));
                self::assertSame(400, $count(['qty' => 13])->getStatusCode());
                self::assertSame(16, $new->getQty());
                $response = $count(['qty' => 13, 'qty_reason' => 'gezählt']);
                self::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
                self::assertSame('gezählt', $conn->fetchOne("SELECT note FROM log_dep_material WHERE subject_id = '" . self::ITEM . "' AND changes::text LIKE '%inventory_diff%'"));

                // Aufteilen: Abgang und Zugänge sind verknüpft
                $response = $api->splitToSerialized(self::ITEM, new Request(content: json_encode(['quantity' => 4, 'source_batch_id' => $new->getId()], JSON_THROW_ON_ERROR)));
                self::assertSame(201, $response->getStatusCode(), (string) $response->getContent());
                $converted = $conn->fetchAllAssociative("SELECT ref_id, SUM(qty) AS total, COUNT(*) AS rows FROM material_movement WHERE material_item_id = '" . self::ITEM . "' AND kind = 'converted' GROUP BY ref_id");
                self::assertCount(1, $converted);
                self::assertSame([0, 5], [(int) $converted[0]['total'], (int) $converted[0]['rows']]);

                $list = json_decode((string) $book->list(self::ITEM, new Request())->getContent(), true);
                self::assertCount(11, $list['items']); // 2 Eingänge, 2 Verbräuche, 1 Gegenbuchung, 1 Inventur, 5 Aufteilen
                self::assertSame(13, $list['items'][0]['balance']);

                // Ohne Seriennummern: Aufteilen hat den ersten Artikel auf Einzelstücke umgestellt
                $conn->executeStatement("INSERT INTO material_item (id,department_id,name,created_at,updated_at) VALUES ('mitstktest000000000b','odpstktest000000000a','Seil',now(),now())");
                $material = $em->find(MaterialItem::class, 'mitstktest000000000b');
                self::assertInstanceOf(MaterialItem::class, $material);
                $stock->receive((new MaterialBatch())->setMaterialItem($material)->setAcquiredOn(new \DateTime('2026-01-01')), 13);
                $em->flush();

                // Inventur-Aufgabe: Differenz beim Abschluss, Korrektur bucht nur den Unterschied, erneuter Abschluss nichts
                $inventory = $kernel->getContainer()->get(InventoryTaskLinkService::class);
                $count = static fn (int $counted): array => ['lines' => [['id' => 'l1', 'material_item_id' => 'mitstktest000000000b', 'expected_qty' => 13, 'counted_qty' => $counted]]];
                $task = (new InventoryTask())->setId('minstktest0000000000')->setDepartmentId('odpstktest000000000a')->setTitle('Jahresinventur')->setLinesJson($count(11));
                $inventory->applyCounts($task);
                $em->flush();
                $inventory->applyCounts($task->setLinesJson($count(14)), $count(11)['lines']);
                $em->flush();
                $inventory->applyCounts($task);
                $em->flush();
                self::assertSame(['-2', '3'], array_map('strval', $conn->fetchFirstColumn("SELECT SUM(qty) FROM material_movement WHERE ref_type = 'inventory_task' AND ref_id = 'minstktest0000000000' GROUP BY sign(qty) ORDER BY 1")));
                self::assertSame(14, (int) $conn->fetchOne("SELECT SUM(qty) FROM material_batch WHERE material_item_id = 'mitstktest000000000b'"));
                self::assertStringContainsString('minstktest0000000000', (string) $conn->fetchOne("SELECT related::text FROM log_dep_material WHERE subject_id = 'mitstktest000000000b' AND action = 'movement.booked' AND note = 'Inventur «Jahresinventur»' LIMIT 1"));
                self::assertSame($before, $checker->check());
            } finally {
                $conn->rollBack();
            }
        }, GrossanlassStaffingIntegrationTest::url(), [MaterialController::class, MaterialMovementController::class, MaterialStockService::class, IntegrityChecker::class, InventoryTaskLinkService::class]);
    }

    /** Neue direkte Schreibstellen am Bewegungsbuch vorbei fallen hier auf. */
    public function testOnlyTheStockServiceWritesQuantities(): void
    {
        $src = \dirname(__DIR__, 2) . '/src';
        $hits = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($src, \FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() !== 'php' || str_ends_with($file->getPathname(), '/Service/Material/MaterialStockService.php')) {
                continue;
            }
            if (preg_match('/->applyMovement\(|UPDATE\s+"?material_batch"?\s+SET[^;]*\bqty\b/i', (string) file_get_contents($file->getPathname()))) {
                $hits[] = substr($file->getPathname(), \strlen($src));
            }
        }
        self::assertSame([], $hits);
    }
}
