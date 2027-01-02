<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Controller\LogController;
use App\Entity\User;
use App\Service\Log\LogService;
use App\Tests\Wiring\FreshKernel;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

/**
 * Protokoll des Departments und «Meine Aktivitäten» über die View `log_all`: wer was sieht, Filter und Blättern.
 * Läuft nur mit EMATCHEF_TEST_DB_URL, endet mit Rollback.
 */
final class LogOverviewIntegrationTest extends TestCase
{
    private const DEP = 'odplogall0000000000a';
    private const OTHER = 'odplogall0000000000b';

    public function testScopeFiltersAndPaging(): void
    {
        FreshKernel::run(function ($kernel): void {
            $container = $kernel->getContainer();
            /** @var EntityManagerInterface $em */
            $em = $container->get('doctrine')->getManager();
            $conn = $em->getConnection();
            $conn->beginTransaction();
            try {
                foreach (['a', 'b'] as $org) {
                    $conn->executeStatement('INSERT INTO organisation (id,name,created_at,updated_at) VALUES (?,?,now(),now())', ["orglogall0000000000$org", 'Org']);
                    $conn->executeStatement('INSERT INTO department (id,organisation_id,name,created_at,updated_at,demo_mode,is_grossanlass) VALUES (?,?,?,now(),now(),false,false)', ["odplogall0000000000$org", "orglogall0000000000$org", "Dept $org"]);
                }
                foreach (['mw' => [self::DEP, 'dep-mw'], 'dc' => [self::DEP, 'dep-dc'], 'l1' => [self::DEP, 'dep-l1'], 'u' => [self::DEP, 'dep-u'], 'x' => [self::OTHER, 'dep-mw'], 'sa' => [null, 'ROLE_SUPERADMIN']] as $key => [$dep, $role]) {
                    $conn->executeStatement("INSERT INTO profile (id,email,first_name,last_name,roles,created_at,updated_at) VALUES (?,?,'T',?,?,now(),now())", ["oprlogall$key", "logall$key@example.org", $key, json_encode($dep === null ? ['ROLE_USER', $role] : ['ROLE_USER'])]);
                    $conn->executeStatement("INSERT INTO \"user\" (id,profile_id,state,password,email_verified,created_at,updated_at) VALUES (?,?,'active','pw',true,now(),now())", ["ouslogall$key", "oprlogall$key"]);
                    if ($dep !== null) {
                        $conn->executeStatement('INSERT INTO membership (user_id,department_id,role,is_primary) VALUES (?,?,?,false)', ["ouslogall$key", $dep, $role]);
                    }
                }
                $log = static function (string $table, string $id, string $at, string $action, string $type, ?string $dep, ?string $actor, ?string $target = null) use ($conn): void {
                    $conn->executeStatement("INSERT INTO $table (id,occurred_at,actor_user_id,actor_kind,action,subject_type,subject_id,related,department_id,target_user_id,changes) VALUES (?,?,?,'user',?,?,'x','[]',?,?,'{\"ua\":\"roh\"}')", [$id, $at, $actor, $action, $type, $dep, $target]);
                };
                // 23:30 UTC am 1. März ist in der Schweiz schon der 2. März
                $log('log_dep_material', 'mlg-1', '2027-03-01 10:00:00', 'material.created', 'material', self::DEP, 'ouslogallu');
                $log('log_dep_material', 'mlg-3', '2027-03-01 11:00:00', 'label_order.printed', 'label_order', self::DEP, 'ouslogallsa');
                $log('log_dep_activity', 'alg-1', '2027-03-01 23:30:00', 'activity.updated', 'activity', self::DEP, 'ouslogallmw');
                $log('log_dep_workshop', 'wlg-1', '2027-03-03 10:00:00', 'workshop.created', 'workshop_ticket', self::DEP, 'ouslogallmw');
                $log('log_dep_member', 'olg-1', '2027-03-04 10:00:00', 'member.role_changed', 'member', self::DEP, 'ouslogallmw', 'ouslogallu');
                $log('log_dep_material', 'mlg-2', '2027-03-04 11:00:00', 'material.created', 'material', self::OTHER, 'ouslogallx');
                $log('log_system_security', 'slg-1', '2027-03-05 10:00:00', 'login_success', 'user', self::DEP, 'ouslogallu', 'ouslogallu');
                foreach (['sml-1' => 'department.invite', 'sml-2' => 'security.new_device', 'sml-3' => 'auth.password_reset_code'] as $id => $kind) {
                    $conn->executeStatement("INSERT INTO log_system_mail (id,occurred_at,kind,recipient,subject,status,target_user_id,department_id) VALUES (?,'2027-03-06 10:00:00',?,'u@example.org','Betreff','sent','ouslogallu',?)", [$id, $kind, self::DEP]);
                }

                $controller = $container->get(LogController::class);
                $as = static function (string $user) use ($controller, $em): LogController {
                    $entity = $em->find(User::class, 'ouslogall' . $user);
                    self::assertInstanceOf(User::class, $entity);
                    $tokens = new TokenStorage();
                    $tokens->setToken(new UsernamePasswordToken($entity, 'main', $entity->getRoles()));
                    $locator = new Container();
                    $locator->set('security.token_storage', $tokens);
                    $controller->setContainer($locator);

                    return $controller;
                };
                $department = static fn (string $user, array $query = []): array => json_decode((string) $as($user)->department(self::DEP, new Request($query))->getContent(), true);
                $ids = static fn (array $page): array => array_column($page['items'], 'id');

                foreach (['mw' => 200, 'dc' => 200, 'sa' => 200, 'l1' => 403, 'u' => 403, 'x' => 403] as $user => $code) {
                    self::assertSame($code, $as($user)->department(self::DEP, new Request())->getStatusCode(), $user);
                }

                // Ohne Anmeldungen, persönliche Mails, Arbeit des Etikettenservice und fremde Departments
                $page = $department('mw');
                self::assertSame(['sml-1', 'olg-1', 'wlg-1', 'alg-1', 'mlg-1'], $ids($page));
                self::assertSame('mail', $page['items'][0]['area']);
                self::assertSame('Dept a', $page['names'][self::DEP]);

                self::assertSame(['mlg-1'], $ids($department('mw', ['area' => 'material'])));
                self::assertSame(['mlg-1'], $ids($department('mw', ['actor' => 'ouslogallu'])));
                self::assertSame(['wlg-1'], $ids($department('mw', ['action' => 'workshop.created'])));
                self::assertSame([], $ids($department('mw', ['area' => 'security'])));
                self::assertSame(['alg-1'], $ids($department('mw', ['from' => '2027-03-02', 'to' => '2027-03-02'])));
                self::assertSame(['mlg-1'], $ids($department('mw', ['to' => '2027-03-01'])));
                foreach ([['area' => 'x'], ['from' => '2027-02-30'], ['to' => 'gestern'], ['cursor' => 'kaputt']] as $bad) {
                    self::assertSame(400, $as('mw')->department(self::DEP, new Request($bad))->getStatusCode(), (string) json_encode($bad));
                }

                $seen = [];
                $cursor = null;
                do {
                    $page = $department('mw', array_filter(['limit' => '2', 'cursor' => $cursor]));
                    $seen = [...$seen, ...$ids($page)];
                    $cursor = $page['next_cursor'];
                } while ($cursor !== null);
                self::assertSame(['sml-1', 'olg-1', 'wlg-1', 'alg-1', 'mlg-1'], $seen);

                // «Meine Aktivitäten»: eigene Aktionen und was die Person betrifft, auch Anmeldungen und persönliche Mails
                $me = static fn (string $user): array => $ids(json_decode((string) $as($user)->me(new Request(['actor' => 'ouslogallmw']))->getContent(), true));
                self::assertSame(['sml-3', 'sml-2', 'sml-1', 'slg-1', 'olg-1', 'mlg-1'], $me('u'));
                $login = json_decode((string) $as('u')->me(new Request(['area' => 'security']))->getContent(), true)['items'];
                self::assertSame([['slg-1', []]], array_map(static fn (array $e): array => [$e['id'], $e['changes']], $login), 'ohne Rohdaten');
                self::assertSame(['mlg-2'], $me('x'));
                self::assertSame([], $me('l1'));
            } finally {
                $conn->rollBack();
            }
        }, GrossanlassStaffingIntegrationTest::url(), [LogService::class, LogController::class]);
    }
}
