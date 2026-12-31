<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\Department;
use App\Entity\DepartmentGrossanlassCommitment;
use App\Entity\User;
use App\EventSubscriber\GrossanlassArchiveGateSubscriber;
use App\EventSubscriber\GrossanlassSetupGateSubscriber;
use App\Service\Admin\AdminCapabilityChecker;
use App\Service\Grossanlass\GrossanlassAccessService;
use App\Service\Grossanlass\GrossanlassChargeMovementService;
use App\Service\Grossanlass\GrossanlassClosureService;
use App\Service\Grossanlass\GrossanlassCommitmentService;
use App\Service\Grossanlass\GrossanlassExportService;
use App\Service\Grossanlass\GrossanlassGmailAccountService;
use App\Service\Grossanlass\GrossanlassInquiryService;
use App\Service\Grossanlass\GrossanlassOfferService;
use App\Service\Grossanlass\GrossanlassPlanungService;
use App\Service\Grossanlass\GrossanlassSetupIncompleteException;
use App\Service\Grossanlass\GrossanlassSetupService;
use App\Tests\Wiring\FreshKernel;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

/**
 * Ersteinrichtung und serverseitige Sperre eines Grossanlasses gegen die echte Datenbank. Nur mit EMATCHEF_TEST_DB_URL
 * gegen eine isolierte Datenbank (`val_*` oder `*_test`); jeder Test endet mit Rollback.
 */
final class GrossanlassSetupIntegrationTest extends TestCase
{
    private const GA = 'deptsetup001';
    private const GUEST = 'deptsetup002';

