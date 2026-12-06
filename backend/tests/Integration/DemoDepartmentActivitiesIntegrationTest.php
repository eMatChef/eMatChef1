<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\Activity;
use App\Service\Demo\DemoStableCodes;
use App\Service\Demo\Scenario\DemoScenarioKey;
use App\Service\Demo\Scenario\DemoScenarioRegistry;
use App\Service\Demo\Scenario\DemoScenarioRunner;
use App\Tests\Wiring\FreshKernel;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Dotenv\Dotenv;

/** Beispiel-Aktivitäten des normalen Demo-Departments: je Typ und Status eine (ISOLIERTE Test-Datenbank, äussere Transaktion). */
final class DemoDepartmentActivitiesIntegrationTest extends TestCase
{
    public function testEveryTypeAndStatusHasOneStableExampleAndSyncIsIdempotent(): void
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

        FreshKernel::run(function ($kernel): void {
            $c = $kernel->getContainer();
            /** @var EntityManagerInterface $em */
            $em = $c->get('doctrine')->getManager();
            /** @var Connection $conn */
            $conn = $em->getConnection();
            $conn->setNestTransactionsWithSavepoints(true);
            $conn->beginTransaction();
            try {
                $registry = $c->get(DemoScenarioRegistry::class);
                $runner = $c->get(DemoScenarioRunner::class);
                $scenario = $registry->get(DemoScenarioKey::MATERIALVERWALTUNG);
                $first = $runner->sync($scenario);
                $em->clear();
                $dept = (string) $conn->fetchOne("SELECT id FROM department WHERE demo_scenario_key = 'materialverwaltung'");

                $rows = $conn->fetchAllAssociative("SELECT type, status FROM activity WHERE department_id = ? AND type IN ('activity','external','camp','event') ORDER BY type, status", [$dept]);
                self::assertCount(44, $rows);
                $expected = [];
                foreach (['activity', 'external', 'camp', 'event'] as $type) {
                    foreach (Activity::ALL_STATUSES as $status) {
                        if (!Activity::usesLogisticsWorkflow($type) && \in_array($status, ['transport_out', 'transport_back'], true)) {
                            continue;
                        }
                        $expected[] = ['type' => $type, 'status' => $status];
                    }
                }
                usort($expected, static fn (array $a, array $b): int => [$a['type'], $a['status']] <=> [$b['type'], $b['status']]);
                self::assertSame($expected, $rows);

                // Feste QR-Codes aus Szenario und Seed-Schlüssel
                $code = (string) $conn->fetchOne("SELECT pc.public_code FROM public_code pc JOIN activity a ON a.id = pc.entity_id WHERE pc.entity_type = 'activity' AND a.type = 'event' AND a.status = 'at_event' AND a.department_id = ?", [$dept]);
                self::assertSame(DemoStableCodes::code('materialverwaltung', 'materialverwaltung:aktivitaet:event:at_event'), $code);

                // Zeitstempel passen zum Zustand
                $done = $conn->fetchAssociative("SELECT submitted_at, approved_at, issued_at, returned_at, completed_at FROM activity WHERE department_id = ? AND type = 'activity' AND status = 'completed'", [$dept]);
                self::assertNotNull($done['completed_at']);
                self::assertNotNull($done['returned_at']);
                $draft = $conn->fetchAssociative("SELECT submitted_at, approved_at, issued_at, returned_at, completed_at FROM activity WHERE department_id = ? AND type = 'activity' AND status = 'draft'", [$dept]);
                self::assertSame([null, null, null, null, null], array_values($draft));

                // Infoscreens des Departments: zwei mit veröffentlichtem Layout (Vorlagen dep_activities, dep_workshop), «Übersicht» klassisch
                self::assertEqualsCanonicalizing(['Aktivitäten', 'Übersicht', 'Werkstatt'], $conn->fetchFirstColumn('SELECT name FROM department_display_screen WHERE department_id = ?', [$dept]));
                self::assertSame(1, (int) $conn->fetchOne("SELECT count(*) FROM department_display_screen WHERE department_id = ? AND show_workshop = true AND show_activities = false", [$dept]));

                self::assertSame(2, (int) $conn->fetchOne('SELECT count(*) FROM department_display_layout_revision r JOIN department_display_screen s ON s.id = r.screen_id WHERE s.department_id = ?', [$dept]));

                // Wiederholter Sync: nichts Neues, keine Meldungen; verify sauber
                $before = (int) $conn->fetchOne('SELECT count(*) FROM demo_seed_record');
                $again = $runner->sync($scenario);
                self::assertSame($before, (int) $conn->fetchOne('SELECT count(*) FROM demo_seed_record'));
                self::assertSame(0, $again->created);
                self::assertSame([], $again->notes);
                self::assertSame([], $runner->verify($scenario));
                self::assertNotNull($first);
            } finally {
                $conn->rollBack();
                $em->clear();
            }
        }, $url, [DemoScenarioRunner::class, DemoScenarioRegistry::class]);
    }
}
