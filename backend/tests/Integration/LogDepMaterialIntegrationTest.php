<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Controller\LogController;
use App\Entity\User;
use App\Service\Log\LogService;
use App\Tests\Wiring\FreshKernel;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

/**
 * Verlauf aus log_dep_material (knowledge/02_core/11_Protokoll-und-Verlauf.md): Treffer über Hauptobjekt und `related`,
 * neueste zuerst, Seiten per Cursor; die API zeigt den Verlauf nur Mitgliedern des Departments. Läuft nur mit EMATCHEF_TEST_DB_URL, endet mit Rollback.
 */
final class LogDepMaterialIntegrationTest extends TestCase
{
    private const DEP = 'odplogtest000000000a';
    private const MAT = 'mitlogtest000000000a';
    private const BATCH = 'mbalogtest000000000a';

    public function testSubjectAndRelatedEntriesArePagedNewestFirst(): void
    {
        FreshKernel::run(function ($kernel): void {
            /** @var EntityManagerInterface $em */
            $em = $kernel->getContainer()->get('doctrine')->getManager();
            $conn = $em->getConnection();
            $conn->beginTransaction();
            try {
                self::seed($conn);
                /** @var LogService $logs */
                $logs = $kernel->getContainer()->get(LogService::class);

                $first = $logs->forSubject('material', self::MAT, self::DEP, null, 2);
                self::assertSame(['mlg3', 'mlg2'], array_column($first['items'], 'id'));
                self::assertNotNull($first['next_cursor']);
                $second = $logs->forSubject('material', self::MAT, self::DEP, $first['next_cursor'], 2);
                self::assertSame(['mlg1'], array_column($second['items'], 'id'));
                self::assertNull($second['next_cursor']);

                // Charge: nur Einträge mit ihr in `related`, im selben Department
                $batch = $logs->forSubject('batch', self::BATCH, self::DEP, null);
                self::assertSame(['mlg2'], array_column($batch['items'], 'id'));
                self::assertSame(['qty' => ['old' => 1, 'new' => 2]], $batch['items'][0]['changes']);
                self::assertSame('batch.updated', $batch['items'][0]['action']);
                self::assertSame([], $logs->forSubject('batch', self::BATCH, 'odpother00000000000a', null)['items']);
            } finally {
                $conn->rollBack();
            }
        }, GrossanlassStaffingIntegrationTest::url(), [LogService::class]);
    }

    public function testApiShowsHistoryOnlyToDepartmentMembers(): void
    {
        FreshKernel::run(function ($kernel): void {
            /** @var EntityManagerInterface $em */
            $em = $kernel->getContainer()->get('doctrine')->getManager();
            $conn = $em->getConnection();
            $conn->beginTransaction();
            try {
                self::seed($conn);
                $conn->executeStatement("INSERT INTO organisation (id,name,created_at,updated_at) VALUES ('orglogtest000000000a','Org',now(),now())");
                $conn->executeStatement("INSERT INTO department (id,organisation_id,name,created_at,updated_at,demo_mode,is_grossanlass) VALUES (?,'orglogtest000000000a','Dept',now(),now(),false,false)", [self::DEP]);
                $conn->executeStatement("INSERT INTO material_item (id,department_id,name,created_at,updated_at) VALUES (?,?,'Zelt',now(),now())", [self::MAT, self::DEP]);
                foreach (['ouslogmember0000000a', 'ouslogstranger00000a'] as $uid) {
                    $pid = 'opr' . substr($uid, 3);
                    $conn->executeStatement("INSERT INTO profile (id,email,first_name,last_name,roles,created_at,updated_at) VALUES (?,?,'T','T','[\"ROLE_USER\"]',now(),now())", [$pid, "$uid@example.org"]);
                    $conn->executeStatement("INSERT INTO \"user\" (id,profile_id,state,password,email_verified,created_at,updated_at) VALUES (?,?,'active','pw',true,now(),now())", [$uid, $pid]);
                }
                $conn->executeStatement("INSERT INTO membership (user_id,department_id,role,is_primary) VALUES ('ouslogmember0000000a',?,'dep-u',false)", [self::DEP]);

                $controller = $kernel->getContainer()->get(LogController::class);
                $as = static function (string $userId) use ($em, $controller): void {
                    $em->clear();
                    $user = $em->find(User::class, $userId);
                    self::assertInstanceOf(User::class, $user);
                    $tokens = new TokenStorage();
                    $tokens->setToken(new UsernamePasswordToken($user, 'main', $user->getRoles()));
                    $container = new Container();
                    $container->set('security.token_storage', $tokens);
                    $controller->setContainer($container);
                };
                $get = static fn (string $subject) => $controller->list(new Request(['subject' => $subject]));

                $as('ouslogmember0000000a');
                $ok = $get('material:' . self::MAT);
                self::assertSame(200, $ok->getStatusCode(), (string) $ok->getContent());
                self::assertCount(3, json_decode((string) $ok->getContent(), true)['items']);
                self::assertSame(404, $get('material:mitunknown0000000000')->getStatusCode());
                self::assertSame(400, $get('activity:x')->getStatusCode());

                $as('ouslogstranger00000a');
                self::assertSame(403, $get('material:' . self::MAT)->getStatusCode());
            } finally {
                $conn->rollBack();
            }
        }, GrossanlassStaffingIntegrationTest::url(), [LogController::class]);
    }

    private static function seed(Connection $conn): void
    {
        $rows = [
            ['mlg1', '2026-01-01 10:00:00', 'material.created', '[]', '{}'],
            ['mlg2', '2026-01-02 10:00:00', 'batch.updated', '[{"type":"batch","id":"' . self::BATCH . '"}]', '{"qty":{"old":1,"new":2}}'],
            ['mlg3', '2026-01-03 10:00:00', 'material.updated', '[]', '{}'],
        ];
        foreach ($rows as [$id, $at, $action, $related, $changes]) {
            $conn->executeStatement(
                "INSERT INTO log_dep_material (id, occurred_at, actor_kind, action, subject_type, subject_id, related, department_id, changes) VALUES (?, ?, 'system', ?, 'material', ?, ?::jsonb, ?, ?::json)",
                [$id, $at, $action, self::MAT, $related, self::DEP, $changes],
            );
        }
    }
}
