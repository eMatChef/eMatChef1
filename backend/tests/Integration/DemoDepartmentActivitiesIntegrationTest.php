<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\Activity;
use App\Entity\Department;
use App\Service\Demo\DemoStableCodes;
use App\Service\Demo\Scenario\DemoClockEvents;
use App\Service\Demo\Scenario\DemoScenarioKey;
use App\Service\Demo\Scenario\DemoScenarioRegistry;
use App\Service\Demo\Scenario\DemoScenarioRunner;
use App\Service\Demo\Scenario\DemoTimelineJump;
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

                $rows = $conn->fetchAllAssociative("SELECT type, status FROM activity WHERE department_id = ? AND name LIKE 'Beispiel %' ORDER BY type, status", [$dept]);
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
                self::assertSame(['Abwasch', 'Ausrüstung', 'Diverses', 'Essen', 'Kochbuch'], $conn->fetchFirstColumn("SELECT c.name FROM category c JOIN category p ON p.id = c.parent_id WHERE p.department_id = ? AND p.name = 'Küche' ORDER BY c.name", [$dept]));
                self::assertSame(['AZ-V8-01', 'IZ-V8-01'], $conn->fetchFirstColumn("SELECT b.serial_number FROM material_combo_component cc JOIN material_item m ON m.id = cc.parent_material_id JOIN material_batch b ON b.id = cc.component_batch_id WHERE m.department_id = ? AND m.name = 'Spatz Violett 8er' ORDER BY 1", [$dept]));
                self::assertSame(\count(array_filter($inv['materials'], static fn (array $m): bool => $m['food'] ?? false)), (int) $conn->fetchOne('SELECT count(*) FROM material_item WHERE department_id = ? AND is_food = true', [$dept]));
                self::assertSame(8, (int) $conn->fetchOne("SELECT count(*) FROM material_batch b JOIN material_item m ON m.id = b.material_item_id WHERE m.department_id = ? AND m.name = 'Spatz-Zelt 4 Personen' AND b.serial_number IS NOT NULL AND b.slot_id IS NOT NULL", [$dept]));
                self::assertSame(4, (int) $conn->fetchOne("SELECT count(*) FROM material_batch b JOIN material_item m ON m.id = b.material_item_id WHERE m.department_id = ? AND b.status = 'defect'", [$dept]));
                self::assertSame(\count($inv['reservations']['camp']), (int) $conn->fetchOne("SELECT count(*) FROM activity_item i JOIN activity a ON a.id = i.activity_id WHERE a.department_id = ? AND a.name LIKE 'Beispiel %' AND a.type = 'camp' AND a.status = 'approved' AND i.status = 'confirmed'", [$dept]));
                self::assertSame(0, (int) $conn->fetchOne("SELECT count(*) FROM activity_item i JOIN activity a ON a.id = i.activity_id WHERE a.department_id = ? AND a.status NOT IN ('draft','submitted','approved')", [$dept]));
                self::assertSame(\count($inv['reservations']['camp']), (int) $conn->fetchOne("SELECT item_count FROM activity WHERE department_id = ? AND type = 'camp' AND status = 'draft'", [$dept]));
                $materialCode = (string) $conn->fetchOne("SELECT pc.public_code FROM public_code pc JOIN material_item m ON m.id = pc.entity_id WHERE pc.entity_type = 'material' AND m.name = 'Kühlbox 50 l' AND m.department_id = ?", [$dept]);
                self::assertSame(DemoStableCodes::code('materialverwaltung', 'materialverwaltung:inventar:material:kuehlbox'), $materialCode);

                // Kontakte und Aufgaben
                self::assertSame(\count($inv['contacts']), (int) $conn->fetchOne("SELECT count(*) FROM address WHERE department_id = ? AND type <> 'storage'", [$dept]));
                self::assertSame('Outdoor Lager AG', $conn->fetchOne("SELECT a.name FROM material_batch b JOIN address a ON a.id = b.supplier_id WHERE b.serial_number = 'SP-01' AND a.department_id = ?", [$dept]));
                self::assertEqualsCanonicalizing(['open', 'in_progress', 'completed'], $conn->fetchFirstColumn('SELECT status FROM inventory_task WHERE department_id = ?', [$dept]));
                $kueche = $conn->fetchAllKeyValue("SELECT l.material_name, CONCAT(l.expected_qty, '/', l.counted_qty) FROM inventory_task_line l JOIN inventory_task t ON t.id = l.inventory_task_id JOIN material_batch b ON b.material_item_id = l.material_item_id WHERE t.department_id = ? AND t.status = 'in_progress' AND l.place_key = 's:' || b.slot_id", [$dept]);
                self::assertSame(['20/18', '4/'], [$kueche['Rüstmesser'], $kueche['Abwaschbecken faltbar']]);
                self::assertSame(\count($inv['printTasks']), (int) $conn->fetchOne("SELECT count(*) FROM print_task_item WHERE department_id = ? AND status = 'pending' AND public_url LIKE '%/' || public_code", [$dept]));
                self::assertSame(1, (int) $conn->fetchOne("SELECT count(*) FROM public_found_item_message m JOIN public_code pc ON pc.public_code = m.public_code AND pc.entity_type = 'batch' WHERE m.department_id = ? AND m.status = 'open' AND m.serial_line = 'SP-03'", [$dept]));

                // Werkstatt und Buchhaltung
                self::assertSame(\count($inv['workshop']), (int) $conn->fetchOne('SELECT count(*) FROM workshop_ticket WHERE department_id = ?', [$dept]));
                self::assertSame(1, (int) $conn->fetchOne("SELECT count(*) FROM workshop_ticket t JOIN material_batch b ON b.id = t.material_batch_id WHERE t.department_id = ? AND b.serial_number = 'SP-07' AND t.status = 'open'", [$dept]));
                self::assertSame(['status' => 'quote_needed', 'cost_cap' => '150.00', 'estimated_total' => '170.00', 'tickets' => 2, 'tickets_total' => '170.00'], $conn->fetchAssociative(
                    'SELECT o.status, o.cost_cap, o.estimated_total, count(t.id)::int AS tickets, sum(t.estimated_cost) AS tickets_total FROM repair_order o JOIN workshop_ticket t ON t.repair_order_id = o.id WHERE o.department_id = ? GROUP BY o.id', [$dept]));
                self::assertSame(5, (int) $conn->fetchOne('SELECT count(*) FROM accounting_cost_center WHERE department_id = ?', [$dept]));
                self::assertSame('5800.00', $conn->fetchOne('SELECT sum(amount_chf) FROM accounting_budget_line WHERE department_id = ? AND calendar_year = 2027', [$dept]));
                self::assertSame(\count($inv['accounting']['bookings']), (int) $conn->fetchOne('SELECT count(*) FROM accounting_booking WHERE department_id = ?', [$dept]));
                self::assertSame(2, (int) $conn->fetchOne('SELECT count(*) FROM accounting_booking WHERE department_id = ? AND group_id IS NOT NULL', [$dept]));
                self::assertSame(1, (int) $conn->fetchOne("SELECT count(*) FROM accounting_booking WHERE department_id = ? AND payment_status = 'open'", [$dept]));

                // Etiketten: jede Herkunft, Bestellungen in jedem Stand, Warenkorb; Nachrichten ja, Mails nie
                $origin = static fn (string $serial): ?string => $conn->fetchOne("SELECT c.label_origin FROM public_code c JOIN material_batch b ON b.id = c.entity_id WHERE c.entity_type = 'batch' AND c.status = 'active' AND c.department_id = ? AND b.serial_number = ?", [$dept, $serial]) ?: null;
                self::assertSame(['self', 'delivered', 'ordered', null], array_map($origin, ['SP-01', 'SP-04', 'SP-06', 'SP-08']), 'Gemischte Chargen');
                self::assertSame(['accepted' => 2, 'received' => 3, 'shipped' => 1, 'submitted' => 1], $conn->fetchAllKeyValue('SELECT status, count(*)::int FROM label_order WHERE department_id = ? GROUP BY status ORDER BY status', [$dept]));
                self::assertSame(['active' => 1, 'reserved' => 19, 'revoked' => 1], $conn->fetchAllKeyValue('SELECT c.status, count(*)::int FROM public_code c JOIN label_order o ON o.block_id = c.block_id WHERE o.department_id = ? GROUP BY c.status ORDER BY c.status', [$dept]));
                self::assertSame('leader1@demo.ematchef.ch', $conn->fetchOne('SELECT p.email FROM label_order o JOIN "user" u ON u.id = o.assigned_user_id JOIN profile p ON p.id = u.profile_id WHERE o.department_id = ?', [$dept]));
                self::assertSame([2, 1], [(int) $conn->fetchOne('SELECT count(*) FROM label_item WHERE department_id = ? AND order_id IS NULL', [$dept]), (int) $conn->fetchOne("SELECT count(*) FROM shop_cart_item WHERE department_id = ? AND kind = 'label'", [$dept])]);
                self::assertGreaterThan(0, (int) $conn->fetchOne("SELECT count(*) FROM inbox_message WHERE department_id = ? AND type = 'label_order'", [$dept]));
                self::assertSame(0, (int) $conn->fetchOne('SELECT count(*) FROM log_system_mail'));
                // Was Benutzer im Warenkorb haben, bestellt der Seed nicht mit.
                $em->clear();
                $conn->executeStatement("DELETE FROM demo_seed_record WHERE seed_key = 'materialverwaltung:etiketten:vorrat-erhalten'");
                $runner->sync($scenario);
                self::assertSame(2, (int) $conn->fetchOne('SELECT count(*) FROM label_item WHERE department_id = ? AND order_id IS NULL', [$dept]));

                // Wiederholter Sync: nichts Neues, keine Meldungen; verify sauber
                $before = (int) $conn->fetchOne('SELECT count(*) FROM demo_seed_record');
                $again = $runner->sync($scenario);
                self::assertSame($before, (int) $conn->fetchOne('SELECT count(*) FROM demo_seed_record'));
                self::assertSame(0, $again->created);
                self::assertSame([], $again->notes);
                self::assertSame([], $runner->verify($scenario));
                self::assertNotNull($first);

                // Zeitreise: am Ausgangspunkt gibt es noch keine Lager, die Zeitleiste legt sie an und führt sie bis zum Abschluss
                $jump = $c->get(DemoTimelineJump::class);
                $names = static fn (): array => $conn->fetchFirstColumn("SELECT name FROM activity WHERE department_id = ? AND name NOT LIKE 'Beispiel %' ORDER BY no", [$dept]);
                $status = static fn (string $name): string => (string) $conn->fetchOne('SELECT status FROM activity WHERE department_id = ? AND name = ?', [$dept, $name]);
                $to = static function (string $at, bool $confirmed = false) use ($jump, $em, $dept): array {
                    $em->clear();

                    return $jump->jump($em->find(Department::class, $dept), new \DateTimeImmutable($at), $confirmed);
                };
                self::assertSame([], $names());
                self::assertSame(['status' => 'done', 'applied' => 1, 'lost' => []], $to('2027-03-06 10:00:00'));
                self::assertSame('draft', $status('Pfingstlager mit Abteilung Süd'));
                self::assertSame([], $runner->verify($scenario));

                // Gemeinsames Lager mit Abteilung Süd (Material beider Departments) und Aktivität der Gruppe Wölfe
                $sued = (string) $conn->fetchOne("SELECT id FROM department WHERE name = 'Demo Abteilung Süd'");
                $camp = (string) $conn->fetchOne("SELECT id FROM activity WHERE department_id = ? AND name = 'Pfingstlager mit Abteilung Süd'", [$dept]);
                $invite = json_decode((string) $conn->fetchOne('SELECT invited_departments FROM activity WHERE id = ?', [$camp]), true)[0];
                self::assertSame([$sued, 'accepted', 'Pfadistufe Süd'], [$invite['id'], $invite['status'], $invite['group_name']]);
                self::assertSame(4, (int) $conn->fetchOne('SELECT count(*) FROM activity_item i JOIN material_item m ON m.id = i.material_item_id WHERE i.activity_id = ? AND m.department_id = ? AND i.submitter_department_id = ?', [$camp, $sued, $sued]));
                self::assertSame(7, (int) $conn->fetchOne('SELECT count(*) FROM activity_item i JOIN material_item m ON m.id = i.material_item_id WHERE i.activity_id = ? AND m.department_id = ?', [$camp, $dept]));

                $to('2027-05-13 19:00:00');
                self::assertSame('packing', $status('Pfingstlager mit Abteilung Süd'));
                self::assertSame([11, 6], array_values($conn->fetchAssociative('SELECT count(*) AS total, count(*) FILTER (WHERE quantity_packed = quantity_ordered) AS packed FROM activity_pack_item WHERE activity_id = ?', [$camp])));

                $state = static fn (): array => [$conn->fetchOne('SELECT status FROM activity WHERE id = ?', [$camp]), (int) $conn->fetchOne('SELECT coalesce(sum(quantity_issued), 0) FROM activity_pack_item WHERE activity_id = ?', [$camp]), (int) $conn->fetchOne('SELECT coalesce(sum(quantity_returned), 0) FROM activity_pack_item WHERE activity_id = ?', [$camp])];
                $to('2027-05-15 12:00:00');
                self::assertSame(['at_event', 79, 0], $state());
                self::assertSame(4, (int) $conn->fetchOne("SELECT count(*) FROM activity_item WHERE activity_id = ? AND submitter_department_id = ? AND status = 'at_event'", [$camp, $sued]));
                $to('2027-05-17 18:00:00');
                self::assertSame(['returned', 79, 79], $state());

                // Während dem Sommerlager: Verbrauch gemeldet, Schaden liegt in der Werkstatt; Verlauf trägt die Zeit der Schritte
                $to('2027-07-17 12:00:00');
                self::assertSame('at_event', $status('Sommerlager 2027'));
                self::assertSame('completed', $status('Pfingstlager mit Abteilung Süd'));
                self::assertSame('Wölfe', $conn->fetchOne("SELECT g.name FROM activity a JOIN \"group\" g ON g.id = a.group_id WHERE a.department_id = ? AND a.name = 'Wölfe: Waldtag'", [$dept]));
                $sola = (string) $conn->fetchOne("SELECT id FROM activity WHERE department_id = ? AND name = 'Sommerlager 2027'", [$dept]);
                self::assertSame(['consumption' => 5, 'damage' => 1], $conn->fetchAllKeyValue('SELECT type, count(*) FROM activity_issue_report WHERE activity_id = ? GROUP BY type ORDER BY type', [$sola]));
                self::assertSame('2027-07-17 12:00:00', $conn->fetchOne('SELECT created_at FROM workshop_ticket WHERE activity_id = ?', [$sola]));
                self::assertSame('2027-07-07 19:00:00', $conn->fetchOne("SELECT min(occurred_at) FROM log_dep_activity WHERE subject_id = ? AND action = 'activity.pack_move'", [$sola]));

                // Nach anderthalb Jahren ist alles abgeschlossen; Verbrauchtes wird nicht eingelagert
                $to('2028-08-26 14:00:00');
                self::assertSame(\count($inv['jointActivities']), (int) $conn->fetchOne("SELECT count(*) FROM activity WHERE department_id = ? AND name NOT LIKE 'Beispiel %' AND status = 'completed'", [$dept]));
                self::assertSame(1, (int) $conn->fetchOne("SELECT p.quantity_stored FROM activity_pack_item p JOIN material_item m ON m.id = p.material_item_id WHERE p.activity_id = ? AND m.name = 'Teigwaren Penne 5 kg'", [$sola]));
                self::assertSame(0, (int) $conn->fetchOne("SELECT count(*) FROM activity_pack_item p JOIN activity a ON a.id = p.activity_id WHERE a.department_id = ? AND p.quantity_stored = 0 AND p.quantity_ordered > 0", [$dept]));
                self::assertSame([], $runner->verify($scenario));
                self::assertSame([], $runner->sync($scenario)->notes);

                // Jeder angebotene Zeitpunkt liegt auf oder nach dem Schritt, den er zeigt
                $department = $em->find(Department::class, $dept);
                $events = $c->get(DemoClockEvents::class)->forDepartment($department);
                self::assertSame(array_column($inv['jointActivities'], 'name'), array_column($events, 'label'));
                self::assertSame(['created', 'approved', 'week_before', 'packing', 'during', 'returned', 'completed'], array_column($events[2]['points'], 'key'));

                // Rückwärts nur nach Bestätigung; spätere Lager verschwinden samt Werkstatt-Ticket und kommen beim Vorspringen wieder
                $tickets = (int) $conn->fetchOne('SELECT count(*) FROM workshop_ticket WHERE department_id = ?', [$dept]);
                self::assertGreaterThan(\count($inv['workshop']), $tickets);
                self::assertSame('confirm', $to('2027-05-16 09:00:00')['status']);
                $to('2027-05-16 09:00:00', true);
                self::assertSame('at_event', $status('Pfingstlager mit Abteilung Süd'));
                self::assertSame('draft', $status('Sommerlager 2027'));
                self::assertNotContains('Herbstlager Wölfe', $names());
                self::assertSame(\count($inv['workshop']), (int) $conn->fetchOne('SELECT count(*) FROM workshop_ticket WHERE department_id = ?', [$dept]));
                $to('2027-03-01 09:00:00', true);
                self::assertSame([], $names());
                self::assertSame([], $runner->verify($scenario));

                // Bestand von früher (Lager direkt «genehmigt», ohne Planungs-Schritte): der Sync übernimmt ihn, danach geht es normal weiter
                $to('2027-04-01 09:00:00');
                $conn->executeStatement("DELETE FROM demo_seed_record WHERE scenario_key = 'materialverwaltung' AND seed_key LIKE 'materialverwaltung:step:pfingstlager-%'");
                $em->clear();
                self::assertSame([], $runner->sync($scenario)->notes);
                self::assertSame(3, (int) $conn->fetchOne("SELECT count(*) FROM demo_seed_record WHERE seed_key LIKE 'materialverwaltung:step:pfingstlager-%'"));
                $to('2027-05-14 14:00:00');
                self::assertSame('at_event', $status('Pfingstlager mit Abteilung Süd'));
            } finally {
                $conn->rollBack();
                $em->clear();
            }
        }, $url, [DemoScenarioRunner::class, DemoScenarioRegistry::class, DemoTimelineJump::class, DemoClockEvents::class]);
    }
}