    /** @param callable(object): void $test */
    private function withDb(callable $test): void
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
                $this->seed($conn);
                $ctx = new class($em, $conn, $kernel, $c->get(GrossanlassSetupService::class), $c->get(GrossanlassAccessService::class), $c->get(AdminCapabilityChecker::class), $c->get(GrossanlassPlanungService::class), $c->get(GrossanlassGmailAccountService::class), $c->get(GrossanlassInquiryService::class), $c->get(GrossanlassClosureService::class), $c->get(GrossanlassExportService::class), $c->get(GrossanlassOfferService::class)) {
                    public function __construct(
                        public EntityManagerInterface $em,
                        public Connection $conn,
                        public KernelInterface $kernel,
                        public GrossanlassSetupService $setup,
                        public GrossanlassAccessService $access,
                        public AdminCapabilityChecker $admin,
                        public GrossanlassPlanungService $planung,
                        public GrossanlassGmailAccountService $gmail,
                        public GrossanlassInquiryService $inquiries,
                        public GrossanlassClosureService $closure,
                        public GrossanlassExportService $export,
                        public GrossanlassOfferService $offers,
                    ) {
                    }

                    public function dept(): Department
                    {
                        $this->em->clear();
                        $d = $this->em->find(Department::class, GrossanlassSetupIntegrationTest::gaId());
                        TestCase::assertInstanceOf(Department::class, $d);

                        return $d;
                    }

                    /** Dienst aus dem Test-Container (muss in der Liste der öffentlichen Dienste unten stehen). */
                    public function svc(string $id): object
                    {
                        return $this->kernel->getContainer()->get($id);
                    }

                    public function user(string $id): User
                    {
                        $u = $this->em->find(User::class, $id);
                        TestCase::assertInstanceOf(User::class, $u);

                        return $u;
                    }

                    /** Antwort der Sperre für diese Anfrage oder null, wenn sie durchgelassen wird. */
                    public function gate(?string $userId, string $method, string $path): ?int
                    {
                        $tokens = new TokenStorage();
                        if ($userId !== null) {
                            $user = $this->user($userId);
                            $tokens->setToken(new UsernamePasswordToken($user, 'main', $user->getRoles()));
                        }
                        $subscriber = new GrossanlassSetupGateSubscriber($this->em, $tokens, $this->access, $this->admin);
                        $event = new RequestEvent($this->kernel, Request::create($path, $method), HttpKernelInterface::MAIN_REQUEST);
                        $subscriber->onRequest($event);

                        return $event->getResponse()?->getStatusCode();
                    }
                };
                $test($ctx);
            } finally {
                $conn->rollBack();
            }
        }, $url, [GrossanlassSetupService::class, GrossanlassAccessService::class, AdminCapabilityChecker::class, GrossanlassPlanungService::class, GrossanlassGmailAccountService::class, GrossanlassInquiryService::class, GrossanlassClosureService::class, GrossanlassExportService::class, GrossanlassOfferService::class, \App\Service\Grossanlass\GrossanlassDispatchService::class, \App\Service\Grossanlass\GrossanlassProcurementService::class, \App\Service\Grossanlass\GrossanlassCommitmentService::class, \App\Service\Grossanlass\GrossanlassHelperPoolService::class, \App\Service\Grossanlass\GrossanlassChargeMovementService::class, \App\Service\Grossanlass\GrossanlassTeardownService::class, \App\Service\Grossanlass\GrossanlassUebersichtService::class, \App\Service\Grossanlass\GrossanlassAvailabilityService::class, \App\Service\Grossanlass\GrossanlassPlaceService::class, \App\Service\Grossanlass\GrossanlassWorkshopCaseService::class, \App\Service\Grossanlass\GrossanlassReportService::class, \App\Service\Grossanlass\Report\GrossanlassReportFileService::class, \App\Service\Media\DepartmentMediaBrowserService::class]);
    }

    public static function gaId(): string
    {
        return self::GA;
    }

    private function seed(Connection $conn): void
    {
        $conn->executeStatement("INSERT INTO organisation (id,name,created_at,updated_at) VALUES ('orgsetup0001','Org',now(),now())");
        foreach ([[self::GA, 'Setup GA', 'true'], [self::GUEST, 'Gast Abteilung', 'false']] as [$id, $name, $ga]) {
            $conn->executeStatement("INSERT INTO department (id,organisation_id,name,created_at,updated_at,demo_mode,is_grossanlass) VALUES (?,?,?,now(),now(),false,$ga)", [$id, 'orgsetup0001', $name]);
        }
        $conn->executeStatement("INSERT INTO department_grossanlass_config (department_id,planned_event_start,planned_event_end,location_text,notes,guest_activity_type) VALUES (?, '2027-06-01', '2027-06-03', '', '', 'camp')", [self::GA]);
        $users = [['usetmw000001', 'mw'], ['usetcmw00001', 'cmw'], ['usetdc000001', 'dc'], ['usetbl000001', 'bl'], ['usetlw000001', 'lw'], ['usethelp0001', 'u']];
        foreach ($users as $n => [$uid, $role]) {
            $conn->executeStatement("INSERT INTO profile (id,email,first_name,last_name,nickname,roles,created_at,updated_at) VALUES (?,?, 'T','T','T','[\"ROLE_USER\"]',now(),now())", ['psetup00000' . $n, "s$n@example.org"]);
            $conn->executeStatement("INSERT INTO \"user\" (id,profile_id,state,password,email_verified,created_at,updated_at) VALUES (?,?, 'active','pw',true,now(),now())", [$uid, 'psetup00000' . $n]);
            $conn->executeStatement("INSERT INTO membership (user_id,department_id,role,is_primary) VALUES (?,?,?,false)", [$uid, self::GA, 'ga-' . $role]);
        }
        // Benutzer ohne Mitgliedschaft im GA und Superadmin
        $conn->executeStatement("INSERT INTO profile (id,email,first_name,last_name,nickname,roles,created_at,updated_at) VALUES ('psetupout001','out@example.org','T','T','T','[\"ROLE_USER\"]',now(),now())");
        $conn->executeStatement("INSERT INTO \"user\" (id,profile_id,state,password,email_verified,created_at,updated_at) VALUES ('usetout00001','psetupout001','active','pw',true,now(),now())");
        $conn->executeStatement("INSERT INTO profile (id,email,first_name,last_name,nickname,roles,created_at,updated_at) VALUES ('psetupsa0001','sa@example.org','T','T','T','[\"ROLE_USER\",\"ROLE_SUPERADMIN\"]',now(),now())");
        $conn->executeStatement("INSERT INTO \"user\" (id,profile_id,state,password,email_verified,created_at,updated_at) VALUES ('usetsa000001','psetupsa0001','active','pw',true,now(),now())");
    }

    private function complete(object $c): void
    {
        $c->conn->executeStatement("UPDATE department_grossanlass_config SET location_text='Festplatz Nord' WHERE department_id=?", [self::GA]);
        $c->conn->executeStatement("INSERT INTO \"group\" (id,department_id,name,created_at,updated_at) VALUES ('grpsetup0001',?,'Infrastruktur',now(),now())", [self::GA]);
        $c->conn->executeStatement("INSERT INTO group_membership (user_id,group_id,role,created_at) VALUES ('usetbl000001','grpsetup0001','leader',now())");
    }

    public function testReleaseNeedsAllThreeMandatoryAreasAndRecordsWhoReleased(): void
    {
        $this->withDb(function (object $c): void {
            $mw = $c->user('usetmw000001');
            $status = $c->setup->status($c->dept(), $mw);
            self::assertFalse($status['released']);
            self::assertSame(['stammdaten' => false, 'ressorts' => false, 'mitglieder' => true], array_column($status['steps'], 'done', 'id'));

            try {
                $c->setup->release($c->dept(), $mw);
                self::fail('Unvollständig: keine Freigabe');
            } catch (GrossanlassSetupIncompleteException $e) {
                $steps = $e->toPayload()['steps'];
                self::assertSame('location', $steps[0]['missing'][0]['code']);
                self::assertSame('no_ressort', $steps[1]['missing'][0]['code']);
            }
            self::assertFalse($c->dept()->getGrossanlassConfig()?->isSetupReleased());

            // Ressort ohne Leitung bleibt offen
            $c->conn->executeStatement("INSERT INTO \"group\" (id,department_id,name,created_at,updated_at) VALUES ('grpsetup0001',?,'Infrastruktur',now(),now())", [self::GA]);
            $steps = $c->setup->status($c->dept(), $mw)['steps'];
            self::assertSame('ressort_without_leader', $steps[1]['missing'][0]['code']);
            self::assertSame('Infrastruktur', $steps[1]['missing'][0]['name']);

            $c->conn->executeStatement("INSERT INTO group_membership (user_id,group_id,role,created_at) VALUES ('usetbl000001','grpsetup0001','leader',now())");
            $c->conn->executeStatement("UPDATE department_grossanlass_config SET location_text='Festplatz Nord' WHERE department_id=?", [self::GA]);
            $released = $c->setup->release($c->dept(), $mw);
            self::assertTrue($released['released']);
            self::assertSame('usetmw000001', $c->conn->fetchOne('SELECT setup_released_by_user_id FROM department_grossanlass_config WHERE department_id=?', [self::GA]));
            // idempotent: zweite Freigabe ändert Zeitpunkt und Person nicht
            $at = $c->conn->fetchOne('SELECT setup_released_at FROM department_grossanlass_config WHERE department_id=?', [self::GA]);
            $c->setup->release($c->dept(), $c->user('usetdc000001'));
            self::assertSame($at, $c->conn->fetchOne('SELECT setup_released_at FROM department_grossanlass_config WHERE department_id=?', [self::GA]));
            self::assertSame('usetmw000001', $c->conn->fetchOne('SELECT setup_released_by_user_id FROM department_grossanlass_config WHERE department_id=?', [self::GA]));
        });
    }

    public function testMembersStepNeedsAnMwOrAnOkLeader(): void
    {
        $this->withDb(function (object $c): void {
            $c->conn->executeStatement("DELETE FROM membership WHERE user_id='usetdc000001'");
            $steps = $c->setup->status($c->dept(), $c->user('usetmw000001'))['steps'];
            self::assertSame([], $steps[2]['missing']);

            $c->conn->executeStatement("UPDATE membership SET role='ga-u' WHERE user_id='usetmw000001'");
            $dept = $c->dept();
            $steps = $c->setup->steps($dept, $dept->getGrossanlassConfig());
            self::assertSame([['code' => 'no_mw_or_dc']], $steps[2]['missing']);
        });
    }

    public function testEndIsMandatoryAndASectionWithLeaderIsEnough(): void
    {
        $this->withDb(function (object $c): void {
            $mw = $c->user('usetmw000001');
            $c->conn->executeStatement("UPDATE department_grossanlass_config SET location_text='Festplatz Nord', planned_event_end=NULL WHERE department_id=?", [self::GA]);
            $c->conn->executeStatement("INSERT INTO \"group\" (id,department_id,name,created_at,updated_at) VALUES ('grpsetup0001',?,'Infrastruktur',now(),now())", [self::GA]);
            $c->conn->executeStatement("INSERT INTO \"group\" (id,department_id,parent_id,name,created_at,updated_at) VALUES ('grpsetup0002',?,'grpsetup0001','Zelte',now(),now())", [self::GA]);
            $c->conn->executeStatement("INSERT INTO group_membership (user_id,group_id,role,created_at) VALUES ('usetbl000001','grpsetup0002','leader',now())");

            $steps = $c->setup->status($c->dept(), $mw)['steps'];
            self::assertSame([['code' => 'no_end']], $steps[0]['missing']);
            self::assertSame([], $steps[1]['missing'], 'Bereich mit Leitung genügt, das Ressort darüber braucht keine');
            try {
                $c->setup->release($c->dept(), $mw);
                self::fail('Ohne Ende keine Freigabe');
            } catch (GrossanlassSetupIncompleteException) {
            }

            $c->conn->executeStatement("UPDATE department_grossanlass_config SET planned_event_end='2027-06-03' WHERE department_id=?", [self::GA]);
            self::assertTrue($c->setup->release($c->dept(), $mw)['released']);
        });
    }

    public function testProcurementApprovalAndWorkshopPlaceSettings(): void
    {
        $this->withDb(function (object $c): void {
            $mw = $c->user('usetmw000001');
            $c->conn->executeStatement("INSERT INTO department_grossanlass_place (id,department_id,name,kind,created_at) VALUES ('plasetup0001',?,'Werkstatt','poi',now())", [self::GA]);

            $config = $c->planung->update($c->dept(), $mw, [
                'procurement_approval_limit' => '250.5',
                'procurement_approver_user_id' => 'usetdc000001',
                'workshop_place_id' => 'plasetup0001',
            ])['config'];
            self::assertSame('250.50', $config['procurement_approval_limit']);
            self::assertSame('usetdc000001', $config['procurement_approver_user_id']);
            self::assertSame('plasetup0001', $config['workshop_place_id']);

            foreach ([['procurement_approver_user_id' => 'usetout00001'], ['procurement_approval_limit' => '-1'], ['workshop_place_id' => 'nope']] as $bad) {
                try {
                    $c->planung->update($c->dept(), $mw, $bad);
                    self::fail('Ungültiger Wert muss abgelehnt werden: ' . json_encode($bad));
                } catch (\InvalidArgumentException) {
                }
            }

            $config = $c->planung->update($c->dept(), $mw, ['procurement_approval_limit' => null, 'procurement_approver_user_id' => '', 'workshop_place_id' => null])['config'];
            self::assertNull($config['procurement_approval_limit']);
            self::assertNull($config['procurement_approver_user_id']);
            self::assertNull($config['workshop_place_id']);
        });
    }

    public function testEveryMemberHasTheirOwnMailbox(): void
    {
        $this->withDb(function (object $c): void {
            $c->conn->executeStatement("INSERT INTO department_grossanlass_gmail_account (department_id,user_id,email,provider,refresh_token_enc,label_map,connected_at) VALUES (?, 'usetmw000001', 'mw@example.org', 'gmail', 'x', '{}', now())", [self::GA]);

            $mw = $c->gmail->status($c->dept(), $c->user('usetmw000001'));
            self::assertTrue($mw['connected']);
            self::assertSame('mw@example.org', $mw['email']);

            // Eine andere Person sieht ihr eigenes (nicht verbundenes) Postfach, nicht das des Materialchefs.
            foreach (['usetbl000001', 'usetlw000001', 'usethelp0001'] as $other) {
                $status = $c->gmail->status($c->dept(), $c->user($other));
                self::assertFalse($status['connected'], $other);
                self::assertNull($status['email'], $other);
            }

            $c->conn->executeStatement("INSERT INTO department_grossanlass_gmail_account (department_id,user_id,email,provider,refresh_token_enc,label_map,connected_at) VALUES (?, 'usetbl000001', 'bl@example.org', 'gmail', 'y', '{}', now())", [self::GA]);
            self::assertSame('bl@example.org', $c->gmail->status($c->dept(), $c->user('usetbl000001'))['email']);
            self::assertSame('mw@example.org', $c->gmail->status($c->dept(), $c->user('usetmw000001'))['email']);
        });
    }

    public function testInquiryListWarnsWhenTheCompanyWasAlreadyContacted(): void
    {
        $this->withDb(function (object $c): void {
            $ins = "INSERT INTO department_grossanlass_inquiry (id,department_id,name,email,status,category_ids,thread,created_at,updated_at) VALUES (?,?,?,?,?, '[]', '[]', now(), now())";
            $c->conn->executeStatement($ins, ['inqsetup0001', self::GA, 'Zelt AG', 'info@zelt.example', 'gesendet']);
            $c->conn->executeStatement($ins, ['inqsetup0002', self::GA, 'Zelt AG neu', 'INFO@zelt.example', 'vorschlag']);
            $c->conn->executeStatement($ins, ['inqsetup0003', self::GA, 'Andere AG', 'other@example.org', 'vorschlag']);

            $rows = array_column($c->inquiries->list($c->dept(), $c->user('usetmw000001')), null, 'id');
            self::assertTrue($rows['inqsetup0002']['already_in_contact']);
            self::assertSame(['inqsetup0001'], $rows['inqsetup0002']['contact_inquiry_ids']);
            self::assertFalse($rows['inqsetup0001']['already_in_contact']);
            self::assertFalse($rows['inqsetup0003']['already_in_contact']);

            // komm/spon/dc sehen dieselbe gemeinsame Liste (Überblick über Firmenkontakte); andere Rollen nicht.
            self::assertCount(3, $c->inquiries->list($c->dept(), $c->user('usetdc000001')));
            try {
                $c->inquiries->list($c->dept(), $c->user('usetlw000001'));
                self::fail('lw sieht keine Firmenkontakte');
            } catch (\RuntimeException) {
            }
        });
    }

    public function testCompanySuggestionFollowsTheLineCategoryAndItsParents(): void
    {
        $this->withDb(function (object $c): void {
            $cat = "INSERT INTO activity_grossanlass_procurement_category (id,department_id,name,parent_id,created_at,updated_at) VALUES (?,?,?,?,now(),now())";
            $c->conn->executeStatement($cat, ['catsetup0001', self::GA, 'Werkzeug', null]);
            $c->conn->executeStatement($cat, ['catsetup0002', self::GA, 'Elektrowerkzeug', 'catsetup0001']);
            $c->conn->executeStatement($cat, ['catsetup0003', self::GA, 'Zelte', null]);
            $c->conn->executeStatement("INSERT INTO \"group\" (id,department_id,name,created_at,updated_at) VALUES ('grpsetup0001',?,'Bau',now(),now())", [self::GA]);
            $c->conn->executeStatement("INSERT INTO activity_grossanlass_procurement_line (id,department_id,group_id,wish_kind,label,quantity,location,category_id,created_by_user_id,created_at,updated_at) VALUES ('plnsetup0001',?,'grpsetup0001','material','Bohrmaschine',1,'', 'catsetup0002','usetmw000001',now(),now())", [self::GA]);
            $ins = "INSERT INTO department_grossanlass_inquiry (id,department_id,name,email,status,category_ids,line_ids,thread,created_at,updated_at) VALUES (?,?,?,?,?,?::json,?::json,'[]',now(),now())";
            $c->conn->executeStatement($ins, ['inqsetup0001', self::GA, 'Werkzeug AG', 'a@example.org', 'entwurf', '["catsetup0001"]', '[]']);
            $c->conn->executeStatement($ins, ['inqsetup0002', self::GA, 'Elektro GmbH', 'b@example.org', 'entwurf', '["catsetup0002"]', '["plnsetup0001"]']);
            $c->conn->executeStatement($ins, ['inqsetup0003', self::GA, 'Zelt AG', 'c@example.org', 'entwurf', '["catsetup0003"]', '[]']);

            $rows = $c->inquiries->suggestForLine($c->dept(), $c->user('usetmw000001'), 'plnsetup0001');
            self::assertSame(['inqsetup0001', 'inqsetup0002'], array_column(array_column($rows, 'inquiry'), 'id'), 'Zelte passen nicht; schon Angefragte stehen am Ende');
            self::assertSame([false, true], array_column($rows, 'asked'));
        });
    }

    public function testClosureNeedsAllThreeApprovalsReasonForOpenPointsAndLocksTheEvent(): void
    {
        $this->withDb(function (object $c): void {
            $conn = $c->conn;
            $com = "INSERT INTO department_grossanlass_commitment (id,department_id,name,family,source,services,owner_kind,quantity,created_at,updated_at) VALUES (?,?,?,'material','own','[]',?,?,now(),now())";
            $conn->executeStatement($com, ['cmcl00000001', self::GA, 'Bauzaun eigen', 'grossanlass', 5]);
            $conn->executeStatement($com, ['cmcl00000002', self::GA, 'Leih-Zelt', 'external', 2]);
            foreach (['cmcl00000001' => 5, 'cmcl00000002' => 2] as $id => $qty) {
                $conn->executeStatement("INSERT INTO department_grossanlass_charge_movement (id,department_id,commitment_id,kind,quantity,occurred_at,created_at) VALUES (?,?,?,'received',?,now(),now())", ['mvcl0000000' . substr($id, -1), self::GA, $id, $qty]);
            }

            $items = array_column($c->closure->status($c->dept(), $c->user('usetmw000001'))['checklist'], null, 'id');
            self::assertTrue($items['material_on_hand']['open']);
            self::assertSame(5, $items['material_on_hand']['units']);
            self::assertTrue($items['loan_on_hand']['open']);

            // cmw/lw (ohne Rollenchef-Funktion) geben nicht frei, mw/dc schon.
            foreach (['usetcmw00001', 'usetlw000001'] as $no) {
                try {
                    $c->closure->approve($c->dept(), $c->user($no));
                    self::fail($no . ' darf nicht freigeben');
                } catch (\RuntimeException) {
                }
            }
            $c->closure->approve($c->dept(), $c->user('usetmw000001'));
            $c->closure->approve($c->dept(), $c->user('usetdc000001'));
            try {
                $c->closure->archive($c->dept(), $c->user('usetmw000001'), 'weil');
                self::fail('Freigabe des Rollenchefs lw fehlt');
            } catch (\InvalidArgumentException $e) {
                self::assertStringContainsString('lw', $e->getMessage());
            }
            $conn->executeStatement("UPDATE membership SET is_role_chief = true WHERE user_id = 'usetlw000001' AND department_id = ?", [self::GA]);
            $c->closure->approve($c->dept(), $c->user('usetlw000001'));

            // Restbestand des Anlasses geht an die Organisation; das Leihmaterial bleibt offen und braucht eine Begründung.
            self::assertSame(['handed_over' => 1, 'units' => 5], $c->closure->handOverRemainingStock($c->dept(), $c->user('usetmw000001')));
            $after = array_column($c->closure->status($c->dept(), $c->user('usetmw000001'))['checklist'], null, 'id');
            self::assertFalse($after['material_on_hand']['open']);
            self::assertTrue($after['loan_on_hand']['open']);
            try {
                $c->closure->archive($c->dept(), $c->user('usetmw000001'), '  ');
                self::fail('offene Punkte brauchen eine Begründung');
            } catch (\InvalidArgumentException $e) {
                self::assertStringContainsString('Begründung', $e->getMessage());
            }

            // Verkäufe: eine bestätigte, nicht übergebene Shop-Reservierung ist ein offener Punkt; beim Archivieren wird das Angebot beendet.
            $conn->executeStatement("INSERT INTO department_grossanlass_offer (id,department_id,title,price_chf,quantity,status,created_at,updated_at) VALUES ('ofcl00000001',?,'Festbank',10,2,'published',now(),now())", [self::GA]);
            $conn->executeStatement("INSERT INTO department_grossanlass_offer_reservation (id,offer_id,department_id,quantity,buyer_name,buyer_email,status,expires_at,created_at) VALUES ('rscl00000001','ofcl00000001',?,1,'Eva','eva@example.org','confirmed',now() + interval '1 day',now())", [self::GA]);
            $sales = array_column($c->closure->status($c->dept(), $c->user('usetmw000001'))['checklist'], null, 'id')['open_sales'];
            self::assertSame([true, 1], [$sales['open'], $sales['count']]);

            $done = $c->closure->archive($c->dept(), $c->user('usetmw000001'), 'Leihzelt wird nächste Woche abgeholt');
            self::assertTrue($done['archived']);
            self::assertSame('Leihzelt wird nächste Woche abgeholt', $done['archive_reason']);
            self::assertSame('closed', $conn->fetchOne("SELECT status FROM department_grossanlass_offer WHERE id = 'ofcl00000001'"));

            // Schreibschutz: lesen darf die Leitung, schreiben niemand, andere Rollen gar nichts. Kein Wiederöffnen.
            $path = '/api/departments/' . self::GA . '/grossanlass/groups';
            $archiveGate = function (string $uid, string $method) use ($c, $path): ?int {
                $tokens = new \Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage();
                $user = $c->user($uid);
                $tokens->setToken(new UsernamePasswordToken($user, 'main', $user->getRoles()));
                $event = new RequestEvent($c->kernel, Request::create($path, $method), HttpKernelInterface::MAIN_REQUEST);
                (new GrossanlassArchiveGateSubscriber($c->em, $tokens, $c->access, $c->admin))->onRequest($event);

                return $event->getResponse()?->getStatusCode();
            };
            self::assertNull($archiveGate('usetmw000001', 'GET'));
            self::assertSame(403, $archiveGate('usetmw000001', 'POST'));
            self::assertSame(403, $archiveGate('usethelp0001', 'GET'));
            try {
                $c->closure->approve($c->dept(), $c->user('usetmw000001'));
                self::fail('abgeschlossen');
            } catch (\InvalidArgumentException) {
            }
        });
    }

    public function testGeneratedReportsAreStoredWithVersionsAndTheLatestIsInTheDocumentTree(): void
    {
        $this->withDb(function (object $c): void {
            $this->complete($c);
            $reports = $c->svc(\App\Service\Grossanlass\GrossanlassReportService::class);
            $files = $c->svc(\App\Service\Grossanlass\Report\GrossanlassReportFileService::class);
            $mw = fn () => $c->user('usetmw000001');

            $reports->closure($c->dept(), $mw(), 'short');
            $reports->closure($c->dept(), $mw(), 'short');
            $reports->closure($c->dept(), $mw(), 'short', false);
            $reports->order($c->dept(), $mw(), $c->em->find(\App\Entity\Group::class, 'grpsetup0001'));

            $all = $files->list($c->dept(), $mw());
            self::assertCount(4, $all);
            self::assertSame([2, 1], array_column(array_values(array_filter($all, static fn (array $r): bool => $r['scope'] === 'zwischenstand')), 'version'), 'Versionen je Serie hochgezählt');
            self::assertSame(1, array_values(array_filter($all, static fn (array $r): bool => $r['scope'] === 'abschluss'))[0]['version']);
            $row = $files->find($c->dept(), $mw(), $all[0]['id']);
            self::assertStringStartsWith('%PDF', (string) file_get_contents($files->path($row)), 'Datei liegt im Dateispeicher');

            // Dokumentenbaum: nur die letzte Version je Serie, mit Ordner «Berichte › …»
            $tree = array_filter($c->svc(\App\Service\Media\DepartmentMediaBrowserService::class)->list(self::GA)['items'], static fn (array $i): bool => $i['context'] === 'grossanlass_report');
            self::assertCount(3, $tree, 'Zwischenstand, Abschluss, Auftrag');
            self::assertStringContainsString('Berichte › Zwischenstand', implode('|', array_column($tree, 'context_label')));
            self::assertStringContainsString('Version 2', implode('|', array_column($tree, 'context_label')));

            // Rechte: cmw sieht Abschluss und Zwischenstand nicht, aber den Auftrag; löschen nur mw/dc/Rollenchef, nie nach der Archivierung
            $cmwList = $files->list($c->dept(), $c->user('usetcmw00001'));
            self::assertSame(['auftraege'], array_values(array_unique(array_column($cmwList, 'scope'))));
            try {
                $files->delete($c->dept(), $c->user('usetcmw00001'), $all[0]['id']);
                self::fail('cmw darf nicht löschen');
            } catch (\RuntimeException) {
            }
            $path = $files->path($files->find($c->dept(), $mw(), $all[0]['id']));
            $files->delete($c->dept(), $mw(), $all[0]['id']);
            self::assertFileDoesNotExist($path);
            self::assertCount(3, $files->list($c->dept(), $mw()));
            $c->conn->executeStatement('UPDATE department SET archived_at = now() WHERE id = ?', [self::GA]);
            $c->em->clear();
            try {
                $files->delete($c->dept(), $mw(), $all[1]['id']);
                self::fail('nach der Archivierung bleiben alle Berichte');
            } catch (\InvalidArgumentException) {
            }
        });
    }

    /** Entscheid PO 2026-10-30: ein Angebot endet nie später als das Shop-Fenster, keine Ausnahmen. */
    public function testOfferNeverEndsAfterTheShopWindow(): void
    {
        $this->withDb(function (object $c): void {
            $mw = fn () => $c->user('usetmw000001');
            $closes = new \DateTime('+10 days');
            $c->planung->update($c->dept(), $mw(), ['shop_name' => 'Fenster', 'shop_opens_at' => (new \DateTime('-1 day'))->format('Y-m-d\TH:i:s'), 'shop_closes_at' => $closes->format('Y-m-d\TH:i:s')]);
            $after = (new \DateTime('+20 days'))->format('Y-m-d\TH:i:s');
            $inside = (new \DateTime('+5 days'))->format('Y-m-d\TH:i:s');

            // Anlegen und Ändern nach dem Fenster werden abgelehnt, innerhalb und ohne Ende geht es
            try {
                $c->offers->save($c->dept(), $mw(), null, ['title' => 'Zu spät', 'price_chf' => 1, 'quantity' => 1, 'available_until' => $after]);
                self::fail('Anlegen mit Ende nach dem Fenster');
            } catch (\InvalidArgumentException) {
            }
            $offer = $c->offers->save($c->dept(), $mw(), null, ['title' => 'Innen', 'price_chf' => 1, 'quantity' => 1, 'available_until' => $inside]);
            $open = $c->offers->save($c->dept(), $mw(), null, ['title' => 'Ohne Ende', 'price_chf' => 1, 'quantity' => 1]);
            try {
                $c->offers->save($c->dept(), $mw(), $offer['id'], ['available_until' => $after]);
                self::fail('Ändern auf ein Ende nach dem Fenster');
            } catch (\InvalidArgumentException) {
            }

            // Fenster verkürzen: spätere Enden rücken auf das neue Fensterende, Angebote ohne Ende bleiben offen
            $shorter = new \DateTime('+3 days');
            $c->planung->update($c->dept(), $mw(), ['shop_closes_at' => $shorter->format('Y-m-d\TH:i:s')]);
            $c->em->clear();
            $row = $c->conn->fetchAssociative('SELECT available_until FROM department_grossanlass_offer WHERE id = ?', [$offer['id']]);
            self::assertEqualsWithDelta($shorter->getTimestamp(), (new \DateTime($row['available_until']))->getTimestamp(), 1);
            self::assertNull($c->conn->fetchOne('SELECT available_until FROM department_grossanlass_offer WHERE id = ?', [$open['id']]));

            // Fenster nach hinten verlängern: bestehende Enden bleiben, wie sie sind
            $c->planung->update($c->dept(), $mw(), ['shop_closes_at' => (new \DateTime('+30 days'))->format('Y-m-d\TH:i:s')]);
            $c->em->clear();
            $row = $c->conn->fetchAssociative('SELECT available_until FROM department_grossanlass_offer WHERE id = ?', [$offer['id']]);
            self::assertEqualsWithDelta($shorter->getTimestamp(), (new \DateTime($row['available_until']))->getTimestamp(), 1);
            // und ein Ende nach dem alten, aber vor dem neuen Fensterende ist nun erlaubt
            $c->offers->save($c->dept(), $mw(), $offer['id'], ['available_until' => $after]);

            // Fenster nach vorne verkürzen über das neue Ende hinaus: wieder angepasst
            $c->planung->update($c->dept(), $mw(), ['shop_closes_at' => (new \DateTime('+10 days'))->format('Y-m-d\TH:i:s')]);
            $c->em->clear();
            $row = $c->conn->fetchAssociative('SELECT available_until FROM department_grossanlass_offer WHERE id = ?', [$offer['id']]);
            self::assertLessThanOrEqual((new \DateTime('+10 days'))->getTimestamp() + 2, (new \DateTime($row['available_until']))->getTimestamp());
        });
    }

    public function testPdfReportsOnlyForApproversAndSingleOrderForReaders(): void
    {
        $this->withDb(function (object $c): void {
            $this->complete($c);
            $reports = $c->svc(\App\Service\Grossanlass\GrossanlassReportService::class);
            $c->conn->executeStatement("INSERT INTO department_grossanlass_cost (id,department_id,cost_kind,label,soll_chf,cash_out_chf,status,created_at,updated_at) VALUES ('kosr00000001',?,'expense','Holz',100,80,'open',now(),now())", [self::GA]);

            $short = $reports->closure($c->dept(), $c->user('usetmw000001'), 'short');
            $full = $reports->closure($c->dept(), $c->user('usetdc000001'), 'full');
            self::assertStringStartsWith('%PDF', $short->binary);
            self::assertStringStartsWith('%PDF', $full->binary);
            self::assertStringContainsString('zwischenstand-kurz', $short->filename, 'nicht archiviert: Zwischenstand');
            self::assertStringContainsString('zwischenstand-voll', $full->filename);
            self::assertStringContainsString('abschlussbericht', $reports->closure($c->dept(), $c->user('usetmw000001'), 'short', false)->filename);

            // Wasserzeichen «Zwischenstand»: im Zwischenstand Standard ja, abwählbar; der Abschlussbericht hat nie eines
            $count = static fn (string $binary): ?int => \App\Tests\Service\Pdf\PdfRendererTest::watermarkCount($binary);
            if ($count($short->binary) !== null) {
                self::assertGreaterThanOrEqual(1, $count($short->binary));
                self::assertSame(0, $count($reports->closure($c->dept(), $c->user('usetmw000001'), 'short', true, false)->binary), 'abgewählt');
                self::assertSame(0, $count($reports->closure($c->dept(), $c->user('usetmw000001'), 'short', false)->binary), 'Abschlussbericht ohne');
            }

            // lw nur als Rollenchef, cmw, bl und Mitglieder nie
            foreach (['usetlw000001', 'usetcmw00001', 'usetbl000001', 'usethelp0001'] as $uid) {
                try {
                    $reports->closure($c->dept(), $c->user($uid), 'short');
                    self::fail($uid . ' darf den Bericht mit Kosten nicht sehen');
                } catch (\RuntimeException) {
                }
            }
            $c->conn->executeStatement("UPDATE membership SET is_role_chief = true WHERE user_id = 'usetlw000001' AND department_id = ?", [self::GA]);
            self::assertStringStartsWith('%PDF', $reports->closure($c->dept(), $c->user('usetlw000001'), 'short')->binary);

            try {
                $reports->closure($c->dept(), $c->user('usetmw000001'), 'huge');
                self::fail('unbekannte Form');
            } catch (\InvalidArgumentException) {
            }

            // Einzelner Auftrag: Leserecht des Auftrags; Fremde ausserhalb des Anlasses sehen nichts
            $group = $c->em->find(\App\Entity\Group::class, 'grpsetup0001');
            self::assertStringStartsWith('%PDF', $reports->order($c->dept(), $c->user('usetmw000001'), $group)->binary);
            try {
                $reports->order($c->dept(), $c->user('usetout00001'), $c->em->find(\App\Entity\Group::class, 'grpsetup0001'));
                self::fail('ohne Mitgliedschaft kein Auftrags-PDF');
            } catch (\RuntimeException) {
            }
        });
    }

    public function testCsvExportPerModuleWithRightsAndFormulaGuard(): void
    {
        $this->withDb(function (object $c): void {
            $c->conn->executeStatement("INSERT INTO department_grossanlass_commitment (id,department_id,name,family,source,services,owner_kind,quantity,created_at,updated_at) VALUES ('cmex00000001',?, '=HYPERLINK(\"x\")','material','own','[]','grossanlass',3,now(),now())", [self::GA]);
            $c->conn->executeStatement("INSERT INTO department_grossanlass_helper (id,department_id,first_name,last_name,email,created_at,updated_at) VALUES ('heex00000001',?,'Lena','Frei','lena@example.org',now(),now())", [self::GA]);

            $file = $c->export->csv($c->dept(), $c->user('usetmw000001'), 'material');
            self::assertStringStartsWith("\xEF\xBB\xBF\"Name\";", $file['content']);
            self::assertStringContainsString("\"'=HYPERLINK(\"\"x\"\")\"", $file['content'], 'Formelzellen werden entschärft');
            self::assertMatchesRegularExpression('/^material-\d{4}-\d{2}-\d{2}\.csv$/', $file['filename']);

            self::assertStringContainsString('lena@example.org', $c->export->csv($c->dept(), $c->user('usetmw000001'), 'helpers')['content']);
            foreach ([['usetlw000001', 'helpers'], ['usethelp0001', 'material']] as [$uid, $module]) {
                try {
                    $c->export->csv($c->dept(), $c->user($uid), $module);
                    self::fail($uid . ' darf ' . $module . ' nicht exportieren');
                } catch (\RuntimeException) {
                }
            }
            self::assertNotEmpty($c->export->csv($c->dept(), $c->user('usetlw000001'), 'tasks')['content'], 'lw sieht die Anlassübersicht');
            // Jedes Modul liefert eine gültige Datei (SQL und Spalten stimmen); Firmenkontakte nur mit dem Kontaktrecht.
            foreach (GrossanlassExportService::modules() as $module) {
                $head = $c->export->csv($c->dept(), $c->user('usetmw000001'), $module)['content'];
                self::assertStringStartsWith("\xEF\xBB\xBF\"", $head, $module);
            }
            foreach ([['usetdc000001', true], ['usetlw000001', false]] as [$uid, $ok]) {
                try {
                    $c->export->csv($c->dept(), $c->user($uid), 'inquiries');
                    self::assertTrue($ok, $uid . ' darf Firmenkontakte nicht exportieren');
                } catch (\RuntimeException) {
                    self::assertFalse($ok, $uid);
                }
            }
            $this->expectException(\InvalidArgumentException::class);
            $c->export->csv($c->dept(), $c->user('usetmw000001'), 'unbekannt');
        });
    }

    /**
     * Rollenmatrix (A19) für Shop und Abschluss: jede der 14 GA-Rollen ruft jede Aktion mit gültigen Argumenten auf. Verweigert
     * (RuntimeException) darf nur sein, wer nicht in der Soll-Menge steht; ein fachlicher Fehler (InvalidArgumentException) zählt
     * als «Rechteprüfung bestanden».
     */
    public function testRoleMatrixForShopAndClosure(): void
    {
        $this->withDb(function (object $c): void {
            $all = ['mw', 'cmw', 'dc', 'lw', 'clw', 'hv', 'subhv', 'bl', 'komm', 'spon', 'u', 'b', 'h', 'archiveviewer'];
            $shop = ['mw', 'cmw'];
            $see = ['mw', 'cmw', 'dc', 'lw', 'clw', 'hv', 'subhv'];
            $close = ['mw', 'dc'];
            $actions = [
                'shop.list' => [$shop, fn ($u) => $c->offers->list($c->dept(), $u)],
                'shop.preview' => [$shop, fn ($u) => $c->offers->preview($c->dept(), $u)],
                'shop.create' => [$shop, fn ($u) => $c->offers->save($c->dept(), $u, null, ['title' => 'Matrix', 'price_chf' => 1, 'quantity' => 1])],
                'shop.publish' => [$shop, fn ($u) => $c->offers->setStatus($c->dept(), $u, 'offernotfound', 'published')],
                'shop.reservations' => [$shop, fn ($u) => $c->offers->reservations($c->dept(), $u, 'offernotfound')],
                'shop.decide' => [$shop, fn ($u) => $c->offers->decide($c->dept(), $u, 'resnotfound', true)],
                'shop.handover' => [$shop, fn ($u) => $c->offers->handOver($c->dept(), $u, 'resnotfound')],
                'setup.release' => [['mw', 'dc'], fn ($u) => $c->setup->release($c->dept(), $u)],
                'planung.update' => [['mw', 'cmw', 'dc'], fn ($u) => $c->planung->update($c->dept(), $u, ['notes' => 'Matrix'])],
                // Disposition (08): sehen mw/cmw/dc/lw/clw; disponieren und Fahrten freigeben lw/clw, bei gemeinsamem Ressort auch mw/cmw
                'dispatch.overview' => [$see3 = ['mw', 'cmw', 'dc', 'lw', 'clw'], fn ($u) => $c->svc(\App\Service\Grossanlass\GrossanlassDispatchService::class)->overview($c->dept(), $u)],
                'dispatch.createTour' => [['mw', 'cmw', 'lw', 'clw'], fn ($u) => $c->svc(\App\Service\Grossanlass\GrossanlassDispatchService::class)->createTour($c->dept(), $u, ['name' => 'Matrix', 'need_ids' => []])],
                'dispatch.releaseNeed' => [['mw', 'cmw', 'lw', 'clw'], fn ($u) => $c->svc(\App\Service\Grossanlass\GrossanlassDispatchService::class)->releaseNeed($c->dept(), $u, 'neednotfound')],
                // Beschaffung (05) und Zusagen: nur mw/cmw; Zusagen lesen auch die Übersichtsrollen und die Bereichsleitung
                'procurement.overview' => [['mw', 'cmw'], fn ($u) => $c->svc(\App\Service\Grossanlass\GrossanlassProcurementService::class)->getOverview($c->dept(), $u)],
                'procurement.demand' => [['mw', 'cmw'], fn ($u) => $c->svc(\App\Service\Grossanlass\GrossanlassProcurementService::class)->getBedarfOverview($c->dept(), $u)],
                'commitments.list' => [[...$see3, 'bl'], fn ($u) => $c->svc(\App\Service\Grossanlass\GrossanlassCommitmentService::class)->list($c->dept(), $u)],
                'commitments.create' => [['mw', 'cmw'], fn ($u) => $c->svc(\App\Service\Grossanlass\GrossanlassCommitmentService::class)->create($c->dept(), $u, ['name' => 'Matrix', 'family' => 'material', 'source' => 'own'])],
                // Helferpool (04): hv/subhv immer, mw und dc je nach Einstellung (Standard an), cmw nicht
                'helperpool.list' => [['mw', 'dc', 'hv', 'subhv'], fn ($u) => $c->svc(\App\Service\Grossanlass\GrossanlassHelperPoolService::class)->list($c->dept(), $u)],
                'helperpool.create' => [['mw', 'dc', 'hv', 'subhv'], fn ($u) => $c->svc(\App\Service\Grossanlass\GrossanlassHelperPoolService::class)->create($c->dept(), $u, ['first_name' => 'Matrix', 'last_name' => 'Helfer', 'email' => 'matrix@example.org'])],
                // Lager (06): Bewegungen lesen wie Zusagen, Wareneingang buchen mw/cmw, Orte verwalten Übersichtsrollen und wer Einsätze einreichen darf (bl; als Matrix nicht dokumentiert), Werkstatt die Planungsrollen
                'charge.list' => [[...$see3, 'bl'], fn ($u) => $c->svc(\App\Service\Grossanlass\GrossanlassChargeMovementService::class)->list($c->dept(), $u, 'cmnotfound00')],
                'charge.record' => [['mw', 'cmw'], fn ($u) => $c->svc(\App\Service\Grossanlass\GrossanlassChargeMovementService::class)->record($c->dept(), $u, 'cmnotfound00', ['kind' => 'received', 'quantity' => 1])],
                'places.create' => [[...$see3, 'bl'], fn ($u) => $c->svc(\App\Service\Grossanlass\GrossanlassPlaceService::class)->create($c->dept(), $u, ['name' => 'Matrix-Ort'])],
                'workshop.create' => [['mw', 'cmw', 'dc'], fn ($u) => $c->svc(\App\Service\Grossanlass\GrossanlassWorkshopCaseService::class)->create($c->dept(), $u, ['title' => 'Matrix'])],
                'closure.status' => [$see, fn ($u) => $c->closure->status($c->dept(), $u)],
                'closure.approve' => [$close, fn ($u) => $c->closure->approve($c->dept(), $u)],
                'closure.withdraw' => [$close, fn ($u) => $c->closure->withdraw($c->dept(), $u)],
                'closure.handover' => [$close, fn ($u) => $c->closure->handOverRemainingStock($c->dept(), $u)],
                'closure.archive' => [$close, fn ($u) => $c->closure->archive($c->dept(), $u, 'Matrix')],
            ];
            $wrong = [];
            foreach ($all as $role) {
                $c->conn->executeStatement("UPDATE membership SET role = ? WHERE user_id = 'usethelp0001'", ['ga-' . $role]);
                $c->em->clear();
                foreach ($actions as $name => [$allowed, $call]) {
                    $user = $c->user('usethelp0001');
                    try {
                        $call($user);
                        $granted = true;
                    } catch (\RuntimeException) {
                        $granted = false;
                    } catch (\Throwable) {
                        $granted = true;
                    }
                    if ($granted !== in_array($role, $allowed, true)) {
                        $wrong[] = sprintf('%s als ga-%s: %s', $name, $role, $granted ? 'erlaubt' : 'verweigert');
                    }
                    $c->em->clear();
                }
            }
            self::assertSame([], $wrong, implode("\n", $wrong));
        });
    }

    public function testShopOffersFollowTheWindowAndReservationsLockTheQuantity(): void
    {
        $this->withDb(function (object $c): void {
            $mw = fn () => $c->user('usetmw000001');
            $future = (new \DateTime('+10 days'))->format('Y-m-d\TH:i:s');
            $past = (new \DateTime('-1 day'))->format('Y-m-d\TH:i:s');

            try {
                $c->offers->save($c->dept(), $c->user('usetbl000001'), null, ['title' => 'Bank', 'price_chf' => 10, 'quantity' => 1]);
                self::fail('nur mw/cmw verwalten den Shop');
            } catch (\RuntimeException) {
            }

            $offer = $c->offers->save($c->dept(), $mw(), null, ['title' => 'Festbank', 'price_chf' => 12.5, 'quantity' => 5, 'condition' => 'good', 'pickup_place' => 'Lager']);
            try {
                $c->offers->setStatus($c->dept(), $mw(), $offer['id'], 'published');
                self::fail('ohne Shop-Fenster keine Veröffentlichung');
            } catch (\InvalidArgumentException $e) {
                self::assertStringContainsString('Shop-Fenster', $e->getMessage());
            }

            $c->planung->update($c->dept(), $mw(), ['shop_name' => 'Anlass-Shop', 'shop_opens_at' => $past, 'shop_closes_at' => $future]);
            try {
                $c->offers->save($c->dept(), $mw(), $offer['id'], ['available_until' => (new \DateTime('+30 days'))->format('Y-m-d\TH:i:s')]);
                self::fail('Angebot endet nicht nach dem Shop-Fenster');
            } catch (\InvalidArgumentException) {
            }
            self::assertNull($offer['public_code'], 'Entwürfe haben noch keinen Code');
            $published = $c->offers->setStatus($c->dept(), $mw(), $offer['id'], 'published');
            self::assertSame('published', $published['status']);
            self::assertNotEmpty($published['public_code']);
            self::assertSame($published['public_code'], $c->offers->setStatus($c->dept(), $mw(), $offer['id'], 'published')['public_code'], 'der Code bleibt stabil');

            // Adresse über den Public Code: nur der Code zählt, der Name ist Anzeige und führt auf die richtige Adresse.
            $byCode = $c->offers->publicOfferByCode($published['public_code']);
            self::assertTrue($byCode['open']);
            self::assertSame($offer['id'], $byCode['offer']['id']);
            self::assertSame('/shop/anlass-shop/festbank-' . $published['public_code'], $byCode['path']);
            self::assertNull($c->offers->publicOfferByCode('AAAAAAAAAAAAAAAAAA')['offer'], 'unbekannter Code');
            $public = $c->offers->publicOffers(self::GA);
            self::assertTrue($public['open']);
            self::assertSame(5, $public['offers'][0]['available']);
            self::assertArrayNotHasKey('quantity', $public['offers'][0]);

            $buyer = ['name' => 'Eva Käuferin', 'email' => 'eva@example.org', 'phone' => '079 000 00 00', 'address' => 'Dorfstrasse 1, 3000 Bern'];
            $first = $c->offers->reserve(self::GA, [$offer['id'] => 3], $buyer)[$offer['id']];
            self::assertSame(2, $c->offers->publicOffers(self::GA)['offers'][0]['available']);
            try {
                $c->offers->reserve(self::GA, [$offer['id'] => 3], $buyer);
                self::fail('mehr als verfügbar');
            } catch (\InvalidArgumentException) {
            }
            try {
                $c->offers->reserve(self::GA, [$offer['id'] => 1], ['name' => 'X']);
                self::fail('Pflichtangaben');
            } catch (\InvalidArgumentException) {
            }

            // Ablehnen gibt die Menge frei, Bestätigen hält sie; verfallene Reservierungen zählen nicht mehr.
            $c->offers->decide($c->dept(), $mw(), $first['id'], false);
            self::assertSame(5, $c->offers->publicOffers(self::GA)['offers'][0]['available']);
            $second = $c->offers->reserve(self::GA, [$offer['id'] => 4], $buyer)[$offer['id']];
            $c->offers->decide($c->dept(), $mw(), $second['id'], true);
            self::assertSame(1, $c->offers->publicOffers(self::GA)['offers'][0]['available']);
            $third = $c->offers->reserve(self::GA, [$offer['id'] => 1], $buyer)[$offer['id']];
            $c->conn->executeStatement("UPDATE department_grossanlass_offer_reservation SET expires_at = now() - interval '1 minute' WHERE id = ?", [$third['id']]);
            $c->em->clear();
            self::assertSame(1, $c->offers->publicOffers(self::GA)['offers'][0]['available']);
            self::assertSame('expired', array_column($c->offers->reservations($c->dept(), $mw(), $offer['id']), 'status', 'id')[$third['id']]);

            // Übergabe: erst jetzt gilt die Menge als verkauft; mit Charge entsteht die Bewegung und der Erlös wird gebucht.
            $conn = $c->conn;
            $conn->executeStatement("INSERT INTO department_grossanlass_commitment (id,department_id,name,family,source,services,owner_kind,quantity,created_at,updated_at) VALUES ('cmsh00000001',?,'Festbank','material','own','[]','grossanlass',5,now(),now())", [self::GA]);
            $conn->executeStatement("INSERT INTO department_grossanlass_charge_movement (id,department_id,commitment_id,kind,quantity,occurred_at,created_at) VALUES ('mvsh00000001',?,'cmsh00000001','received',5,now(),now())", [self::GA]);
            $c->offers->save($c->dept(), $mw(), $offer['id'], ['commitment_id' => 'cmsh00000001']);
            try {
                $c->offers->handOver($c->dept(), $mw(), $first['id']);
                self::fail('abgelehnte Reservierung lässt sich nicht übergeben');
            } catch (\InvalidArgumentException) {
            }
            $done = $c->offers->handOver($c->dept(), $mw(), $second['id']);
            self::assertSame(['handed_over', 50.0, true], [$done['status'], $done['revenue_chf'], $done['booked']]);
            self::assertSame(4, (int) $conn->fetchOne("SELECT quantity FROM department_grossanlass_charge_movement WHERE commitment_id = 'cmsh00000001' AND kind = 'sold_handover'"));
            self::assertSame(
                [['opening', 5, null], ['sold', -4, '12.50']],
                array_map(static fn (array $r): array => array_values($r), $conn->fetchAllAssociative('SELECT m.kind, m.qty, m.sale_price FROM material_movement m JOIN department_grossanlass_commitment c ON c.material_batch_id = m.material_batch_id WHERE c.id = ? ORDER BY m.qty DESC', ['cmsh00000001'])),
                'Zusage von vor dem gemeinsamen Modell wird mit ihrem Bestand eröffnet',
            );
            self::assertEqualsWithDelta(50.0, (float) $conn->fetchOne("SELECT proceeds_actual_chf FROM department_grossanlass_cost WHERE commitment_id = 'cmsh00000001'"), 0.001);
            self::assertSame(1, $c->offers->publicOffers(self::GA)['offers'][0]['available'], 'Übergebenes bleibt gesperrt');

            // Startseite des Shop-Hosts: der Shop im offenen Fenster steht in der Auswahl, ohne interne Angaben
            $shops = $c->offers->openShops()['shops'];
            self::assertSame([self::GA], array_column($shops, 'id'));
            self::assertSame('Anlass-Shop', $shops[0]['name']);
            self::assertSame(['id', 'name', 'opens_at', 'closes_at'], array_keys($shops[0]));

            // Interne Angebote: ohne Anmeldung unsichtbar und nicht reservierbar; Mitglieder der Organisation sehen und reservieren sie.
            $internal = $c->offers->save($c->dept(), $mw(), null, ['title' => 'Kochkiste', 'price_chf' => 30, 'quantity' => 2, 'visibility' => 'organisation']);
            $c->offers->setStatus($c->dept(), $mw(), $internal['id'], 'published');
            self::assertNotContains($internal['id'], array_column($c->offers->publicOffers(self::GA)['offers'], 'id'));
            try {
                $c->offers->reserve(self::GA, [$internal['id'] => 1], $buyer);
                self::fail('internes Angebot ohne Anmeldung');
            } catch (\InvalidArgumentException) {
            }
            $member = array_column($c->offers->publicOffers(self::GA, false, $mw())['offers'], 'visibility', 'id');
            self::assertSame('organisation', $member[$internal['id']] ?? null);
            $c->offers->reserve(self::GA, [$internal['id'] => 1], $buyer, $mw());

            // Ausserhalb des Fensters bleibt der Shop leer.
            $c->conn->executeStatement("UPDATE department_grossanlass_config SET shop_closes_at = now() - interval '1 hour' WHERE department_id = ?", [self::GA]);
            $c->em->clear();
            self::assertFalse($c->offers->publicOffers(self::GA)['open']);
            self::assertSame([], $c->offers->openShops()['shops'], 'kein offenes Fenster, keine Auswahl');

            // Vorschau: auch ausserhalb des Fensters und mit Entwürfen, nur für die Verwaltung.
            $draft = $c->offers->save($c->dept(), $mw(), null, ['title' => 'Entwurfsbank', 'price_chf' => 5, 'quantity' => 2]);
            $preview = $c->offers->preview($c->dept(), $mw());
            self::assertTrue($preview['open']);
            self::assertFalse($preview['live']);
            self::assertContains($draft['id'], array_column($preview['offers'], 'id'));
            self::assertNotContains($draft['id'], array_column($c->offers->publicOffers(self::GA)['offers'], 'id'));
            try {
                $c->offers->preview($c->dept(), $c->user('usetbl000001'));
                self::fail('Vorschau nur für mw/cmw');
            } catch (\RuntimeException) {
            }
            self::assertSame([], $c->offers->publicOffers(self::GA)['offers']);
        });
    }

    public function testCommitmentsKeepArticleAndBatchInTheSharedMaterialModel(): void
    {
        $this->withDb(function (object $c): void {
            $service = $c->svc(GrossanlassCommitmentService::class);
            $mw = fn (): User => $c->user('usetmw000001');
            $make = fn (array $data): array => $service->create($c->dept(), $mw(), $data + ['source' => 'Zelt AG', 'origin' => 'loan', 'quantity' => 5]);
            $batch = fn (string $id): array => $c->conn->fetchAssociative('SELECT b.id, b.material_item_id AS item, i.name, b.qty, b.origin, b.owner_kind, a.id AS address, a.name AS lender FROM department_grossanlass_commitment c JOIN material_batch b ON b.id = c.material_batch_id JOIN material_item i ON i.id = b.material_item_id LEFT JOIN address a ON a.id = b.owner_address_id WHERE c.id = ?', [$id]) ?: [];

            // Gleicher Name = ein Artikel, eine Charge je Zusage; der Leihgeber steht einmal im Adressbuch. Fahrzeuge bleiben draussen.
            $loan = $make(['name' => 'Festbank'])['id'];
            $bought = $make(['name' => 'festbank', 'source' => 'Bank GmbH', 'origin' => 'buy'])['id'];
            $second = $make(['name' => 'Zelt', 'source' => 'zelt ag'])['id'];
            $van = $make(['name' => 'Bus', 'family' => 'vehicle'])['id'];
            self::assertSame(['Festbank', 0, 'loan', 'external', 'Zelt AG'], [$batch($loan)['name'], $batch($loan)['qty'], $batch($loan)['origin'], $batch($loan)['owner_kind'], $batch($loan)['lender']]);
            self::assertSame([$batch($loan)['item'], 'purchase', 'self', null], [$batch($bought)['item'], $batch($bought)['origin'], $batch($bought)['owner_kind'], $batch($bought)['lender']]);
            self::assertSame($batch($loan)['address'], $batch($second)['address']);
            self::assertSame([], $batch($van));

            // Umbenannt im Adressbuch: bleibt verknüpft. Umbenannte Zusage: Artikel zieht mit, bzw. wechselt zum gleichnamigen.
            $c->conn->executeStatement("UPDATE address SET name = 'Zelt und Co', company = NULL WHERE id = ?", [$batch($loan)['address']]);
            $service->update($c->dept(), $mw(), $second, ['name' => 'Grosszelt']);
            self::assertSame(['Grosszelt', 'Zelt und Co'], [$batch($second)['name'], $batch($second)['lender']]);
            $service->update($c->dept(), $mw(), $second, ['name' => 'Festbank']);
            self::assertSame($batch($loan)['item'], $batch($second)['item']);
            $service->delete($c->dept(), $mw(), $second);
            self::assertSame(2, (int) $c->conn->fetchOne('SELECT count(*) FROM material_batch WHERE material_item_id = ?', [$batch($loan)['item']]));

            // Wareneingang und Gegenbuchung stehen auch im Bewegungsbuch.
            $movements = $c->svc(GrossanlassChargeMovementService::class);
            $row = $c->em->find(DepartmentGrossanlassCommitment::class, $bought);
            $movements->recordReceived($row, 5, $mw());
            $movements->reverseReceived($row, 2, $mw(), 'verzählt');
            $c->em->flush();
            self::assertSame(3, $batch($bought)['qty']);
            self::assertSame(['received' => 5, 'reversal' => -2], $c->conn->fetchAllKeyValue('SELECT kind, qty FROM material_movement WHERE material_batch_id = ? ORDER BY qty DESC', [$batch($bought)['id']]));

            // Verkauf: nie Geliehenes, nie mehr als eingegangen ist.
            $sale = function (string $id, int $qty) use ($c, $mw): void {
                $offer = $c->offers->save($c->dept(), $mw(), null, ['title' => 'Festbank', 'price_chf' => 10, 'quantity' => 5, 'commitment_id' => $id]);
                $c->conn->executeStatement("INSERT INTO department_grossanlass_offer_reservation (id,department_id,offer_id,buyer_name,buyer_email,quantity,status,expires_at,created_at) VALUES ('rsvstock0001',?,?,'Käufer','k@example.org',?,'confirmed',now() + interval '1 day',now())", [self::GA, $offer['id'], $qty]);
                $c->offers->handOver($c->dept(), $mw(), 'rsvstock0001');
            };
            try {
                $sale($loan, 1);
                self::fail('Geliehenes ist gesperrt');
            } catch (\InvalidArgumentException $e) {
                self::assertStringContainsString('Geliehenes', $e->getMessage());
            }
            try {
                $sale($bought, 4);
                self::fail('Ohne Wareneingang kein Verkauf');
            } catch (\InvalidArgumentException $e) {
                self::assertStringContainsString('nur 3 an Lager, 4 nötig', $e->getMessage());
            }
        });
    }

    public function testTeardownSplitsAQuantityOverSeveralWays(): void
    {
        $this->withDb(function (object $c): void {
            $teardown = $c->svc(\App\Service\Grossanlass\GrossanlassTeardownService::class);
            $overview = $c->svc(\App\Service\Grossanlass\GrossanlassUebersichtService::class);
            $availability = $c->svc(\App\Service\Grossanlass\GrossanlassAvailabilityService::class);
            $create = $c->svc(GrossanlassCommitmentService::class);
            $receive = function (string $name, string $origin, int $qty) use ($c, $create): string {
                $id = $create->create($c->dept(), $c->user('usetmw000001'), ['name' => $name, 'source' => 'Zelt AG', 'origin' => $origin, 'quantity' => $qty])['id'];
                $c->svc(GrossanlassChargeMovementService::class)->recordReceived($c->em->find(DepartmentGrossanlassCommitment::class, $id), $qty, $c->user('usetmw000001'));

                return $id;
            };
            $issue = function (string $id, int $qty) use ($c, $overview): string {
                $overview->createEinsatz($c->dept(), $c->user('usetmw000001'), ['commitment_id' => $id, 'qty' => $qty, 'from' => '2027-05-01T08:00:00', 'to' => '2027-05-02T08:00:00', 'who' => 'Bar West']);
                $einsatz = (string) $c->conn->fetchOne("SELECT id FROM department_grossanlass_einsatz WHERE commitment_id = ? AND status = 'planned'", [$id]);
                $overview->issueEinsatz($c->dept(), $c->user('usetmw000001'), $einsatz, []);

                return $einsatz;
            };
            $open = static function (array $result, string $id): array {
                $rows = array_filter($result['items'], static fn (array $r): bool => $r['commitment_id'] === $id);

                return array_column($rows, 'open', 'source');
            };
            $book = fn (string $user, string $id, string $source, array $parts, ?string $einsatz = null): array => $teardown->book($c->dept(), $c->user($user), $id, ['source' => $source, 'einsatz_id' => $einsatz, 'parts' => $parts]);
            $refused = function (string $message, callable $fn): void {
                try {
                    $fn();
                } catch (\InvalidArgumentException|\RuntimeException $e) {
                    self::assertStringContainsString($message, $e->getMessage());

                    return;
                }
                self::fail('Erwartet: ' . $message);
            };
            $kinds = fn (string $id): array => $c->conn->fetchAllKeyValue('SELECT m.kind, SUM(m.qty) FROM material_movement m JOIN department_grossanlass_commitment c ON c.material_batch_id = m.material_batch_id WHERE c.id = ? GROUP BY m.kind ORDER BY m.kind', [$id]);
            $status = fn (string $einsatz): string => (string) $c->conn->fetchOne('SELECT status FROM department_grossanlass_einsatz WHERE id = ?', [$einsatz]);

            $boards = $receive('Bretter', 'buy', 10);
            $einsatz = $issue($boards, 8);
            self::assertSame(['einsatz' => 8, 'store' => 2], $open($teardown->overview($c->dept(), $c->user('usetmw000001')), $boards));

            // Regeln: Grund, Menge, Rolle, Eigentum
            $refused('Grund', fn () => $book('usetmw000001', $boards, 'einsatz', [['kind' => 'lost', 'quantity' => 1]], $einsatz));
            $refused('nur noch 8 offen', fn () => $book('usetmw000001', $boards, 'einsatz', [['kind' => 'returned_to_store', 'quantity' => 9]], $einsatz));
            $refused('nicht erlaubt', fn () => $book('usetlw000001', $boards, 'einsatz', [['kind' => 'disposed', 'quantity' => 1, 'note' => 'morsch']], $einsatz));
            $refused('nicht erlaubt', fn () => $book('usetmw000001', $boards, 'einsatz', [['kind' => 'returned_to_owner', 'quantity' => 1]], $einsatz));
            $refused('Keine Berechtigung', fn () => $book('usethelp0001', $boards, 'einsatz', [['kind' => 'returned_to_store', 'quantity' => 1]], $einsatz));

            // Eine Menge auf mehrere Wege: der Rest bleibt beim Einsatz offen
            $after = $book('usetmw000001', $boards, 'einsatz', [
                ['kind' => 'returned_to_store', 'quantity' => 2], ['kind' => 'to_workshop', 'quantity' => 2],
                ['kind' => 'lost', 'quantity' => 1, 'note' => 'nicht gefunden'], ['kind' => 'disposed', 'quantity' => 1, 'note' => 'zersägt'],
            ], $einsatz);
            self::assertSame(['einsatz' => 2, 'workshop' => 2, 'store' => 4], $open($after, $boards));
            self::assertSame(['disposed' => -1, 'lost' => -1, 'received' => 10], $kinds($boards));
            self::assertStringContainsString('ausgegeben an: Bar West', (string) $c->conn->fetchOne("SELECT note FROM department_grossanlass_charge_movement WHERE kind = 'lost'"));
            self::assertSame(6, $availability->physicalQuantity($c->em->find(DepartmentGrossanlassCommitment::class, $boards)));
            $refused('schon Material zurückgenommen', fn () => $overview->updateEinsatz($c->dept(), $c->user('usetmw000001'), $einsatz, ['qty' => 9]));

            // Rest über den Status zurückgenommen, Werkstatt teils zurück, teils entsorgt
            $overview->updateEinsatz($c->dept(), $c->user('usetmw000001'), $einsatz, ['status' => 'returned']);
            self::assertSame('returned', $status($einsatz));
            $after = $book('usetmw000001', $boards, 'workshop', [['kind' => 'returned_to_store', 'quantity' => 1], ['kind' => 'disposed', 'quantity' => 1, 'note' => 'nicht reparierbar']]);
            self::assertSame(['store' => 7], $open($after, $boards));
            self::assertSame(7, $availability->physicalQuantity($c->em->find(DepartmentGrossanlassCommitment::class, $boards)));

            // Geliehenes geht zum Eigentümer; erst wenn nichts mehr da ist, gilt die Zusage als zurückgegeben
            $tent = $receive('Festzelt', 'loan', 3);
            $einsatz = $issue($tent, 3);
            $returned = fn (): bool => (bool) $c->conn->fetchOne('SELECT returned_to_firm FROM department_grossanlass_commitment WHERE id = ?', [$tent]);
            $refused('nicht erlaubt', fn () => $book('usetmw000001', $tent, 'einsatz', [['kind' => 'disposed', 'quantity' => 1, 'note' => 'x']], $einsatz));
            $book('usetlw000001', $tent, 'einsatz', [['kind' => 'returned_to_owner', 'quantity' => 2], ['kind' => 'returned_to_store', 'quantity' => 1]], $einsatz);
            self::assertSame(['returned', false], [$status($einsatz), $returned()]);
            self::assertSame([], $open($book('usetmw000001', $tent, 'store', [['kind' => 'returned_to_owner', 'quantity' => 1]]), $tent));
            self::assertSame([true, ['received' => 3, 'returned_to_owner' => -3]], [$returned(), $kinds($tent)]);
        });
    }

    public function testSetupAndReleaseRightsAreSeparated(): void
    {
        $this->withDb(function (object $c): void {
            $this->complete($c);
            // Co-MW richtet ein, gibt aber nicht frei
            $c->setup->status($c->dept(), $c->user('usetcmw00001'));
            try {
                $c->setup->release($c->dept(), $c->user('usetcmw00001'));
                self::fail('Co-MW darf nicht freigeben');
            } catch (\RuntimeException) {
            }
            self::assertFalse($c->dept()->getGrossanlassConfig()?->isSetupReleased());
            $status = $c->setup->status($c->dept(), $c->user('usetcmw00001'));
            self::assertTrue($status['can_setup']);
            self::assertFalse($status['can_release']);

            // andere GA-Rollen und Nicht-Mitglieder: weder Stand noch Freigabe
            foreach (['usetbl000001', 'usetlw000001', 'usethelp0001', 'usetout00001'] as $other) {
                foreach (['status', 'release'] as $action) {
                    try {
                        $c->setup->{$action}($c->dept(), $c->user($other));
                        self::fail("$other darf $action nicht");
                    } catch (\RuntimeException) {
                    }
                }
            }
            self::assertFalse($c->dept()->getGrossanlassConfig()?->isSetupReleased());

            // OK-Leitung (dc) gibt frei
            self::assertTrue($c->setup->release($c->dept(), $c->user('usetdc000001'))['released']);
        });
    }

    public function testGateLocksEverythingButTheSetupBeforeRelease(): void
    {
        $this->withDb(function (object $c): void {
            $base = '/api/departments/' . self::GA . '/grossanlass';
            $setupRoutes = [['GET', '/setup'], ['POST', '/setup/release'], ['GET', '/planung'], ['PATCH', '/planung'], ['GET', '/groups'], ['POST', '/groups'], ['PUT', '/groups/g1'], ['POST', '/groups/g1/members'], ['DELETE', '/groups/g1/members/u1']];
            $lockedRoutes = [['GET', '/uebersicht'], ['POST', '/uebersicht/einsaetze'], ['GET', '/beschaffung/zusagen'], ['GET', '/user-cards'], ['GET', '/gaeste'], ['POST', '/publish'], ['POST', '/groups/g1/tasks'], ['PATCH', '/groups/g1/bauprojekt'], ['GET', '/planung/participants/search'], ['POST', '/planung/rounds'], ['GET', '/mein-ressort/wishes']];

            // MW, Co-MW, OK-Leitung: nur Einrichtung
            foreach (['usetmw000001', 'usetcmw00001', 'usetdc000001'] as $setupUser) {
                foreach ($setupRoutes as [$m, $p]) {
                    self::assertNull($c->gate($setupUser, $m, $base . $p), "$setupUser $m $p");
                }
                foreach ($lockedRoutes as [$m, $p]) {
                    self::assertSame(403, $c->gate($setupUser, $m, $base . $p), "$setupUser $m $p");
                }
            }
            // andere GA-Rollen: gar nichts, auch nicht die Einrichtung
            foreach (['usetbl000001', 'usetlw000001', 'usethelp0001'] as $other) {
                foreach ([...$setupRoutes, ...$lockedRoutes] as [$m, $p]) {
                    self::assertSame(403, $c->gate($other, $m, $base . $p), "$other $m $p");
                }
            }
            // unverändert: Nicht-Mitglieder (die Endpunkte lehnen selbst ab), Superadmin, Anonyme, andere Departments
            self::assertNull($c->gate('usetout00001', 'GET', $base . '/uebersicht'));
            self::assertNull($c->gate('usetsa000001', 'GET', $base . '/uebersicht'));
            self::assertNull($c->gate(null, 'GET', $base . '/uebersicht'));
            self::assertNull($c->gate('usetbl000001', 'GET', '/api/departments/' . self::GUEST . '/grossanlass/hosts/' . self::GA . '/freigaben'));
            self::assertNull($c->gate('usetbl000001', 'GET', '/api/departments/' . self::GA . '/members'));
            // allgemeine Einstellungen: Lesen bleibt offen, Schreiben ist vor der Freigabe für alle Mitglieder gesperrt
            $settings = '/api/departments/' . self::GA . '/settings';
            foreach (['usetmw000001', 'usetcmw00001', 'usetdc000001', 'usetbl000001'] as $member) {
                self::assertNull($c->gate($member, 'GET', $settings), "$member GET settings");
                self::assertNull($c->gate($member, 'GET', $settings . '/group/general'), "$member GET settings group");
                self::assertSame(403, $c->gate($member, 'PUT', $settings), "$member PUT settings");
            }
            self::assertNull($c->gate('usetsa000001', 'PUT', $settings));
            self::assertNull($c->gate('usetout00001', 'PUT', $settings));
            // normales Department (Gast-Department): unverändert
            self::assertNull($c->gate('usetbl000001', 'PUT', '/api/departments/' . self::GUEST . '/settings'));
        });
    }

    public function testReleasedAndMigratedGrossanlassIsNotLocked(): void
    {
        $this->withDb(function (object $c): void {
            $c->conn->executeStatement('UPDATE department_grossanlass_config SET setup_released_at = now() WHERE department_id=?', [self::GA]);
            $base = '/api/departments/' . self::GA . '/grossanlass';
            foreach (['usetmw000001', 'usetbl000001', 'usethelp0001', 'usetlw000001'] as $user) {
                self::assertNull($c->gate($user, 'GET', $base . '/uebersicht'), $user);
                self::assertNull($c->gate($user, 'POST', $base . '/uebersicht/einsaetze'), $user);
                self::assertNull($c->gate($user, 'PUT', '/api/departments/' . self::GA . '/settings'), $user);
            }
        });
    }

    public function testGuestInvitationNeedsTheReleasedSetup(): void
    {
        $this->withDb(function (object $c): void {
            $this->complete($c);
            try {
                $c->planung->publish($c->dept(), $c->user('usetmw000001'));
                self::fail('Einladen vor der Freigabe der Einrichtung');
            } catch (\InvalidArgumentException $e) {
                self::assertStringContainsString('Ersteinrichtung', $e->getMessage());
            }
            self::assertSame('draft', $c->conn->fetchOne('SELECT status FROM department_grossanlass_config WHERE department_id=?', [self::GA]));
            $c->setup->release($c->dept(), $c->user('usetmw000001'));
            $c->planung->publish($c->dept(), $c->user('usetmw000001'));
            self::assertSame('published', $c->conn->fetchOne('SELECT status FROM department_grossanlass_config WHERE department_id=?', [self::GA]));
        });
    }
}
