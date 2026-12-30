<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Controller\ActivityController;
use App\Controller\WorkshopController;
use App\Entity\Activity;
use App\Entity\User;
use App\Entity\WorkshopTicket;
use App\Kernel;
use App\Service\Print\ActivityPackListPdf;
use App\Service\Print\WorkshopTicketPdf;
use App\Tests\Wiring\FreshKernel;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

/** A4-Blätter: Packliste der Aktivität und Auftragsblatt der Werkstatt. Läuft nur mit EMATCHEF_TEST_DB_URL, endet mit Rollback. */
final class PrintSheetsIntegrationTest extends TestCase
{
    private const DEP = 'odpprint00000000000a';
    private const OTHER = 'odpprint00000000000b';
    private const ACT = 'aacprint00000000000a';
    private const TICKET = 'wtkprint00000000000a';

    public function testPackListKeepsQuantitiesAndRespectsSwitches(): void
    {
        $this->withData(function (Kernel $kernel, EntityManagerInterface $em): void {
            $pdf = $kernel->getContainer()->get(ActivityPackListPdf::class);
            $activity = $em->find(Activity::class, self::ACT);
            self::assertTrue($pdf instanceof ActivityPackListPdf && $activity instanceof Activity);

            $lines = [];
            foreach ($pdf->lines($activity) as $line) {
                $lines[$line['name']] = [$line['qty'], $line['location'], array_map(static fn (array $p): string => $p['qty'] . ' ' . $p['name'], $line['parts'])];
            }
            // Nach Lagerort, ohne Ort zuletzt. 4 von 10 Seilen liegen in der Kiste und stehen nur dort.
            self::assertSame([
                'Kiste A' => [1, 'Lager · Regal 1 · Fach 2', ['4 Seil <lang>']],
                'Seil <lang>' => [6, 'Lager · Regal 10', []],
                'Kochset' => [2, '', ['4 Pfanne', '2 Gaskocher (selbst mitbringen)']],
                'Zelt' => [3, '', ['6 Stange']],
            ], $lines);
            self::assertSame(['Seil <lang>', 'Kiste A', 'Kochset', 'Zelt'], array_column($pdf->lines($activity, true), 'name'), 'Kategorie «Bau», dann ohne Kategorie');

            $html = $pdf->html($activity);
            foreach (['Pfila &lt;1&gt;', 'Lager', '10.05.2027 14:00 – 12.05.2027 12:00', 'Waldhütte', 'Anna', 'Abteilung Nord', 'Seil &lt;lang&gt;', 'Pfanne', 'Bitte trocken lagern', 'Rücknahme', 'data:image/png'] as $text) {
                self::assertStringContainsString($text, $html);
            }
            self::assertStringNotContainsString('99.95', $html, 'keine Preise');
            self::assertStringNotContainsString('Bau</td>', $html);

            $html = $pdf->html($activity, byCategory: true, withParts: false, signatures: false);
            self::assertStringContainsString('Bau</td>', $html);
            foreach (['Pfanne', 'Stange', 'Unterschrift'] as $text) {
                self::assertStringNotContainsString($text, $html);
            }
        });
    }

    public function testLongPackListRunsOverSeveralPages(): void
    {
        $this->withData(function (Kernel $kernel, EntityManagerInterface $em, Connection $conn): void {
            for ($i = 0; $i < 150; ++$i) {
                $this->material($conn, "mitprintlong$i", "Material $i");
                $this->item($conn, "aitprintlong$i", "mitprintlong$i", 1);
            }
            $binary = $kernel->getContainer()->get(ActivityPackListPdf::class)->render($em->find(Activity::class, self::ACT))->binary;
            self::assertGreaterThanOrEqual(4, preg_match_all('#/Type /Page\b#', $binary));
        });
    }

