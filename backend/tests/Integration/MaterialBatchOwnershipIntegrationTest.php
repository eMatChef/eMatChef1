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
 * Eigentümer und Herkunft einer bestehenden Charge ändert nur der Materialchef; der Verlauf hält die Änderung fest
 * (knowledge/02_core/07_Material-Bestand-und-Chargen.md). Läuft nur mit EMATCHEF_TEST_DB_URL, endet mit Rollback.
 */
final class MaterialBatchOwnershipIntegrationTest extends TestCase
{
    public function testOnlyMaterialChiefChangesOwnership(): void
    {
        FreshKernel::run(function ($kernel): void {
            /** @var EntityManagerInterface $em */
            $em = $kernel->getContainer()->get('doctrine')->getManager();
            $conn = $em->getConnection();
            $conn->beginTransaction();
            try {
                $conn->executeStatement("INSERT INTO organisation (id,name,created_at,updated_at) VALUES ('orgowntest0000000000','Org',now(),now())");
                foreach (['odpowntest000000000a' => 'Eigene', 'odpowntest000000000b' => 'Andere'] as $id => $name) {
                    $conn->executeStatement("INSERT INTO department (id,organisation_id,name,created_at,updated_at,demo_mode,is_grossanlass) VALUES (?,'orgowntest0000000000',?,now(),now(),false,false)", [$id, $name]);
                }
                foreach (['mw', 'dc'] as $role) {
                    $conn->executeStatement("INSERT INTO profile (id,email,first_name,last_name,roles,created_at,updated_at) VALUES (?,?,'T','T','[\"ROLE_USER\"]',now(),now())", ["oprowntest$role", "$role@example.org"]);
                    $conn->executeStatement("INSERT INTO \"user\" (id,profile_id,state,password,email_verified,created_at,updated_at) VALUES (?,?,'active','pw',true,now(),now())", ["ousowntest$role", "oprowntest$role"]);
                    $conn->executeStatement("INSERT INTO membership (user_id,department_id,role,is_primary) VALUES (?,'odpowntest000000000a',?,false)", ["ousowntest$role", "dep-$role"]);
                }
                $conn->executeStatement("INSERT INTO material_item (id,department_id,name,created_at,updated_at) VALUES ('mitowntest000000000a','odpowntest000000000a','Zelt',now(),now())");
                $conn->executeStatement("INSERT INTO material_batch (id,material_item_id,acquired_on,qty,created_at) VALUES ('mbaowntest000000000a','mitowntest000000000a','2026-01-01',2,now())");

                $controller = $kernel->getContainer()->get(MaterialController::class);
                $patch = static function (string $role, array $data) use ($em, $controller) {
                    $em->clear();
                    $user = $em->find(User::class, 'ousowntest' . $role);
                    self::assertInstanceOf(User::class, $user);
                    $tokens = new TokenStorage();
                    $tokens->setToken(new UsernamePasswordToken($user, 'main', $user->getRoles()));
                    $container = new Container();
                    $container->set('security.token_storage', $tokens);
                    $controller->setContainer($container);

                    return $controller->updateBatch('mitowntest000000000a', 'mbaowntest000000000a', new Request(content: json_encode($data, JSON_THROW_ON_ERROR)));
                };
                $loan = ['origin' => 'loan', 'owner_kind' => 'department', 'owner_department_id' => 'odpowntest000000000b'];

                self::assertSame(403, $patch('dc', $loan)->getStatusCode());
                self::assertSame(200, $patch('dc', ['receipt_ref' => 'R-1'])->getStatusCode());
                $response = $patch('mw', $loan);
                self::assertSame(200, $response->getStatusCode(), (string) $response->getContent());
                $body = json_decode((string) $response->getContent(), true);
                self::assertSame(['loan', 'department', 'Andere', true, 'R-1'], [$body['origin'], $body['owner_kind'], $body['owner_name'], $body['return_required'], $body['receipt_ref']]);
                self::assertSame(400, $patch('mw', ['resale_price' => '10'])->getStatusCode());

                $changes = json_decode((string) $conn->fetchOne("SELECT changes FROM log_dep_material WHERE subject_id = 'mitowntest000000000a' AND changes::text LIKE '%batch.owner%'"), true);
                self::assertSame('loan', $changes['batch.origin']['new']);
                self::assertSame(['old' => null, 'new' => 'Andere'], $changes['batch.owner']);
            } finally {
                $conn->rollBack();
            }
        }, GrossanlassStaffingIntegrationTest::url(), [MaterialController::class]);
    }
}
