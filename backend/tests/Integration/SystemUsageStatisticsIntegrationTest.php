<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Service\SystemMonitoring\MonitoringRange;
use App\Service\SystemMonitoring\SystemUsageStatistics;
use App\Tests\Wiring\FreshKernel;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Dotenv\Dotenv;

/** Läuft nur mit EMATCHEF_TEST_DB_URL (isolierte DB, Name `val_…` oder `…_test`), in zurückgerollter Transaktion. */
final class SystemUsageStatisticsIntegrationTest extends TestCase
{
    public function testCountsUsersDepartmentsMaterialAndMail(): void
    {
        $url = getenv('EMATCHEF_TEST_DB_URL') ?: '';
        if ($url === '') {
            self::markTestSkipped('EMATCHEF_TEST_DB_URL nicht gesetzt.');
        }
        $dbName = ltrim((string) parse_url($url, PHP_URL_PATH), '/');
        if (!preg_match('/^val_|_test$/', $dbName) || $dbName === 'mvdb') {
            self::fail('Unsicherer Datenbankname: ' . $dbName);
        }
        $_ENV['DATABASE_URL'] = $_SERVER['DATABASE_URL'] = $url;
        (new Dotenv())->usePutenv(false)->loadEnv(dirname(__DIR__, 2) . '/.env', 'APP_ENV', 'test', ['test']);
        $_ENV['DATABASE_URL'] = $_SERVER['DATABASE_URL'] = $url;

        FreshKernel::run(function ($kernel): void {
            /** @var EntityManagerInterface $em */
            $em = $kernel->getContainer()->get('doctrine')->getManager();
            $conn = $em->getConnection();
            $conn->beginTransaction();
            try {
                $range = MonitoringRange::fromRequest('1h', null, null, time());
                $before = (new SystemUsageStatistics($em, new ArrayAdapter()))->usage($range);

                $conn->executeStatement('SET LOCAL session_replication_role = replica'); // Fremdschlüssel für die Fixture aus
                $conn->executeStatement("INSERT INTO department (id, organisation_id, name, archived_at, created_at, updated_at) VALUES ('dep_mon_1', 'org', 'Monitoring Test', NULL, now(), now()), ('dep_mon_2', 'org', 'Archiviert', now(), now(), now())");
                $conn->executeStatement("INSERT INTO membership (user_id, department_id, role) VALUES ('u1', 'dep_mon_1', 'mw'), ('u2', 'dep_mon_1', 'l')");
                $values = [];
                for ($i = 0; $i < 1000; ++$i) {
                    $values[] = "('mat_mon_$i', 'dep_mon_1', 'M$i', " . ($i === 0 ? 'now()' : 'NULL') . ', now(), now())';
                }
                $conn->executeStatement('INSERT INTO material_item (id, department_id, name, deleted_at, created_at, updated_at) VALUES ' . implode(',', $values));
                $conn->executeStatement("INSERT INTO material_batch (id, material_item_id, acquired_on, qty, created_at) VALUES ('bat_mon_1', 'mat_mon_1', now(), 5, now())");
                // Dieselbe Person mit zwei Sitzungen zählt einmal; widerrufene und alte Sitzungen zählen nicht als aktiv.
                foreach ([['u1', 1, 'NULL'], ['u1', 2, 'NULL'], ['u2', 1, 'now()'], ['u3', 20, 'NULL']] as [$user, $minutes, $revoked]) {
                    $conn->executeStatement("INSERT INTO user_session (id, user_id, auth_method, created_at, last_seen_at, revoked_at) VALUES (gen_random_uuid(), '$user', 'password', now() AT TIME ZONE 'UTC' - interval '30 minutes', now() AT TIME ZONE 'UTC' - interval '$minutes minutes', $revoked)");
                }
                foreach ([['sent', 5], ['failed', 6], ['failed', 120]] as $i => [$status, $minutes]) {
                    $conn->executeStatement("INSERT INTO log_system_mail (id, occurred_at, kind, recipient, subject, status) VALUES ('mail_mon_$i', now() AT TIME ZONE 'UTC' - interval '$minutes minutes', 'mon_test', 'geheim@example.test', 'x', '$status')");
                }

                $statistics = new SystemUsageStatistics($em, new ArrayAdapter());
                $after = $statistics->usage($range);
                self::assertSame($before['departments'] + 1, $after['departments']);
                self::assertSame($before['active_users'] + 1, $after['active_users']);
                self::assertSame($before['period']['logins'] + 4, $after['period']['logins']);
                self::assertSame($before['period']['users'] + 3, $after['period']['users']);
                self::assertSame($before['inventory']['materials'] + 999, $after['inventory']['materials']);
                self::assertSame($before['inventory']['batches'] + 1, $after['inventory']['batches']);

                $row = array_column($after['by_department']['rows'], null, 'name')['Monitoring Test'];
                self::assertSame(['name' => 'Monitoring Test', 'members' => 2, 'materials' => 999, 'batches' => 1, 'codes' => 0], $row);
                self::assertArrayNotHasKey('Archiviert', array_column($after['by_department']['rows'], null, 'name'));

                $mail = $statistics->mail($range);
                $row = array_column($mail['rows'], null, 'kind')['mon_test'];
                self::assertSame([1, 1], [$row['sent'], $row['failed']]);
                self::assertEqualsWithDelta(time() - 360, $row['last_failed_at'], 60);
                self::assertStringNotContainsString('geheim', (string) json_encode($mail));
            } finally {
                $conn->rollBack();
            }
        }, $url, [SystemUsageStatistics::class]);
    }
}
