<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Controller\ActivityController;
use App\Controller\ActivityReplenishmentWishController;
use App\Controller\ActivityWorkflowController;
use App\Controller\MaterialController;
use App\Controller\WorkshopController;
use App\Entity\User;
use App\Tests\Wiring\FreshKernel;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

/**
 * Verknüpfte Objekte gehören zum Department: Aktivität, Material, Werkstatt.
 * Läuft nur mit EMATCHEF_TEST_DB_URL, endet mit Rollback.
 */
final class DepartmentReferenceGuardIntegrationTest extends TestCase
{
    private const HOST = 'odprefhost0000000000';
    private const GUEST = 'odprefgast0000000000';
    private const OTHER = 'odpreffremd000000000';
    private const ACT = 'aacref00000000000000';

    public function testReferencesMustBelongToDepartment(): void
    {
        $classes = [ActivityController::class, ActivityReplenishmentWishController::class, ActivityWorkflowController::class, MaterialController::class, WorkshopController::class];
        FreshKernel::run(function ($kernel): void {
            $services = $kernel->getContainer();
            /** @var EntityManagerInterface $em */
            $em = $services->get('doctrine')->getManager();
            $conn = $em->getConnection();
            $conn->beginTransaction();
            try {
                $this->seed($conn);
                $call = static function (string $class, string $method, array $args) use ($em, $services): array {
                    $em->clear();
                    $user = $em->find(User::class, 'ousrefmw');
                    self::assertInstanceOf(User::class, $user);
                    $tokens = new TokenStorage();
                    $tokens->setToken(new UsernamePasswordToken($user, 'main', $user->getRoles()));
                    $container = new Container();
                    $container->set('security.token_storage', $tokens);
                    $controller = $services->get($class);
                    $controller->setContainer($container);
                    $args = array_map(static fn (mixed $arg): mixed => \is_array($arg)
                        ? Request::create('/', 'POST', content: json_encode($arg, \JSON_THROW_ON_ERROR)) : $arg, $args);
                    $response = $controller->{$method}(...$args);

                    return [$response->getStatusCode(), json_decode((string) $response->getContent(), true)];
                };
                $foreign = static function (string $field, string $class, string $method, array $args) use ($call): void {
                    [$status, $body] = $call($class, $method, $args);
                    self::assertSame([400, $field], [$status, $body['field'] ?? null], "$method $field: " . json_encode($body));
                };
                $ok = static function (int $expected, string $class, string $method, array $args) use ($call): void {
                    [$status, $body] = $call($class, $method, $args);
                    self::assertSame($expected, $status, "$method: " . json_encode($body));
                };

                // Aktivität: Gastgeber und angenommener Gast erlaubt, Gruppe nur vom Gastgeber
                $base = ['department_id' => self::HOST, 'name' => 'Lager'];
                foreach (['group_id' => 'grpreffremd', 'address_id' => 'adrreffremd', 'venue_address_id' => 'adrreffremd', 'responsible_user_id' => 'ousreffremd'] as $field => $id) {
                    $foreign($field, ActivityController::class, 'create', [$base + [$field => $id]]);
                }
                $ok(201, ActivityController::class, 'create', [$base + ['group_id' => 'grprefhost', 'address_id' => 'adrrefhost', 'venue_address_id' => 'adrrefhost', 'responsible_user_id' => 'ousrefmw']]);
                foreach (['group_id' => 'grprefgast', 'address_id' => 'adrreffremd', 'js_delivery_address_id' => 'adrreffremd', 'responsible_user_id' => 'ousreffremd'] as $field => $id) {
                    $foreign($field, ActivityController::class, 'update', [self::ACT, [$field => $id]]);
                }
                $ok(200, ActivityController::class, 'update', [self::ACT, ['js_delivery_address_id' => 'adrrefgast', 'responsible_user_id' => 'ousrefgast', 'group_id' => 'grprefhost']]);
                $conn->executeStatement("UPDATE activity SET address_id = 'adrreffremd' WHERE id = ?", [self::ACT]);
                $ok(200, ActivityController::class, 'update', [self::ACT, ['address_id' => 'adrreffremd', 'name' => 'Bestand bleibt speicherbar']]);

                // Material der Aktivität: Gastgeber, Gast, J+S oder schon gebucht
                $line = static fn (string $id): array => ['material_item_id' => $id, 'quantity' => 1];
                $foreign('material_item_id', ActivityController::class, 'addItem', [self::ACT, $line('mitreffremd')]);
                $foreign('material_item_id', ActivityReplenishmentWishController::class, 'create', [self::ACT, $line('mitreffremd')]);
                $foreign('material_item_id', ActivityController::class, 'syncItems', [self::ACT, ['items' => [$line('mitrefhost'), $line('mitreffremd')]]]);
                $ok(200, ActivityController::class, 'syncItems', [self::ACT, ['items' => [$line('mitrefhost'), $line('mitrefgast'), $line('mitrefjs'), $line('mitrefalt')]]]);
                self::assertSame(4, (int) $conn->fetchOne('SELECT COUNT(*) FROM activity_item WHERE activity_id = ?', [self::ACT]));
                $conn->executeStatement("UPDATE activity SET status = 'at_event' WHERE id = ?", [self::ACT]);
                $foreign('material_item_id', ActivityWorkflowController::class, 'createIssue', [self::ACT, ['type' => 'damage', 'material_item_id' => 'mitreffremd']]);

                // Material: Kategorie, Lagerort, Lieferant
                foreach (['category_id' => 'catreffremd', 'storage_address_id' => 'adrreffremd'] as $field => $id) {
                    $foreign($field, MaterialController::class, 'update', ['mitrefhost', [$field => $id]]);
                }
                $ok(200, MaterialController::class, 'update', ['mitrefhost', ['category_id' => 'catrefhost', 'storage_address_id' => 'adrrefhost']]);
                $foreign('supplier_id', MaterialController::class, 'updateBatch', ['mitrefhost', 'mbarefhost', ['supplier_id' => 'adrreffremd']]);
                $ok(200, MaterialController::class, 'updateBatch', ['mitrefhost', 'mbarefhost', ['supplier_id' => 'adrrefglobal']]);

                // Werkstatt: Aktivität, Meldung, Zuweisung
                $ticket = ['department_id' => self::HOST, 'material_item_id' => 'mitrefhost', 'title' => 'Flicken'];
                foreach (['activity_id' => 'aacreffremd', 'issue_report_id' => 'aireffremd', 'assigned_to_user_id' => 'ousreffremd'] as $field => $id) {
                    $foreign($field, WorkshopController::class, 'create', [$ticket + [$field => $id]]);
                }
                $ok(201, WorkshopController::class, 'create', [$ticket + ['activity_id' => self::ACT, 'assigned_to_user_id' => 'ousrefmw']]);
                $id = (string) $conn->fetchOne("SELECT id FROM workshop_ticket WHERE title = 'Flicken'");
                $foreign('assigned_to_user_id', WorkshopController::class, 'update', [$id, ['assigned_to_user_id' => 'ousreffremd']]);
            } finally {
                $conn->rollBack();
            }
        }, GrossanlassStaffingIntegrationTest::url(), $classes);
    }

