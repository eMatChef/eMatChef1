<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Controller\MaterialController;
use App\Entity\User;
use App\Tests\Wiring\FreshKernel;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

/**
 * Kombo anlegen aus Gestell, aus Kiste und manuell: Stückliste, Umbuchung in die Kiste, Public-Codes, Fehlerantworten.
 * Läuft nur mit EMATCHEF_TEST_DB_URL, endet mit Rollback.
 */
final class MaterialComboCreateIntegrationTest extends TestCase
{
    public function testThreeWaysToCreateACombo(): void
    {
        FreshKernel::run(function ($kernel): void {
            /** @var EntityManagerInterface $em */
            $em = $kernel->getContainer()->get('doctrine')->getManager();
            $conn = $em->getConnection();
            // Abgelehnte Anfragen rollen nur ihren Savepoint zurück, nicht die Testtransaktion
            $conn->setNestTransactionsWithSavepoints(true);
            $conn->beginTransaction();
            try {
                $dep = 'odpkomboneu000000000';
                $conn->executeStatement("INSERT INTO organisation (id,name,created_at,updated_at) VALUES ('orgkomboneu000000000','Org',now(),now())");
                foreach ([$dep, 'odpkomboleer00000000'] as $id) {
                    $conn->executeStatement("INSERT INTO department (id,organisation_id,name,created_at,updated_at,demo_mode,is_grossanlass) VALUES (?,'orgkomboneu000000000',?,now(),now(),false,false)", [$id, $id]);
                }
                $conn->executeStatement("INSERT INTO profile (id,email,first_name,last_name,roles,created_at,updated_at) VALUES ('oprkomboneu','kombo-neu@example.org','T','T','[\"ROLE_USER\"]',now(),now())");
                $conn->executeStatement("INSERT INTO \"user\" (id,profile_id,state,password,email_verified,created_at,updated_at) VALUES ('ouskomboneu','oprkomboneu','active','pw',true,now(),now())");
                foreach ([$dep, 'odpkomboleer00000000'] as $id) {
                    $conn->executeStatement("INSERT INTO membership (user_id,department_id,role,is_primary) VALUES ('ouskomboneu',?,'dep-mw',false)", [$id]);
                }
                $conn->executeStatement("INSERT INTO address (id,department_id,name,type) VALUES ('adrkomboneu',?,'Lager','storage')", [$dep]);
                foreach (['a', 'leer'] as $rack) {
                    $conn->executeStatement("INSERT INTO storage_rack (id,department_id,storage_address_id,name,sort_order,is_active,created_at,updated_at) VALUES (?,?,'adrkomboneu',?,0,true,now(),now())", ["mrkkn$rack", $dep, $rack]);
                    $conn->executeStatement('INSERT INTO storage_slot (id,rack_id,name,created_at,updated_at) VALUES (?,?,?,now(),now())', ["slkn$rack", "mrkkn$rack", $rack]);
                }
                foreach (['kiste' => 1, 'hering' => 20, 'blache' => 5] as $key => $qty) {
                    $conn->executeStatement("INSERT INTO material_item (id,department_id,name,material_type,tracking_type,created_at,updated_at) VALUES (?,?,?,'physical','bulk',now(),now())", ["mitkn$key", $dep, $key]);
                    $conn->executeStatement("INSERT INTO material_batch (id,material_item_id,acquired_on,qty,rack_id,slot_id,created_at) VALUES (?,?,'2026-01-01',?,'mrkkna','slkna',now())", ["mbakn$key", "mitkn$key", $qty]);
                }
                // 6 Heringe lose im Gestell, 4 in der Kiste, die im selben Gestell steht
                $conn->executeStatement("UPDATE material_batch SET qty = 10, rack_id = NULL, slot_id = NULL WHERE id = 'mbaknhering'");
                $conn->executeStatement("INSERT INTO batch_storage_allocation (id,batch_id,rack_id,slot_id,container_batch_id,qty,department_id) VALUES ('bsakn1','mbaknhering','mrkkna','slkna',NULL,6,?), ('bsakn2','mbaknhering',NULL,NULL,'mbaknkiste',4,?)", [$dep, $dep]);

                $services = $kernel->getContainer();
                $post = static function (string $method, array $body) use ($em, $services): array {
                    $em->clear();
                    $user = $em->find(User::class, 'ouskomboneu');
                    self::assertInstanceOf(User::class, $user);
                    $tokens = new TokenStorage();
                    $tokens->setToken(new UsernamePasswordToken($user, 'main', $user->getRoles()));
                    $container = new Container();
                    $container->set('security.token_storage', $tokens);
                    $controller = $services->get(MaterialController::class);
                    $controller->setContainer($container);
                    $response = $controller->$method(new Request(content: json_encode($body, JSON_THROW_ON_ERROR)));

                    return [$response->getStatusCode(), json_decode((string) $response->getContent(), true)];
                };
                $parts = static fn (string $comboId): array => $conn->fetchAllKeyValue('SELECT component_material_id, qty FROM material_combo_component WHERE parent_material_id = ? ORDER BY component_material_id', [$comboId]);
                $inCrate = static fn (string $batchId): int => (int) $conn->fetchOne("SELECT COALESCE(SUM(qty), 0) FROM batch_storage_allocation WHERE batch_id = ? AND container_batch_id = 'mbaknkiste'", [$batchId]);
                $combos = static fn (): int => (int) $conn->fetchOne("SELECT COUNT(*) FROM material_item WHERE department_id = ? AND material_type LIKE '%combo'", [$dep]);

                // Pflichtfelder kommen vor Berechtigung und Lager-Einrichtung
                $missing = [
                    'createComboFromRack' => 'rack_id, name und department_id sind erforderlich',
                    'createComboFromContainerBatch' => 'container_batch_id, name und department_id sind erforderlich',
                    'createComboManual' => 'name und department_id sind erforderlich',
                ];
                foreach ($missing as $method => $message) {
                    self::assertSame([400, ['error' => $message]], $post($method, []));
                    self::assertSame([400, ['error' => $message]], $post($method, ['department_id' => 'odpkomboleer00000000']));
                }
                $valid = ['name' => 'K', 'rack_id' => 'mrkkna', 'container_batch_id' => 'mbaknkiste', 'components' => [[], []]];
                foreach (array_keys($missing) as $method) {
                    self::assertSame(403, $post($method, $valid + ['department_id' => 'odpfremd000000000000'])[0]);
                    self::assertSame(409, $post($method, $valid + ['department_id' => 'odpkomboleer00000000'])[0]);
                }

                // Gestell: loser Bestand und Kisteninhalt zusammen
                self::assertSame([400, ['error' => 'Lagerplatz ist leer – keine Materialien gefunden']], $post('createComboFromRack', ['rack_id' => 'mrkknleer', 'name' => 'Leer', 'department_id' => $dep]));
                [$status, $combo] = $post('createComboFromRack', ['rack_id' => 'mrkkna', 'name' => 'Gestell', 'department_id' => $dep]);
                self::assertSame(201, $status, json_encode($combo, JSON_THROW_ON_ERROR));
                self::assertSame(['mitknhering' => 10], $parts($combo['id']));

                // Kiste: fehlender Lagerplatz legt nichts an, sonst Verknüpfung und Codes
                $fromCrate = ['container_batch_id' => 'mbaknkiste', 'name' => 'Kiste', 'department_id' => $dep];
                $before = $combos();
                self::assertSame(400, $post('createComboFromContainerBatch', $fromCrate)[0]);
                self::assertSame($before, $combos());
                [$status, $combo] = $post('createComboFromContainerBatch', $fromCrate + ['initial_rack_id' => 'mrkkna', 'initial_slot_id' => 'slkna']);
                self::assertSame(201, $status, json_encode($combo, JSON_THROW_ON_ERROR));
                self::assertSame(['mitknhering' => 4], $parts($combo['id']));
                self::assertSame('mbaknkiste', $conn->fetchOne('SELECT linked_container_batch_id FROM material_item WHERE id = ?', [$combo['id']]));
                foreach (['mbaknkiste', 'mbaknhering'] as $batch) {
                    self::assertNotEmpty($conn->fetchOne('SELECT public_code FROM public_code WHERE entity_id = ?', [$batch]));
                }

                // Manuell: fehlende Teile werden in die Kiste umgebucht, zu wenig Bestand ändert nichts
                $manual = static fn (int $qty): array => [
                    'name' => 'Manuell', 'department_id' => $dep, 'initial_container_batch_id' => 'mbaknkiste',
                    'components' => [['material_id' => 'mitknhering', 'qty' => $qty], ['material_id' => 'mitknblache', 'qty' => 2]],
                ];
                $before = $combos();
                self::assertSame(400, $post('createComboManual', $manual(11))[0]);
                self::assertSame([$before, 4, 0], [$combos(), $inCrate('mbaknhering'), $inCrate('mbaknblache')]);
                [$status, $combo] = $post('createComboManual', $manual(7));
                self::assertSame(201, $status, json_encode($combo, JSON_THROW_ON_ERROR));
                self::assertSame(['mitknblache' => 2, 'mitknhering' => 7], $parts($combo['id']));
                self::assertSame([7, 2], [$inCrate('mbaknhering'), $inCrate('mbaknblache')]);
            } finally {
                $conn->rollBack();
            }
        }, GrossanlassStaffingIntegrationTest::url(), [MaterialController::class]);
    }
}
