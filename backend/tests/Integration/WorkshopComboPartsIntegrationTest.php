<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Controller\MaterialController;
use App\Controller\StorageLocationController;
use App\Controller\WorkshopController;
use App\Entity\User;
use App\Entity\WorkshopTicket;
use App\Service\MaterialPeriodAvailability;
use App\Service\Workshop\WorkshopComboPartsService;
use App\Service\Workshop\WorkshopTicketCompletionService;
use App\Tests\Wiring\FreshKernel;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

/**
 * Nur ein Unterartikel einer Kombo geht in die Reparatur: die Kombo ist unvollständig, bis er zurück oder ersetzt ist.
 * Läuft nur mit EMATCHEF_TEST_DB_URL, endet mit Rollback.
 */
final class WorkshopComboPartsIntegrationTest extends TestCase
{
    public function testComboIsIncompleteUntilPartIsReplaced(): void
    {
        FreshKernel::run(function ($kernel): void {
            /** @var EntityManagerInterface $em */
            $em = $kernel->getContainer()->get('doctrine')->getManager();
            $conn = $em->getConnection();
            $conn->beginTransaction();
            try {
                $conn->executeStatement("INSERT INTO organisation (id,name,created_at,updated_at) VALUES ('orgcombotest00000000','Org',now(),now())");
                $conn->executeStatement("INSERT INTO department (id,organisation_id,name,created_at,updated_at,demo_mode,is_grossanlass) VALUES ('odpcombotest00000000','orgcombotest00000000','Abt',now(),now(),false,false)");
                $conn->executeStatement("INSERT INTO profile (id,email,first_name,last_name,roles,created_at,updated_at) VALUES ('oprcombotest','combo@example.org','T','T','[\"ROLE_USER\"]',now(),now())");
                $conn->executeStatement("INSERT INTO \"user\" (id,profile_id,state,password,email_verified,created_at,updated_at) VALUES ('ouscombotest','oprcombotest','active','pw',true,now(),now())");
                $conn->executeStatement("INSERT INTO membership (user_id,department_id,role,is_primary) VALUES ('ouscombotest','odpcombotest00000000','dep-mw',false)");
                foreach (['phys' => 'physical_combo', 'virt' => 'virtual_combo', 'blache' => 'single', 'hering' => 'single'] as $key => $type) {
                    $conn->executeStatement("INSERT INTO material_item (id,department_id,name,material_type,created_at,updated_at) VALUES (?,'odpcombotest00000000',?,?,now(),now())", ["mitcombo$key", $key, $type]);
                    if ($type === 'single') {
                        $conn->executeStatement("INSERT INTO material_batch (id,material_item_id,acquired_on,qty,created_at) VALUES (?,?,'2026-01-01',20,now())", ["mbacombo$key", "mitcombo$key"]);
                    }
                }
                foreach (['phys' => [['blache', 1], ['hering', 10]], 'virt' => [['hering', 5]]] as $combo => $components) {
                    foreach ($components as [$part, $qty]) {
                        $conn->executeStatement('INSERT INTO material_combo_component (id,parent_material_id,component_material_id,qty) VALUES (?,?,?,?)', ["mcc$combo$part", "mitcombo$combo", "mitcombo$part", $qty]);
                    }
                    $conn->executeStatement("INSERT INTO workshop_ticket (id,department_id,material_item_id,title) VALUES (?,'odpcombotest00000000',?,'Defekt')", ["wtk$combo", "mitcombo$combo"]);
                }

                $services = $kernel->getContainer();
                $login = static function (string $class) use ($em, $services): object {
                    $em->clear();
                    $user = $em->find(User::class, 'ouscombotest');
                    self::assertInstanceOf(User::class, $user);
                    $tokens = new TokenStorage();
                    $tokens->setToken(new UsernamePasswordToken($user, 'main', $user->getRoles()));
                    $container = new Container();
                    $container->set('security.token_storage', $tokens);
                    $controller = $services->get($class);
                    $controller->setContainer($container);

                    return $controller;
                };
                $select = static fn (string $ticket, array $parts) => $login(WorkshopController::class)
                    ->update($ticket, new Request(content: json_encode(['combo_parts' => $parts], JSON_THROW_ON_ERROR)));
                $material = static fn (string $key): array => json_decode((string) $login(MaterialController::class)->get("mitcombo$key")->getContent(), true);

                // Physische Kombo bindet ihre Teile, virtuelle nicht; Materialseite und Buchung rechnen gleich
                $free = static fn (string $key): int => $services->get(MaterialPeriodAvailability::class)->availableForIds(["mitcombo$key"])["mitcombo$key"];
                $page = static fn (string $key): array => array_intersect_key($material($key), ['combo_allocated' => 0, 'available' => 0]);
                self::assertSame(['combo_allocated' => 10, 'available' => 10], $page('hering'));
                self::assertSame(10, $free('hering'));
                self::assertSame([19, 19], [$page('blache')['available'], $free('blache')]);

                // Teile in der Kiste der Kombo und die Kiste selbst zählen nur einmal
                $conn->executeStatement("INSERT INTO material_batch (id,material_item_id,acquired_on,qty,created_at) VALUES ('mbacombokiste','mitcomboblache','2026-01-01',1,now())");
                $conn->executeStatement("UPDATE material_combo_component SET component_batch_id = 'mbacombokiste' WHERE id = 'mccphysblache'");
                $conn->executeStatement("UPDATE material_item SET linked_container_batch_id = 'mbacombokiste' WHERE id = 'mitcombophys'");
                $conn->executeStatement("INSERT INTO batch_storage_allocation (id,batch_id,container_batch_id,qty,department_id) VALUES ('bsacombotest','mbacombohering','mbacombokiste',10,'odpcombotest00000000')");
                self::assertSame([10, 10], [$page('hering')['available'], $free('hering')]);
                self::assertSame([20, 20], [$page('blache')['available'], $free('blache')]);
                $conn->executeStatement("DELETE FROM batch_storage_allocation WHERE id = 'bsacombotest'");
                $conn->executeStatement("UPDATE material_item SET linked_container_batch_id = NULL WHERE id = 'mitcombophys'");
                $conn->executeStatement("DELETE FROM material_batch WHERE id = 'mbacombokiste'");

                // Fremder Unterartikel und zu grosse Menge werden abgelehnt
                self::assertSame(400, $select('wtkphys', [['component_id' => 'mccvirthering', 'qty' => 1]])->getStatusCode());
                self::assertSame(400, $select('wtkphys', [['component_id' => 'mccphyshering', 'qty' => 11]])->getStatusCode());
                self::assertSame([], $material('phys')['combo_missing_parts']);

                $response = $select('wtkphys', [['component_id' => 'mccphyshering', 'qty' => 3]]);
                self::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
                $missing = $material('phys')['combo_missing_parts'];
                self::assertSame([['hering', 3, false]], array_map(static fn (array $p): array => [$p['name'], $p['qty'], $p['written_off']], $missing));

                // Teile einer virtuellen Kombo fehlen im gemeinsamen Bestand, Teile der physischen nicht zusätzlich
                self::assertSame(200, $select('wtkvirt', [['component_id' => 'mccvirthering', 'qty' => 2]])->getStatusCode());
                self::assertSame(['mitcombohering' => 2], $services->get(WorkshopComboPartsService::class)->forDepartment('odpcombotest00000000')['pool']);

                // Abschreiben trifft nur den Teil; die Kombo bleibt unvollständig, bis er ersetzt ist
                self::assertSame(409, $login(WorkshopController::class)->comboPartsReplaced('wtkphys')->getStatusCode());
                $ticket = $em->find(WorkshopTicket::class, 'wtkphys');
                self::assertInstanceOf(WorkshopTicket::class, $ticket);
                $condition = $ticket->getMaterialItem()->getCondition();
                $services->get(WorkshopTicketCompletionService::class)->applyCompletion($ticket, 'writeoff', [], new \DateTime(), null);
                self::assertSame($condition, $ticket->getMaterialItem()->getCondition());
                $ticket->setStatus(WorkshopTicket::STATUS_COMPLETED)->setResolutionAction('writeoff');
                $em->flush();
                self::assertSame(17, (int) $conn->fetchOne("SELECT SUM(qty) FROM material_batch WHERE material_item_id = 'mitcombohering'"));
                self::assertTrue($material('phys')['combo_missing_parts'][0]['written_off']);

                self::assertSame(200, $login(WorkshopController::class)->comboPartsReplaced('wtkphys')->getStatusCode());
                self::assertSame([], $material('phys')['combo_missing_parts']);

                // Fest verbautes Teil: Lagerübersicht zeigt es am Platz der Kombo, mit Kombo-Bezug
                $conn->executeStatement("INSERT INTO address (id,department_id,name) VALUES ('adrcombotest','odpcombotest00000000','Lager')");
                foreach (['a', 'b'] as $rack) {
                    $conn->executeStatement("INSERT INTO storage_rack (id,department_id,storage_address_id,name,sort_order,is_active,created_at,updated_at) VALUES (?,'odpcombotest00000000','adrcombotest',?,0,true,now(),now())", ["mrkcombo$rack", $rack]);
                }
                $conn->executeStatement("INSERT INTO material_batch (id,material_item_id,acquired_on,qty,rack_id,created_at) VALUES ('mbacombophys','mitcombophys','2026-01-01',1,'mrkcomboa',now())");
                $conn->executeStatement("UPDATE material_batch SET rack_id = 'mrkcombob' WHERE id = 'mbacomboblache'");
                $conn->executeStatement("UPDATE material_combo_component SET component_batch_id = 'mbacomboblache' WHERE id = 'mccphysblache'");
                $request = new Request(['department_id' => 'odpcombotest00000000']);
                $racks = array_column(json_decode((string) $login(StorageLocationController::class)->storageOverview($request)->getContent(), true)['racks'], null, 'name');
                self::assertSame([], $racks['b']['slots']);
                $byMaterial = array_column($racks['a']['slots'][0]['contents'], null, 'material_id');
                self::assertSame('phys', $byMaterial['mitcomboblache']['combo_name']);
                self::assertNull($byMaterial['mitcombophys']['combo_name']);
                $via = json_decode((string) $login(MaterialController::class)->storageLocations('mitcomboblache', $request)->getContent(), true)['via_physical_combo'];
                self::assertSame(['mbacomboblache', 'a'], [$via[0]['component_batch_id'], $via[0]['locations'][0]['rack_name']]);
            } finally {
                $conn->rollBack();
            }
        }, GrossanlassStaffingIntegrationTest::url(), [MaterialController::class, MaterialPeriodAvailability::class, StorageLocationController::class, WorkshopController::class, WorkshopComboPartsService::class, WorkshopTicketCompletionService::class]);
    }
}