    private function seed(Connection $conn): void
    {
        $conn->executeStatement("INSERT INTO organisation (id,name,created_at,updated_at) VALUES ('orgref00000000000000','Org',now(),now())");
        foreach (['host' => self::HOST, 'gast' => self::GUEST, 'fremd' => self::OTHER] as $key => $id) {
            $conn->executeStatement("INSERT INTO department (id,organisation_id,name,created_at,updated_at,demo_mode,is_grossanlass) VALUES (?,'orgref00000000000000',?,now(),now(),false,false)", [$id, $key]);
            $user = $key === 'host' ? 'mw' : $key;
            $conn->executeStatement("INSERT INTO profile (id,email,first_name,last_name,roles,created_at,updated_at) VALUES (?,?,'T',?,'[\"ROLE_USER\"]',now(),now())", ["oprref$user", "ref$user@example.org", $user]);
            $conn->executeStatement("INSERT INTO \"user\" (id,profile_id,state,password,email_verified,created_at,updated_at) VALUES (?,?,'active','pw',true,now(),now())", ["ousref$user", "oprref$user"]);
            $conn->executeStatement("INSERT INTO membership (user_id,department_id,role,is_primary) VALUES (?,?,'dep-mw',false)", ["ousref$user", $id]);
            $conn->executeStatement("INSERT INTO address (id,scope,department_id,type,name,country,is_primary,created_at,updated_at) VALUES (?,'department',?,'event',?,'CH',false,now(),now())", ["adrref$key", $id, $key]);
            $conn->executeStatement("INSERT INTO category (id,department_id,name,created_at,updated_at) VALUES (?,?,?,now(),now())", ["catref$key", $id, $key]);
            $conn->executeStatement('INSERT INTO "group" (id,department_id,name,created_at,updated_at) VALUES (?,?,?,now(),now())', ["grpref$key", $id, $key]);
            $conn->executeStatement('INSERT INTO material_item (id,department_id,name,created_at,updated_at) VALUES (?,?,?,now(),now())', ["mitref$key", $id, $key]);
        }
        $conn->executeStatement("INSERT INTO address (id,scope,type,name,country,is_primary,created_at,updated_at) VALUES ('adrrefglobal','global','supplier','Laden','CH',false,now(),now())");
        $conn->executeStatement("INSERT INTO material_item (id,department_id,name,is_js_material,created_at,updated_at) VALUES ('mitrefjs',?,'J+S',true,now(),now()), ('mitrefalt',?,'Alt',false,now(),now())", [self::OTHER, self::OTHER]);
        $conn->executeStatement("INSERT INTO material_batch (id,material_item_id,qty,batch_type,status,acquired_on,created_at) VALUES ('mbarefhost','mitrefhost',5,'purchase','active',now(),now())");
        foreach ([[self::ACT, self::HOST, json_encode([['id' => self::GUEST, 'status' => 'accepted']], \JSON_THROW_ON_ERROR), 'ousrefmw'], ['aacreffremd', self::OTHER, null, 'ousreffremd']] as [$id, $department, $invited, $creator]) {
            $conn->executeStatement("INSERT INTO activity (id,department_id,name,type,status,invited_departments,created_by_user_id,created_at,updated_at) VALUES (?,?,'A','camp','draft',?,?,now(),now())", [$id, $department, $invited, $creator]);
        }
        $conn->executeStatement("INSERT INTO activity_item (id,activity_id,material_item_id,quantity,created_at,updated_at) VALUES ('aitrefalt',?,'mitrefalt',1,now(),now())", [self::ACT]);
        $conn->executeStatement("INSERT INTO activity_issue_report (id,activity_id) VALUES ('aireffremd','aacreffremd')");
    }
}
