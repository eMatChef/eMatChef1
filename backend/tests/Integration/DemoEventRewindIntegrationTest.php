<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\Department;
use App\Service\Clock\BusinessClock;
use App\Service\Demo\DemoEnvironmentGuard;
use App\Service\Demo\Reset\DemoEventContentPurger;
use App\Service\Demo\Scenario\DemoScenarioException;
use App\Service\Demo\Scenario\DemoScenarioKey;
use App\Service\Demo\Scenario\DemoScenarioRegistry;
use App\Service\Demo\Scenario\DemoScenarioRunner;
use App\Service\Demo\Scenario\DemoSeedLedger;
use App\Service\Demo\Scenario\DemoTimelineJump;
use App\Service\Media\MediaStorageService;
use App\Service\DevEnvironmentService;
use App\Tests\Wiring\FreshKernel;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Dotenv\Dotenv;

/**
 * Reset «leer bis T» des Events gegen eine ISOLIERTE Test-Datenbank (EMATCHEF_TEST_DB_URL; Name `val_*` oder `*_test`, nie `mvdb`).
 * Jeder Test läuft in einer äusseren Transaktion, die zurückgerollt wird.
 */
final class DemoEventRewindIntegrationTest extends TestCase
{
    private const CONTENT = [
        'wishes' => 'SELECT count(*) FROM activity_grossanlass_wish_line',
        'bauprojekte' => "SELECT count(*) FROM \"group\" g JOIN demo_seed_record r ON r.entity_id = g.id WHERE r.seed_key LIKE 'grossanlass-event:bauprojekt:%'",
        'places' => 'SELECT count(*) FROM department_grossanlass_place WHERE department_id = :d',
        'tasks' => 'SELECT count(*) FROM department_grossanlass_task WHERE department_id = :d',
        'inquiries' => 'SELECT count(*) FROM department_grossanlass_inquiry WHERE department_id = :d',
        'orders' => 'SELECT count(*) FROM activity_grossanlass_procurement_order',
        'tours' => 'SELECT count(*) FROM department_grossanlass_tour WHERE department_id = :d',
        'packs' => 'SELECT count(*) FROM department_grossanlass_pack WHERE department_id = :d',
        'codes' => "SELECT count(*) FROM public_code WHERE department_id = :d AND entity_type IN ('ga_place','ga_pack','storage_rack','storage_slot')",
        'helpers' => "SELECT count(*) FROM demo_seed_record WHERE seed_key LIKE 'grossanlass-event:helfer:%'",
        'availabilities' => 'SELECT count(*) FROM department_grossanlass_helper_availability WHERE department_id = :d',
        'needs' => 'SELECT count(*) FROM department_grossanlass_staffing_need WHERE department_id = :d',
        'assignments' => 'SELECT count(*) FROM department_grossanlass_staffing_assignment WHERE department_id = :d',
        'screens' => 'SELECT count(*) FROM department_display_screen WHERE department_id = :d',
        'revisions' => 'SELECT count(*) FROM department_display_layout_revision r JOIN department_display_screen s ON s.id = r.screen_id WHERE s.department_id = :d',
        'accepted' => "SELECT count(*) FROM activity_grossanlass_wish_line WHERE status = 'accepted'",
        'catalog_groups' => "SELECT count(*) FROM demo_seed_record WHERE seed_key LIKE 'grossanlass-event:group:%'",
        'memberships' => 'SELECT count(*) FROM membership WHERE department_id = :d',
    ];

    /** @param callable(object, EntityManagerInterface, Connection, string, callable(string): array<string, int>): void $test */
    private function withEvent(callable $test): void
    {
        $url = getenv('EMATCHEF_TEST_DB_URL') ?: '';
        if ($url === '') {
            self::markTestSkipped('EMATCHEF_TEST_DB_URL nicht gesetzt (Integrationstest gegen isolierte DB).');
        }
        $dbName = ltrim((string) parse_url($url, PHP_URL_PATH), '/');
        if (!preg_match('/^val_|_test$/', $dbName) || $dbName === 'mvdb') {
            self::fail('Unsicherer Datenbankname: ' . $dbName);
        }
        $_ENV['DATABASE_URL'] = $_SERVER['DATABASE_URL'] = $url;
        (new Dotenv())->usePutenv(false)->loadEnv(dirname(__DIR__, 2) . '/.env', 'APP_ENV', 'test', ['test']);
        $_ENV['DATABASE_URL'] = $_SERVER['DATABASE_URL'] = $url;

        FreshKernel::run(function ($kernel) use ($test): void {
            $c = $kernel->getContainer();
            /** @var EntityManagerInterface $em */
            $em = $c->get('doctrine')->getManager();
            $conn = $em->getConnection();
            $conn->setNestTransactionsWithSavepoints(true);
            $conn->beginTransaction();
            try {
                $registry = $c->get(DemoScenarioRegistry::class);
                $runner = $c->get(DemoScenarioRunner::class);
                foreach ([DemoScenarioKey::MATERIALVERWALTUNG, DemoScenarioKey::GROSSANLASS_EVENT] as $key) {
                    $runner->sync($registry->get($key));
                    $em->clear();
                }
                $deptId = (string) $conn->fetchOne("SELECT id FROM department WHERE demo_scenario_key = 'grossanlass-event'");
                $counts = static function (string $unused = '') use ($conn, $deptId): array {
                    $out = [];
                    foreach (self::CONTENT as $name => $sql) {
                        $out[$name] = (int) $conn->fetchOne($sql, str_contains($sql, ':d') ? ['d' => $deptId] : []);
                    }

                    return $out;
                };
                $test($c, $em, $conn, $deptId, $counts);
            } finally {
                $conn->rollBack();
                $em->clear();
            }
        }, $url, [DemoScenarioRunner::class, DemoScenarioRegistry::class, DemoSeedLedger::class, BusinessClock::class, DemoTimelineJump::class, DemoEventContentPurger::class, MediaStorageService::class]);
    }

