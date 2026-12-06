<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\Department;
use App\Entity\DepartmentGrossanlassConfig;
use App\Entity\Membership;
use App\Entity\User;
use App\Tests\Wiring\FreshKernel;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

/** Task E1: neue Felder des Ausgangsschemas (Konfiguration, Rollenchef, Archivierung). Läuft nur mit EMATCHEF_TEST_DB_URL, endet mit Rollback. */
final class GrossanlassE1SchemaIntegrationTest extends TestCase
{
    private const D = 'deptsa000001';

    /** @param callable(EntityManagerInterface): void $test */
    private function withDb(callable $test): void
    {
        FreshKernel::run(function ($kernel) use ($test): void {
            /** @var EntityManagerInterface $em */
            $em = $kernel->getContainer()->get('doctrine')->getManager();
            $conn = $em->getConnection();
            $conn->setNestTransactionsWithSavepoints(true);
            $conn->beginTransaction();
            try {
                GrossanlassStaffingIntegrationTest::seed($conn);
                $em->clear();
                $test($em);
            } finally {
                $conn->rollBack();
            }
        }, GrossanlassStaffingIntegrationTest::url(), []);
    }

    public function testConfigurationAndArchiveFieldsArePersisted(): void
    {
        $this->withDb(function (EntityManagerInterface $em): void {
            $approver = $em->find(User::class, 'ushsa00000mw');
            $config = $em->find(DepartmentGrossanlassConfig::class, self::D);
            self::assertFalse($config->isMaterialLogisticsSeparate(), 'Standard: Material und Logistik gemeinsam');
            self::assertNull($config->getProcurementApprovalLimit(), 'Standard: keine Freigrenze');
            self::assertNull($config->getWorkshopPlaceId(), 'Standard: Standort des Artikels');

            $config->setMaterialLogisticsSeparate(true)->setProcurementApproval('250.00', $approver);
            $department = $em->find(Department::class, self::D);
            self::assertFalse($department->isArchived());
            $department->archive(new \DateTime('2027-07-01 12:00:00'), $approver, 'Restposten offen');
            $em->flush();
            $em->clear();

            $config = $em->find(DepartmentGrossanlassConfig::class, self::D);
            self::assertTrue($config->isMaterialLogisticsSeparate());
            self::assertSame('250.00', $config->getProcurementApprovalLimit());
            self::assertSame('ushsa00000mw', $config->getProcurementApproverUserId());
            $department = $em->find(Department::class, self::D);
            self::assertTrue($department->isArchived());
            self::assertSame('ushsa00000mw', $department->getArchivedByUserId());
            self::assertSame('Restposten offen', $department->getArchiveReason());
        });
    }

    public function testRoleChiefIsUniquePerRoleAndDepartment(): void
    {
        $this->withDb(function (EntityManagerInterface $em): void {
            $conn = $em->getConnection();
            $conn->executeStatement('INSERT INTO membership (user_id,department_id,role,is_primary) VALUES (?,?,?,false)', ['ushsa000nomb', self::D, 'ga-mw']);
            $em->clear();

            $chief = $em->find(Membership::class, ['userId' => 'ushsa00000mw', 'departmentId' => self::D]);
            $chief->setIsRoleChief(true);
            $em->flush();

            // Ein zweiter ga-mw ohne Funktion ist erlaubt, ein zweiter Rollenchef derselben Rolle nicht; andere Rollen bleiben frei.
            $conn->executeStatement('UPDATE membership SET is_role_chief = true WHERE user_id = ? AND department_id = ? AND role = ?', ['ushsa00000dc', self::D, 'ga-dc']);
            try {
                $conn->executeStatement('UPDATE membership SET is_role_chief = true WHERE user_id = ? AND department_id = ?', ['ushsa000nomb', self::D]);
                self::fail('Zweiter Rollenchef derselben Rolle muss scheitern');
            } catch (UniqueConstraintViolationException) {
                self::assertTrue(true);
            }
        });
    }
}
