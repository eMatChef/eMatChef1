<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Controller\DepartmentController;
use App\Entity\User;
use App\Tests\Wiring\FreshKernel;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

/**
 * Superadmin im Department nur über Mitgliedschaft (Issue #491, knowledge/06_development/04): Selbsteintrag nur ohne
 * `mw`/`dc` und nur als `mw`/`dc`, Eintrag durch `mw`, Sichtbarkeit in der Mitgliederliste, Schutz des Kontos.
 * Ruft den Controller direkt auf; läuft nur mit EMATCHEF_TEST_DB_URL, jeder Test endet mit Rollback.
 */
final class DepartmentSuperadminMembershipIntegrationTest extends TestCase
{
    private const WITH_MW = 'deptsam00001';
    private const NO_MW = 'deptsam00002';
    private const SA = 'usam0000sadm';
    private const MW = 'usam000000mw';
    private const U = 'usam0000000u';

    /** @param callable(DepartmentController, \Closure(string): void, Connection): void $test */
    private function withController(callable $test): void
    {
        FreshKernel::run(function ($kernel) use ($test): void {
            $c = $kernel->getContainer();
            /** @var EntityManagerInterface $em */
            $em = $c->get('doctrine')->getManager();
            $conn = $em->getConnection();
            $conn->setNestTransactionsWithSavepoints(true);
            $conn->beginTransaction();
            try {
                self::seed($conn);
                $em->clear();
                $controller = $c->get(DepartmentController::class);
                $as = function (string $userId) use ($em, $controller): void {
                    $em->clear();
                    $user = $em->find(User::class, $userId);
                    self::assertInstanceOf(User::class, $user);
                    $tokens = new TokenStorage();
                    $tokens->setToken(new UsernamePasswordToken($user, 'main', $user->getRoles()));
                    $container = new Container();
                    $container->set('security.token_storage', $tokens);
                    $controller->setContainer($container);
                };
                $test($controller, $as, $conn);
            } finally {
                $conn->rollBack();
            }
        }, GrossanlassStaffingIntegrationTest::url(), [DepartmentController::class]);
    }

    private static function seed(Connection $conn): void
    {
        $conn->executeStatement("INSERT INTO organisation (id,name,created_at,updated_at) VALUES ('orgsam000001','Org',now(),now())");
        foreach ([self::WITH_MW, self::NO_MW] as $id) {
            $conn->executeStatement('INSERT INTO department (id,organisation_id,name,created_at,updated_at,demo_mode,is_grossanlass) VALUES (?,?,?,now(),now(),false,false)', [$id, 'orgsam000001', 'Dept ' . $id]);
        }
        foreach ([self::SA => '["ROLE_USER","ROLE_SUPERADMIN"]', self::MW => '["ROLE_USER"]', self::U => '["ROLE_USER"]'] as $uid => $roles) {
            $pid = 'psam' . substr($uid, 4);
            $conn->executeStatement("INSERT INTO profile (id,email,first_name,last_name,nickname,roles,created_at,updated_at) VALUES (?,?,'T','T','T',?,now(),now())", [$pid, "$uid@example.org", $roles]);
            $conn->executeStatement("INSERT INTO \"user\" (id,profile_id,state,password,email_verified,created_at,updated_at) VALUES (?,?,'active','pw',true,now(),now())", [$uid, $pid]);
        }
        $conn->executeStatement('INSERT INTO membership (user_id,department_id,role,is_primary) VALUES (?,?,?,false), (?,?,?,false)', [self::MW, self::WITH_MW, 'dep-mw', self::U, self::NO_MW, 'dep-u']);
    }

    /** @param array<string, mixed> $data */
    private static function json(array $data): Request
    {
        return new Request([], [], [], [], [], [], (string) json_encode($data));
    }

    /** @return list<string> */
    private static function memberIds(JsonResponse $response): array
    {
        self::assertSame(200, $response->getStatusCode(), (string) $response->getContent());

        return array_map(static fn (array $m): string => (string) $m['user_id'], json_decode((string) $response->getContent(), true));
    }

    public function testSuperadminMayNotGrantHimselfWhenTheDepartmentHasAnMw(): void
    {
        $this->withController(function (DepartmentController $c, \Closure $as): void {
            $as(self::SA);
            foreach (['dep-mw', 'dep-dc', 'dep-u'] as $role) {
                self::assertSame(403, $c->addMember(self::WITH_MW, self::json(['user_id' => self::SA, 'role' => $role]))->getStatusCode(), $role);
            }
            // Andere eintragen bleibt Struktur- und Mitgliederrecht.
            self::assertSame(201, $c->addMember(self::WITH_MW, self::json(['user_id' => self::U, 'role' => 'dep-u']))->getStatusCode());
        });
    }

    public function testSuperadminMayGrantHimselfOnlyMwOrDcWhenTheDepartmentHasNone(): void
    {
        $this->withController(function (DepartmentController $c, \Closure $as): void {
            $as(self::SA);
            self::assertSame(403, $c->addMember(self::NO_MW, self::json(['user_id' => self::SA, 'role' => 'dep-u']))->getStatusCode());
            self::assertSame(201, $c->addMember(self::NO_MW, self::json(['user_id' => self::SA, 'role' => 'dep-mw']))->getStatusCode());
            self::assertContains(self::SA, self::memberIds($c->listMembers(self::NO_MW)));
        });
    }

    public function testMwEntersTheSuperadminWhoThenAppearsInTheMemberListAndStaysProtected(): void
    {
        $this->withController(function (DepartmentController $c, \Closure $as): void {
            $as(self::MW);
            self::assertSame(201, $c->addMember(self::WITH_MW, self::json(['user_id' => self::SA, 'role' => 'dep-u']))->getStatusCode());
            self::assertContains(self::SA, self::memberIds($c->listMembers(self::WITH_MW)));

            $as(self::MW);
            self::assertSame(403, $c->updateMemberProfile(self::WITH_MW, self::SA, self::json(['first_name' => 'X']))->getStatusCode());
            self::assertSame(403, $c->sendMemberPasswordReset(self::WITH_MW, self::SA)->getStatusCode());

            // Sich selbst hochstufen geht nicht, solange das Department einen mw hat.
            $as(self::SA);
            foreach (['dep-mw', 'dep-dc'] as $role) {
                self::assertSame(403, $c->updateMember(self::WITH_MW, self::SA, self::json(['role' => $role]))->getStatusCode(), $role);
            }
        });
    }
}
