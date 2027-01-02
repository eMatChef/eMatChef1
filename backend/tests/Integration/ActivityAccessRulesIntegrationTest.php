<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Controller\ActivityController;
use App\Controller\ActivityVehicleController;
use App\Controller\ActivityWorkflowController;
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
 * Zugriff auf Aktivitäten und Material bei Gastgeber, angenommenem Gast und fremdem Department.
 * Läuft nur mit EMATCHEF_TEST_DB_URL, endet mit Rollback.
 */
final class ActivityAccessRulesIntegrationTest extends TestCase
{
    private const HOST = 'odpzugrhost000000000';
    private const GUEST = 'odpzugrgast000000000';
    private const OTHER = 'odpzugrfremd00000000';
    private const SHARED = 'aaczugrshared0000000';
    private const DRAFT = 'aaczugrdraft00000000';
    private const KOMBO = 'mitzugrkombo00000000';

    public function testAccessRules(): void
    {
        FreshKernel::run(function ($kernel): void {
            $services = $kernel->getContainer();
            /** @var EntityManagerInterface $em */
            $em = $services->get('doctrine')->getManager();
            $conn = $em->getConnection();
            $conn->beginTransaction();
            try {
                $this->seed($em);
                $call = static function (string $key, string $class, string $method, array $args) use ($em, $services): array {
                    $em->clear();
                    $user = $em->find(User::class, "ouszugr$key");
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
                $status = static fn (string $key, string $class, string $method, array $args): int => $call($key, $class, $method, $args)[0];

                // Übergänge: nur wer die Aktivität sehen darf
                foreach (['hmw' => 200, 'gmw' => 200, 'hu' => 403, 'x' => 403] as $key => $expected) {
                    self::assertSame($expected, $status($key, ActivityController::class, 'getTransitions', [self::SHARED]), "Übergänge $key");
                }

                // Stückliste: eigenes Department oder gemeinsame Aktivität; Verwendung nur eigenes Department
                foreach (['hu' => 200, 'gmw' => 200, 'x' => 403] as $key => $expected) {
                    self::assertSame($expected, $status($key, MaterialController::class, 'listComponents', [self::KOMBO]), "Stückliste $key");
                }
                self::assertSame(200, $status('x', MaterialController::class, 'listComponents', ['mitzugrjs00000000000']), 'J+S-Material');
                self::assertSame(403, $status('gmw', MaterialController::class, 'listComponents', ['mitzugrteil000000000']), 'nicht in der Aktivität');
                foreach (['hu' => 200, 'gmw' => 403, 'x' => 403] as $key => $expected) {
                    self::assertSame($expected, $status($key, MaterialController::class, 'usedIn', ['mitzugrteil000000000']), "Verwendung $key");
                }

                // Mängelmeldung erledigen: Materialwart oder Departmentchef von Gastgeber und Gast
                foreach (['x' => 403, 'hu' => 403, 'creator' => 403] as $key => $expected) {
                    self::assertSame($expected, $status($key, ActivityWorkflowController::class, 'resolveIssue', [self::SHARED, 'airzugr1', []]), "Meldung $key");
                }
                self::assertFalse((bool) $conn->fetchOne("SELECT resolved FROM activity_issue_report WHERE id = 'airzugr1'"));
                self::assertSame(200, $status('hmw', ActivityWorkflowController::class, 'resolveIssue', [self::SHARED, 'airzugr1', []]));
                self::assertSame('ouszugrhmw', $conn->fetchOne("SELECT resolved_by_user_id FROM activity_issue_report WHERE id = 'airzugr1'"));
                self::assertSame(200, $status('gmw', ActivityWorkflowController::class, 'resolveIssue', [self::SHARED, 'airzugr2', []]));

                // Fahrzeuge: Gastgeber oder eigenes, angenommenes Department
                $assign = static fn (string $key, string $vehicle): int => $status($key, ActivityVehicleController::class, 'create', [self::SHARED, ['vehicle_id' => $vehicle]]);
                self::assertSame(404, $assign('hmw', 'vehzugrfremd'));
                self::assertSame(404, $assign('hmw', 'vehzugrgast'));
                self::assertSame(201, $assign('hmw', 'vehzugrhost'));
                self::assertSame(201, $assign('gmw', 'vehzugrgast'));
                $assignment = (string) $conn->fetchOne("SELECT id FROM activity_vehicle WHERE vehicle_id = 'vehzugrgast'");
                $rename = static fn (string $key): int => $status($key, ActivityVehicleController::class, 'update', [self::SHARED, $assignment, ['vehicle' => ['name' => 'Neu']]]);
                self::assertSame(403, $rename('hmw'));
                self::assertSame('Gast', $conn->fetchOne("SELECT name FROM department_vehicle WHERE id = 'vehzugrgast'"));
                self::assertSame(200, $rename('gmw'));
                self::assertSame(200, $status('hmw', ActivityVehicleController::class, 'update', [self::SHARED, $assignment, ['notes' => 'Parkplatz Nord']]));

                // Status beim Anlegen und Ändern: nur Entwurf und Einreichen
                $create = static fn (string $state): int => $status('creator', ActivityController::class, 'create', [['department_id' => self::HOST, 'name' => 'Übung', 'status' => $state]]);
                self::assertSame(422, $create('approved'));
                self::assertSame(201, $create('draft'));
                self::assertSame(201, $create('submitted'));
                $patch = static fn (array $data): int => $status('creator', ActivityController::class, 'update', [self::DRAFT, $data]);
                $current = static fn (): string => (string) $conn->fetchOne('SELECT status FROM activity WHERE id = ?', [self::DRAFT]);
                self::assertSame(422, $patch(['status' => 'approved', 'name' => 'Nicht gespeichert']));
                self::assertSame('draft', $current());
                self::assertSame('Entwurf', $conn->fetchOne('SELECT name FROM activity WHERE id = ?', [self::DRAFT]));
                self::assertSame(200, $patch(['status' => 'draft', 'name' => 'Neuer Name']));
                self::assertSame(200, $patch(['status' => 'submitted']));
                self::assertSame('submitted', $current());
            } finally {
                $conn->rollBack();
            }
        }, GrossanlassStaffingIntegrationTest::url(), [ActivityController::class, ActivityVehicleController::class, ActivityWorkflowController::class, MaterialController::class]);
    }

    private function seed(EntityManagerInterface $em): void
    {
        $conn = $em->getConnection();
        $conn->executeStatement("INSERT INTO organisation (id,name,created_at,updated_at) VALUES ('orgzugr0000000000000','Org',now(),now())");
        foreach ([self::HOST => 'Gastgeber', self::GUEST => 'Gast', self::OTHER => 'Fremd'] as $id => $name) {
            $conn->executeStatement("INSERT INTO department (id,organisation_id,name,created_at,updated_at,demo_mode,is_grossanlass) VALUES (?,'orgzugr0000000000000',?,now(),now(),false,false)", [$id, $name]);
        }
        foreach ([
            'hmw' => [self::HOST, 'dep-mw'],
            'hu' => [self::HOST, 'dep-u'],
            'creator' => [self::HOST, 'dep-l1'],
            'gmw' => [self::GUEST, 'dep-mw'],
            'x' => [self::OTHER, 'dep-mw'],
        ] as $key => [$department, $role]) {
            $conn->executeStatement("INSERT INTO profile (id,email,first_name,last_name,roles,created_at,updated_at) VALUES (?,?,'T',?,'[\"ROLE_USER\"]',now(),now())", ["oprzugr$key", "zugr$key@example.org", $key]);
            $conn->executeStatement("INSERT INTO \"user\" (id,profile_id,state,password,email_verified,created_at,updated_at) VALUES (?,?,'active','pw',true,now(),now())", ["ouszugr$key", "oprzugr$key"]);
            $conn->executeStatement('INSERT INTO membership (user_id,department_id,role,is_primary) VALUES (?,?,?,false)', ["ouszugr$key", $department, $role]);
        }
        foreach ([self::KOMBO => 'Kombo', 'mitzugrteil000000000' => 'Teil', 'mitzugrjs00000000000' => 'J+S-Zelt'] as $id => $name) {
            $conn->executeStatement('INSERT INTO material_item (id,department_id,name,is_js_material,created_at,updated_at) VALUES (?,?,?,?,now(),now())', [$id, self::HOST, $name, $name === 'J+S-Zelt' ? 'true' : 'false']);
        }
        $conn->executeStatement("INSERT INTO material_combo_component (id,parent_material_id,component_material_id,component_source,created_at) VALUES ('mcczugr',?,'mitzugrteil000000000','stock',now())", [self::KOMBO]);
        foreach ([
            [self::SHARED, 'Gemeinsam', 'camp', 'at_event', json_encode([['id' => self::GUEST, 'status' => 'accepted']], \JSON_THROW_ON_ERROR)],
            [self::DRAFT, 'Entwurf', 'activity', 'draft', null],
        ] as [$id, $name, $type, $state, $invited]) {
            $conn->executeStatement("INSERT INTO activity (id,department_id,name,type,status,invited_departments,created_by_user_id,created_at,updated_at) VALUES (?,?,?,?,?,?,'ouszugrcreator',now(),now())", [$id, self::HOST, $name, $type, $state, $invited]);
        }
        $conn->executeStatement("INSERT INTO activity_item (id,activity_id,material_item_id,quantity,created_at,updated_at) VALUES ('aitzugr',?,?,1,now(),now())", [self::SHARED, self::KOMBO]);
        foreach (['airzugr1', 'airzugr2'] as $id) {
            $conn->executeStatement('INSERT INTO activity_issue_report (id,activity_id) VALUES (?,?)', [$id, self::SHARED]);
        }
        foreach (['vehzugrhost' => [self::HOST, 'Host'], 'vehzugrgast' => [self::GUEST, 'Gast'], 'vehzugrfremd' => [self::OTHER, 'Fremd']] as $id => [$department, $name]) {
            $conn->executeStatement('INSERT INTO department_vehicle (id,department_id,name,created_at,updated_at) VALUES (?,?,?,now(),now())', [$id, $department, $name]);
        }
    }
}
