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

                // Inventar: Material samt Bestand, Kombos, Lager und Reservationen an den Planungs-Zuständen
                $inv = json_decode((string) file_get_contents(dirname(__DIR__, 2) . '/data/seeds/dev-demo/department-inventory.json'), true);
                self::assertSame(\count($inv['materials']) + \count($inv['combos']), (int) $conn->fetchOne('SELECT count(*) FROM material_item WHERE department_id = ?', [$dept]));
                self::assertSame(2, (int) $conn->fetchOne("SELECT count(*) FROM material_item WHERE department_id = ? AND material_type = 'virtual_combo'", [$dept]));
                self::assertSame(\count(array_filter($inv['materials'], static fn (array $m): bool => $m['food'] ?? false)), (int) $conn->fetchOne('SELECT count(*) FROM material_item WHERE department_id = ? AND is_food = true', [$dept]));
                self::assertSame(8, (int) $conn->fetchOne("SELECT count(*) FROM material_batch b JOIN material_item m ON m.id = b.material_item_id WHERE m.department_id = ? AND m.name = 'Spatz-Zelt 4 Personen' AND b.serial_number IS NOT NULL AND b.slot_id IS NOT NULL", [$dept]));
                self::assertSame(2, (int) $conn->fetchOne("SELECT count(*) FROM material_batch b JOIN material_item m ON m.id = b.material_item_id WHERE m.department_id = ? AND b.status = 'defect'", [$dept]));
                self::assertSame(\count($inv['reservations']['camp']), (int) $conn->fetchOne("SELECT count(*) FROM activity_item i JOIN activity a ON a.id = i.activity_id WHERE a.department_id = ? AND a.type = 'camp' AND a.status = 'approved' AND i.status = 'confirmed'", [$dept]));
                self::assertSame(0, (int) $conn->fetchOne("SELECT count(*) FROM activity_item i JOIN activity a ON a.id = i.activity_id WHERE a.department_id = ? AND a.status NOT IN ('draft','submitted','approved')", [$dept]));
                self::assertSame(\count($inv['reservations']['camp']), (int) $conn->fetchOne("SELECT item_count FROM activity WHERE department_id = ? AND type = 'camp' AND status = 'draft'", [$dept]));
                $materialCode = (string) $conn->fetchOne("SELECT pc.public_code FROM public_code pc JOIN material_item m ON m.id = pc.entity_id WHERE pc.entity_type = 'material' AND m.name = 'Kühlbox 50 l' AND m.department_id = ?", [$dept]);
                self::assertSame(DemoStableCodes::code('materialverwaltung', 'materialverwaltung:inventar:material:kuehlbox'), $materialCode);

                // Kontakte und Aufgaben
                self::assertSame(\count($inv['contacts']), (int) $conn->fetchOne("SELECT count(*) FROM address WHERE department_id = ? AND type <> 'storage'", [$dept]));
                self::assertSame('Outdoor Lager AG', $conn->fetchOne("SELECT a.name FROM material_batch b JOIN address a ON a.id = b.supplier_id WHERE b.serial_number = 'SP-01' AND a.department_id = ?", [$dept]));
                self::assertEqualsCanonicalizing(['open', 'in_progress', 'completed'], $conn->fetchFirstColumn('SELECT status FROM inventory_task WHERE department_id = ?', [$dept]));
                $kueche = json_decode((string) $conn->fetchOne("SELECT lines_json FROM inventory_task WHERE department_id = ? AND status = 'in_progress'", [$dept]), true)['lines'];
                self::assertSame(['expected' => 20, 'counted' => 18], ['expected' => $kueche[3]['expected_qty'], 'counted' => $kueche[3]['counted_qty']]);
                self::assertArrayNotHasKey('counted_qty', $kueche[4]);
                self::assertSame(\count($inv['printTasks']), (int) $conn->fetchOne("SELECT count(*) FROM print_task_item WHERE department_id = ? AND status = 'pending' AND public_url LIKE '%/' || public_code", [$dept]));
                self::assertSame(1, (int) $conn->fetchOne("SELECT count(*) FROM public_found_item_message m JOIN public_code pc ON pc.public_code = m.public_code AND pc.entity_type = 'batch' WHERE m.department_id = ? AND m.status = 'open' AND m.serial_line = 'SP-03'", [$dept]));

                // Werkstatt und Buchhaltung
                self::assertSame(\count($inv['workshop']), (int) $conn->fetchOne('SELECT count(*) FROM workshop_ticket WHERE department_id = ?', [$dept]));
                self::assertSame(1, (int) $conn->fetchOne("SELECT count(*) FROM workshop_ticket t JOIN material_batch b ON b.id = t.material_batch_id WHERE t.department_id = ? AND b.serial_number = 'SP-07' AND t.status = 'open'", [$dept]));
                self::assertSame(5, (int) $conn->fetchOne('SELECT count(*) FROM accounting_cost_center WHERE department_id = ?', [$dept]));
                self::assertSame('5800.00', $conn->fetchOne('SELECT sum(amount_chf) FROM accounting_budget_line WHERE department_id = ? AND calendar_year = 2027', [$dept]));
                self::assertSame(\count($inv['accounting']['bookings']), (int) $conn->fetchOne('SELECT count(*) FROM accounting_booking WHERE department_id = ?', [$dept]));
                self::assertSame(2, (int) $conn->fetchOne('SELECT count(*) FROM accounting_booking WHERE department_id = ? AND group_id IS NOT NULL', [$dept]));
                self::assertSame(1, (int) $conn->fetchOne("SELECT count(*) FROM accounting_booking WHERE department_id = ? AND payment_status = 'open'", [$dept]));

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