    private function jump(object $c, EntityManagerInterface $em, string $deptId, string $at, bool $confirm): array
    {
        $em->clear();
        $department = $em->find(Department::class, $deptId);
        $result = $c->get(DemoTimelineJump::class)->jump($department, new \DateTimeImmutable($at), $confirm);
        $em->clear();
        if ($result['status'] === 'none') {
            return $result;
        }
        $department = $em->find(Department::class, $deptId);
        $c->get(BusinessClock::class)->travelTo($department, new \DateTimeImmutable($at));
        $em->flush();
        $em->clear();

        return $result;
    }

    public function testRewindEmptiesLaterStepsAndReplayingForwardRestoresTheSameState(): void
    {
        $this->withEvent(function ($c, EntityManagerInterface $em, Connection $conn, string $deptId, callable $counts): void {
            $this->jump($c, $em, $deptId, '2027-12-31T00:00:00', false);
            $full = $counts();
            self::assertGreaterThan(0, $full['wishes']);
            self::assertGreaterThan(0, $full['packs']);
            self::assertGreaterThan(0, $full['tours']);
            self::assertSame([3, 3, 1, 2], [$full['helpers'], $full['availabilities'], $full['needs'], $full['assignments']]);

            // Eine Benachrichtigung (Inbox) im Department ist abgeleiteter Inhalt und blockiert den Rückwärtssprung nicht.
            $conn->executeStatement("INSERT INTO inbox_message (id, department_id, category, type, recipient_scope, payload, created_at) VALUES ('imtestrewind00000001', ?, 'info', 'test', 'department', '{}', now())", [$deptId]);

            // Ein erzeugter Bericht (Zeile und Datei) ist abgeleiteter Inhalt: der Rückwärtssprung entfernt beides.
            $media = $c->get(MediaStorageService::class);
            $reportDir = $media->resolveContextDir(MediaStorageService::CONTEXT_GROSSANLASS_REPORT, $deptId, 'rewindtest');
            @mkdir($reportDir, 0775, true);
            file_put_contents($reportDir . '/bericht.pdf', '%PDF-test');
            $conn->executeStatement("INSERT INTO department_grossanlass_report_file (id, department_id, series, kind, scope, version, filename, original_filename, bytes, created_at) VALUES ('grvtestrewind0000001', ?, 'rewindtest', 'final', 'all', 1, 'bericht.pdf', 'bericht.pdf', 9, now())", [$deptId]);

            // Rückwärts ohne Bestätigung ändert nichts.
            $before = $counts();
            self::assertSame('confirm', $this->jump($c, $em, $deptId, '2027-01-12T09:00:00', false)['status']);
            self::assertSame($before, $counts());

            // Mit Bestätigung: nur die Struktur und der erste Schritt (Bauaufträge und Orte) sind da.
            self::assertSame('done', $this->jump($c, $em, $deptId, '2027-01-12T09:00:00', true)['status']);
            $early = $counts();
            self::assertGreaterThan(0, $early['bauprojekte']);
            self::assertGreaterThan(0, $early['places']);
            self::assertSame(0, $early['wishes']);
            self::assertSame(0, $early['tasks']);
            self::assertSame(0, $early['inquiries']);
            self::assertSame(0, $early['packs']);
            self::assertSame([0, 0, 0, 0], [$early['helpers'], $early['availabilities'], $early['needs'], $early['assignments']]);
            self::assertSame(0, $early['accepted']);
            self::assertSame([0, 0], [$early['screens'], $early['revisions']]);
            self::assertSame(0, (int) $conn->fetchOne('SELECT count(*) FROM inbox_message WHERE department_id = ?', [$deptId]));
            self::assertSame(0, (int) $conn->fetchOne('SELECT count(*) FROM department_grossanlass_report_file WHERE department_id = ?', [$deptId]));
            self::assertFileDoesNotExist($reportDir . '/bericht.pdf');
            self::assertSame($full['catalog_groups'], $early['catalog_groups']);
            self::assertSame($full['memberships'], $early['memberships']);

            // Am 5. März gibt es Wünsche, Aufgaben und die ersten Anfragen, aber noch keine Bestellung und keinen Aufbau.
            $this->jump($c, $em, $deptId, '2027-03-05T00:00:00', false);
            $march = $counts();
            self::assertGreaterThan(0, $march['wishes']);
            self::assertGreaterThan(0, $march['tasks']);
            self::assertGreaterThan(0, $march['inquiries']);
            self::assertSame(0, $march['orders']);
            self::assertSame(0, $march['packs']);

            // Mitte März: Helfer und Verfügbarkeit sind im Pool, aber noch kein Bedarf und keine Zuteilung.
            $this->jump($c, $em, $deptId, '2027-03-10T00:00:00', false);
            $pool = $counts();
            self::assertSame([3, 3, 0, 0], [$pool['helpers'], $pool['availabilities'], $pool['needs'], $pool['assignments']]);

            // Mitte März stehen zwei veröffentlichte Infoscreens (Materiallager, Baubüro), am Ende vier.
            $this->jump($c, $em, $deptId, '2027-03-10T00:00:00', false);
            self::assertSame([2, 2], [$counts()['screens'], $counts()['revisions']]);
            self::assertSame([4, 4], [$full['screens'], $full['revisions']]);

            // Nach dem 12. März hat der Materialwart die ersten Wünsche angenommen, nach dem 26. März weitere.
            $this->jump($c, $em, $deptId, '2027-03-13T00:00:00', false);
            $firstAccepted = $counts()['accepted'];
            self::assertGreaterThan(0, $firstAccepted);
            self::assertLessThan($full['accepted'], $firstAccepted);

            // Vorwärts bis zum Ende ergibt wieder den vollen Stand.
            $this->jump($c, $em, $deptId, '2027-12-31T00:00:00', false);
            self::assertSame($full, $counts());
        });
    }