    public function testTicketSheetShowsBatchPhotosAndChecklist(): void
    {
        $this->withData(function (Kernel $kernel, EntityManagerInterface $em): void {
            $pdf = $kernel->getContainer()->get(WorkshopTicketPdf::class);
            $ticket = $em->find(WorkshopTicket::class, self::TICKET);
            $mw = $em->find(User::class, 'ousprintmw');
            self::assertTrue($pdf instanceof WorkshopTicketPdf && $ticket instanceof WorkshopTicket && $mw instanceof User);

            $html = $pdf->html($ticket, $mw);
            foreach (['Zelt flicken', 'Offen', 'Hoch', '08.05.2027', 'S/N Z-77', 'Lager · Regal 1 · Fach 2', 'Riss im Dach', 'Naht nähen', 'Erledigte Arbeiten', 'Ersatzteile', 'Unterschrift', 'data:image/png'] as $text) {
                self::assertStringContainsString($text, $html);
            }
            self::assertSame(2, substr_count($html, 'data:image/jpeg'), 'höchstens zwei Fotos, fehlende und fremde Dateien übersprungen');
            self::assertStringNotContainsString('123.45', $html, 'keine Preise');
            self::assertStringStartsWith('%PDF', $pdf->render($ticket, $mw)->binary);
        });
    }

    public function testOnlyReadersOfTheEntryMayPrint(): void
    {
        $this->withData(function (Kernel $kernel, EntityManagerInterface $em): void {
            $call = function (string $user, string $class, callable $action) use ($kernel, $em): Response {
                $em->clear();
                $entity = $em->find(User::class, $user);
                self::assertInstanceOf(User::class, $entity);
                $tokens = new TokenStorage();
                $tokens->setToken(new UsernamePasswordToken($entity, 'main', $entity->getRoles()));
                $container = new Container();
                $container->set('security.token_storage', $tokens);
                $controller = $kernel->getContainer()->get($class);
                $controller->setContainer($container);

                return $action($controller);
            };
            $activity = fn (string $user): Response => $call($user, ActivityController::class, static fn ($c) => $c->packListPdf(self::ACT, new Request()));
            $ticket = fn (string $user): Response => $call($user, WorkshopController::class, static fn ($c) => $c->sheetPdf(self::TICKET));

            foreach ([$activity('ousprintmw'), $ticket('ousprintmw'), $ticket('ousprintu')] as $response) {
                self::assertSame(200, $response->getStatusCode());
                self::assertSame('application/pdf', $response->headers->get('Content-Type'));
                self::assertStringStartsWith('inline', (string) $response->headers->get('Content-Disposition'));
            }
            // Fremdes Department, auch als Matwart dort: nichts
            self::assertSame(403, $activity('ousprintx')->getStatusCode());
            self::assertSame(403, $ticket('ousprintx')->getStatusCode());
            // Mitglied ohne Zugriff auf die Aktivität (andere Gruppe)
            self::assertSame(403, $activity('ousprintu')->getStatusCode());
        });
    }

    private function withData(callable $test): void
    {
        $url = GrossanlassStaffingIntegrationTest::url();
        $uploads = sys_get_temp_dir() . '/ematchef-print-' . bin2hex(random_bytes(6));
        $previous = getenv('APP_UPLOADS_DIR');
        putenv('APP_UPLOADS_DIR=' . $uploads);
        try {
            FreshKernel::run(function (Kernel $kernel) use ($test, $uploads): void {
                /** @var EntityManagerInterface $em */
                $em = $kernel->getContainer()->get('doctrine')->getManager();
                $conn = $em->getConnection();
                $conn->beginTransaction();
                try {
                    $this->seed($conn, $uploads);
                    $test($kernel, $em, $conn);
                } finally {
                    $conn->rollBack();
                }
            }, $url, [ActivityPackListPdf::class, WorkshopTicketPdf::class, ActivityController::class, WorkshopController::class]);
        } finally {
            putenv($previous === false ? 'APP_UPLOADS_DIR' : 'APP_UPLOADS_DIR=' . $previous);
            (new Filesystem())->remove($uploads);
        }
    }

