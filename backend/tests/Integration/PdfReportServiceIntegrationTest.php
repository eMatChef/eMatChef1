<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\Department;
use App\Entity\User;
use App\Security\Permission\DepartmentPermission;
use App\Service\Admin\AdminCapabilityChecker;
use App\Service\Pdf\PdfAccessDeniedException;
use App\Service\Pdf\PdfDocument;
use App\Service\Pdf\PdfPage;
use App\Service\Pdf\PdfRenderer;
use App\Service\Pdf\PdfReport;
use App\Service\Pdf\PdfReportService;
use App\Service\Security\DepartmentPermissionChecker;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

/** Zentraler Berichtsdienst: Recht je Bericht wird vor dem Erzeugen geprüft (ISOLIERTE Test-Datenbank). */
final class PdfReportServiceIntegrationTest extends TestCase
{
    use IsolatedDatabase;

    private const ORG = 'oorpdf0000000000001';
    private const DEP = 'odppdf000000000000a1';
    private const MW = 'ouspdf00000000000m1';
    private const BASIC = 'ouspdf00000000000b1';

    private EntityManagerInterface $em;
    private Connection $conn;

    protected function setUp(): void
    {
        $this->em = $this->isolatedEntityManager();
        $this->conn = $this->em->getConnection();
        $this->conn->executeStatement("INSERT INTO organisation (id,name,created_at,updated_at) VALUES (?, 'Org', now(), now())", [self::ORG]);
        $this->conn->executeStatement("INSERT INTO department (id,organisation_id,name,created_at,updated_at,demo_mode,is_grossanlass) VALUES (?, ?, 'Abteilung Nord', now(), now(), false, false)", [self::DEP, self::ORG]);
        foreach ([[self::MW, 'dep-mw'], [self::BASIC, 'dep-u']] as $i => [$uid, $role]) {
            $this->conn->executeStatement("INSERT INTO profile (id,email,first_name,last_name,nickname,roles,created_at,updated_at) VALUES (?,?, 'T','T','T','[\"ROLE_USER\"]',now(),now())", ['oprpdf0000000000' . $i . '01', $uid . '@example.invalid']);
            $this->conn->executeStatement("INSERT INTO \"user\" (id,profile_id,state,password,email_verified,created_at,updated_at) VALUES (?,?, 'active','pw',true,now(),now())", [$uid, 'oprpdf0000000000' . $i . '01']);
            $this->conn->executeStatement('INSERT INTO membership (user_id,department_id,role,is_primary) VALUES (?,?,?,true)', [$uid, self::DEP, $role]);
        }
    }

    protected function tearDown(): void
    {
        $this->releaseIsolatedDatabase($this->em ?? null);
    }

    private function service(PdfReport $report): PdfReportService
    {
        $admin = $this->createStub(AdminCapabilityChecker::class);
        $admin->method('isSuperAdmin')->willReturn(false);
        $admin->method('canAdministerDepartment')->willReturn(false);

        return new PdfReportService(new PdfRenderer(), new DepartmentPermissionChecker($this->em, $admin), [$report]);
    }

    private function report(): PdfReport
    {
        return new class() implements PdfReport {
            public int $built = 0;

            public function key(): string
            {
                return 'test.report';
            }

            public function permission(): string
            {
                return DepartmentPermission::DISPLAYS_MANAGE;
            }

            public function build(Department $department, array $params): PdfDocument
            {
                ++$this->built;

                return new PdfDocument(PdfPage::wrap('Testbericht', '<p>' . PdfPage::e($department->getName()) . '</p>'), 'Testbericht');
            }

            public function filename(Department $department, array $params): string
            {
                return 'testbericht.pdf';
            }
        };
    }

    public function testAuthorisedUserGetsAPdfWithTheReportFilenameAndAMailAttachmentShape(): void
    {
        $report = $this->report();
        $result = $this->service($report)->render('test.report', $this->em->find(Department::class, self::DEP), $this->em->find(User::class, self::MW));

        self::assertStringStartsWith('%PDF', $result->binary);
        self::assertSame('testbericht.pdf', $result->filename);
        self::assertSame(['filename' => 'testbericht.pdf', 'mime' => 'application/pdf', 'content' => $result->binary], $result->asAttachment());
        self::assertSame(1, $report->built);
    }

    public function testUserWithoutThePermissionGetsNothingAndTheReportIsNotBuilt(): void
    {
        $report = $this->report();
        try {
            $this->service($report)->render('test.report', $this->em->find(Department::class, self::DEP), $this->em->find(User::class, self::BASIC));
            self::fail('Ohne Recht darf nichts erzeugt werden.');
        } catch (PdfAccessDeniedException) {
            self::assertSame(0, $report->built);
        }
    }

    public function testUnknownReportIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->service($this->report())->render('unbekannt', $this->em->find(Department::class, self::DEP), $this->em->find(User::class, self::MW));
    }
}
