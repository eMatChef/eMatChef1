<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\Department;
use App\Entity\User;
use App\Service\Grossanlass\GrossanlassAccessService;
use App\Tests\Wiring\FreshKernel;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

/** Zweigprüfung der Bereichsleitung für die Mitgliederverwaltung; läuft nur mit EMATCHEF_TEST_DB_URL, endet mit Rollback. */
final class GrossanlassBranchMembershipIntegrationTest extends TestCase
{
    public function testBereichsleitungSeesOnlyOwnBranch(): void
    {
        FreshKernel::run(function ($kernel): void {
            $c = $kernel->getContainer();
            /** @var EntityManagerInterface $em */
            $em = $c->get('doctrine')->getManager();
            $conn = $em->getConnection();
            $conn->setNestTransactionsWithSavepoints(true);
            $conn->beginTransaction();
            try {
                GrossanlassStaffingIntegrationTest::seed($conn);
                $d = 'deptsa000001';
                $conn->executeStatement('INSERT INTO membership (user_id,department_id,role,is_primary) VALUES (?,?,?,false)', ['ushsa000nomb', $d, 'ga-bl']);
                // Zweig der Bereichsleitung: «Bühne» (grpsa0000001) mit Untergruppe; daneben ein fremder Zweig.
                $conn->executeStatement("INSERT INTO \"group\" (id,department_id,parent_id,name,sort_order,created_at,updated_at) VALUES ('grpsa0000002',?, 'grpsa0000001','Bühne Technik',0,now(),now()), ('grpsa0000003',?, NULL,'Küche',0,now(),now())", [$d, $d]);
                $conn->executeStatement("INSERT INTO group_membership (user_id,group_id,role,is_primary,can_procure,created_at) VALUES ('ushsa000nomb','grpsa0000001','member',false,false,now()), ('ushsa000000u','grpsa0000002','member',false,false,now()), ('ushsa00000hv','grpsa0000003','member',false,false,now())");
                $em->clear();

                $access = $c->get(GrossanlassAccessService::class);
                $dept = $em->find(Department::class, $d);
                $bl = $em->find(User::class, 'ushsa000nomb');

                self::assertTrue($access->isGroupInAssignedBranch($bl, $dept, 'grpsa0000002'));
                self::assertFalse($access->isGroupInAssignedBranch($bl, $dept, 'grpsa0000003'));
                self::assertTrue($access->isMemberInAssignedBranch($bl, $dept, 'ushsa000000u'));
                self::assertFalse($access->isMemberInAssignedBranch($bl, $dept, 'ushsa00000hv'));
                self::assertFalse($access->isMemberInAssignedBranch($bl, $dept, 'ushsa00000mw'));
            } finally {
                $conn->rollBack();
            }
        }, GrossanlassStaffingIntegrationTest::url(), [GrossanlassAccessService::class]);
    }
}