    public function testPurgeIsBlockedByUnclassifiedDataAndLeavesEverythingUntouched(): void
    {
        $this->withEvent(function ($c, EntityManagerInterface $em, Connection $conn, string $deptId, callable $counts): void {
            $this->jump($c, $em, $deptId, '2027-12-31T00:00:00', false);
            $full = $counts();
            // Eine Beitrittsanfrage ist weder Grundausstattung noch Inhalt der Zeitleiste: der Reset muss abbrechen.
            $conn->executeStatement("INSERT INTO join_request (id, department_id, user_id, status, created_at, updated_at) SELECT 'jrtestblock0000000000001', ?, (SELECT id FROM \"user\" LIMIT 1), 'pending', now(), now()", [$deptId]);
            $em->clear();
            try {
                $c->get(DemoTimelineJump::class)->jump($em->find(Department::class, $deptId), new \DateTimeImmutable('2027-01-12T09:00:00'), true);
                self::fail('Der Rückwärtssprung hätte blockieren müssen.');
            } catch (DemoScenarioException $e) {
                self::assertStringContainsString('nichts wurde gelöscht', $e->getMessage());
                self::assertStringContainsString('join_request', $e->getMessage());
            }
            self::assertSame($full, $counts());
        });
    }

    public function testPurgeRefusesStagingAndProduction(): void
    {
        $this->withEvent(function ($c, EntityManagerInterface $em, Connection $conn, string $deptId, callable $counts): void {
            $full = $counts();
            $kernel = $c->get('kernel');
            foreach (['staging', 'production'] as $env) {
                $purger = new DemoEventContentPurger($em, new DemoEnvironmentGuard($kernel, new DevEnvironmentService($kernel), $env, true));
                try {
                    $purger->purge($em->find(Department::class, $deptId));
                    self::fail('Umgebung «' . $env . '» hätte verweigert werden müssen.');
                } catch (DemoScenarioException) {
                }
            }
            self::assertSame($full, $counts());
        });
    }

    public function testEveryDepartmentScopedTableWithRowsInTheEventIsClassified(): void
    {
        $this->withEvent(function ($c, EntityManagerInterface $em, Connection $conn, string $deptId): void {
            $this->jump($c, $em, $deptId, '2027-12-31T00:00:00', false);
            // Nach einem vollen Seed darf nichts blockieren: alle Tabellen mit Zeilen sind eingeordnet.
            self::assertSame([], $c->get(DemoEventContentPurger::class)->blockers($deptId));
        });
    }
}