    private function seed(Connection $conn, string $uploads): void
    {
        $conn->executeStatement("INSERT INTO organisation (id,name,created_at,updated_at) VALUES ('orgprint000000000000a','Org',now(),now())");
        foreach ([self::DEP => 'Abteilung Nord', self::OTHER => 'Abteilung Süd'] as $id => $name) {
            $conn->executeStatement("INSERT INTO department (id,organisation_id,name,created_at,updated_at,demo_mode,is_grossanlass) VALUES (?,'orgprint000000000000a',?,now(),now(),false,false)", [$id, $name]);
        }
        foreach (['mw' => ['dep-mw', self::DEP], 'u' => ['dep-u', self::DEP], 'x' => ['dep-mw', self::OTHER]] as $key => [$role, $dep]) {
            $conn->executeStatement("INSERT INTO profile (id,email,first_name,last_name,nickname,roles,created_at,updated_at) VALUES (?,?,'T','T','Anna','[\"ROLE_USER\"]',now(),now())", ["oprprint$key", "print$key@example.org"]);
            $conn->executeStatement("INSERT INTO \"user\" (id,profile_id,state,password,email_verified,created_at,updated_at) VALUES (?,?,'active','pw',true,now(),now())", ["ousprint$key", "oprprint$key"]);
            $conn->executeStatement('INSERT INTO membership (user_id,department_id,role,is_primary) VALUES (?,?,?,false)', ["ousprint$key", $dep, $role]);
        }

        $conn->executeStatement("INSERT INTO address (id,department_id,name) VALUES ('adrprintlager',?,'Lager'),('adrprintort',?,'Waldhütte')", [self::DEP, self::DEP]);
        $conn->executeStatement("INSERT INTO category (id,department_id,name,created_at,updated_at) VALUES ('catprint',?,'Bau',now(),now())", [self::DEP]);
        $conn->executeStatement("INSERT INTO storage_rack (id,department_id,storage_address_id,name,created_at,updated_at) VALUES ('srkprint1',?,'adrprintlager','Regal 1',now(),now()),('srkprint10',?,'adrprintlager','Regal 10',now(),now())", [self::DEP, self::DEP]);
        $conn->executeStatement("INSERT INTO storage_slot (id,rack_id,name,created_at,updated_at) VALUES ('sslprint2','srkprint1','Fach 2',now(),now())");
        foreach (['seil' => 'Seil <lang>', 'kiste' => 'Rakokiste', 'set' => 'Kochset', 'pfanne' => 'Pfanne', 'zelt' => 'Zelt', 'stange' => 'Stange'] as $key => $name) {
            $this->material($conn, "mitprint$key", $name);
        }
        $conn->executeStatement("UPDATE material_item SET category_id = 'catprint', storage_address_id = 'adrprintlager', sale_price = 99.95 WHERE id = 'mitprintseil'");
        $conn->executeStatement("UPDATE material_item SET storage_address_id = 'adrprintlager' WHERE id = 'mitprintkiste'");
        $conn->executeStatement("UPDATE material_item SET material_type = 'virtual_combo' WHERE id = 'mitprintset'");
        $conn->executeStatement("UPDATE material_item SET material_type = 'physical_combo', repair_template_key = 'printtest' WHERE id = 'mitprintzelt'");
        $conn->executeStatement("INSERT INTO material_combo_component (id,parent_material_id,component_material_id,qty,created_at) VALUES ('mccprint','mitprintzelt','mitprintstange',2,now())");
        foreach ([['seil', 'srkprint10', null, null], ['kiste', 'srkprint1', 'sslprint2', 'K1'], ['zeltsn', 'srkprint1', 'sslprint2', 'Z-77']] as [$key, $rack, $slot, $serial]) {
            $conn->executeStatement("INSERT INTO material_batch (id,material_item_id,qty,batch_type,status,acquired_on,created_at,rack_id,slot_id,serial_number) VALUES (?,?,1,'purchase','active',now(),now(),?,?,?)", ["mbaprint$key", 'mitprint' . ($key === 'zeltsn' ? 'stange' : $key), $rack, $slot, $serial]);
        }
        $conn->executeStatement("UPDATE material_batch SET status = 'retired' WHERE id = 'mbaprintzeltsn'");

        $conn->executeStatement("INSERT INTO activity (id,department_id,name,type,status,usage_start,usage_end,venue_address_id,responsible_user_id,created_by_user_id,notes,created_at,updated_at)
            VALUES (?,?,'Pfila <1>','camp','approved','2027-05-10 12:00','2027-05-12 10:00','adrprintort','ousprintmw','ousprintmw','Bitte trocken lagern',now(),now())", [self::ACT, self::DEP]);
        $this->item($conn, 'aitprintseil', 'mitprintseil', 10);
        $this->item($conn, 'aitprintkiste', 'mitprintkiste', 1);
        $this->item($conn, 'aitprintzelt', 'mitprintzelt', 3);
        $this->item($conn, 'aitprintset', 'mitprintset', 2, null, ['pack_mode' => 'loose', 'self_provided' => [['name' => 'Gaskocher', 'total_qty' => 2]]]);
        $this->item($conn, 'aitprintpfanne', 'mitprintpfanne', 4, 'aitprintset');
        $conn->executeStatement("INSERT INTO activity_pack_container (id,activity_id,container_batch_id,label,created_at,updated_at) VALUES ('apcprint',?,'mbaprintkiste','Kiste A',now(),now())", [self::ACT]);
        $conn->executeStatement("INSERT INTO activity_pack_container_item (id,pack_container_id,material_item_id,quantity_packed,created_at,updated_at) VALUES ('apiprint','apcprint','mitprintseil',4,now(),now())");
        foreach (['activity' => self::ACT, 'workshop' => self::TICKET] as $type => $id) {
            $conn->executeStatement("INSERT INTO public_code (id,entity_type,entity_id,department_id,public_code,is_public,status,created_at) VALUES (?,?,?,?,?,true,'active',now())", ["pcoprint$type", $type, $id, self::DEP, \App\Service\Public\PublicCodeFormat::fromSeed("print-$type")]);
        }

        $conn->executeStatement("INSERT INTO repair_template (id,template_key,name,structure_json,created_at,updated_at) VALUES ('rtpprint','printtest','Zelt',?,now(),now())", [
            json_encode(['sections' => [['key' => 'a', 'label' => 'Aussenzelt', 'items' => [['key' => 'naht', 'label' => 'Naht nähen']]]]]),
        ]);
        $photo = static fn (string $name): array => ['filename' => $name, 'url' => '/x'];
        $conn->executeStatement("INSERT INTO workshop_ticket (id,department_id,material_item_id,material_batch_id,title,description,type,priority,status,estimated_cost,photos,repair_checklist,created_at,updated_at)
            VALUES (?,?,'mitprintzelt','mbaprintzeltsn','Zelt flicken','Riss im Dach','repair','high','open',123.45,?,?,'2027-05-07 22:30',now())", [
            self::TICKET, self::DEP,
            json_encode([$photo('fehlt.webp'), $photo('../geheim.webp'), $photo('a.webp'), $photo('b.webp'), $photo('c.webp')]),
            json_encode(['scope' => 'partial', 'items' => ['naht' => ['quantity' => 2]], 'notes' => '']),
        ]);
        $dir = $uploads . '/' . self::DEP . '/photos/workshop/' . self::TICKET;
        (new Filesystem())->mkdir($dir);
        $image = imagecreatetruecolor(1600, 1200);
        self::assertNotFalse($image);
        imagefilledrectangle($image, 0, 0, 1600, 1200, (int) imagecolorallocate($image, 60, 130, 90));
        imagefilledellipse($image, 800, 600, 600, 400, (int) imagecolorallocate($image, 230, 180, 60));
        foreach (['a', 'b', 'c'] as $name) {
            imagewebp($image, "$dir/$name.webp");
        }
    }

    private function material(Connection $conn, string $id, string $name): void
    {
        $conn->executeStatement('INSERT INTO material_item (id,department_id,name,created_at,updated_at) VALUES (?,?,?,now(),now())', [$id, self::DEP, $name]);
    }

    /** @param array<string, mixed>|null $snapshot */
    private function item(Connection $conn, string $id, string $material, int $qty, ?string $parent = null, ?array $snapshot = null): void
    {
        $conn->executeStatement('INSERT INTO activity_item (id,activity_id,material_item_id,quantity,parent_activity_item_id,config_snapshot,created_at,updated_at) VALUES (?,?,?,?,?,?,now(),now())', [
            $id, self::ACT, $material, $qty, $parent, $snapshot === null ? null : json_encode($snapshot),
        ]);
    }
}
