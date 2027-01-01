<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Controller\MaterialAvailabilityController;
use App\Tests\Wiring\FreshKernel;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

/** Verfügbarkeit ohne Datum in der Anfrage (#563). Läuft nur mit EMATCHEF_TEST_DB_URL, endet mit Rollback. */
final class MaterialAvailabilityPeriodIntegrationTest extends TestCase
{
    public function testWithoutDatesTheActivityPeriodCounts(): void
    {
        FreshKernel::run(function ($kernel): void {
            /** @var EntityManagerInterface $em */
            $em = $kernel->getContainer()->get('doctrine')->getManager();
            $controller = $kernel->getContainer()->get(MaterialAvailabilityController::class);
            $conn = $em->getConnection();
            $conn->beginTransaction();
            try {
                $conn->executeStatement("INSERT INTO organisation (id,name,created_at,updated_at) VALUES ('orgavptest0000000000','Org',now(),now())");
                $conn->executeStatement("INSERT INTO department (id,organisation_id,name,created_at,updated_at,demo_mode,is_grossanlass) VALUES ('odpavptest0000000000','orgavptest0000000000','Dep',now(),now(),false,false)");
                $conn->executeStatement("INSERT INTO material_item (id,department_id,name,created_at,updated_at) VALUES ('mitavptest0000000000','odpavptest0000000000','Zelt',now(),now())");
                $conn->executeStatement("INSERT INTO material_batch (id,material_item_id,acquired_on,qty,created_at) VALUES ('mbaavptest0000000000','mitavptest0000000000','2026-01-01',10,now())");
                foreach ([['actavpown', 4, '2027-07-01', '2027-07-10'], ['actavpjuli', 3, '2027-07-05', '2027-07-12'], ['actavpmai', 2, '2027-05-01', '2027-05-05'], ['actavpleer', 1, null, null]] as [$id, $qty, $from, $to]) {
                    $conn->executeStatement("INSERT INTO activity (id,department_id,name,type,status,usage_start,usage_end,created_at,updated_at) VALUES (?,'odpavptest0000000000','Lager','camp','approved',?,?,now(),now())", [$id, $from, $to]);
                    $conn->executeStatement("INSERT INTO activity_item (id,activity_id,material_item_id,quantity,created_at,updated_at) VALUES (?,?,'mitavptest0000000000',?,now(),now())", ['i' . $id, $id, $qty]);
                }
                $available = static function (array $query) use ($controller): int {
                    $response = $controller->getAvailableForPeriod(new Request(['departmentId' => 'odpavptest0000000000', 'materialItemIds' => 'mitavptest0000000000', ...$query]));
                    self::assertSame(200, $response->getStatusCode(), (string) $response->getContent());

                    return (int) json_decode((string) $response->getContent(), true)[0]['availableForPeriod'];
                };

                // Nutzungszeitraum: nur das andere Juli-Lager zählt, die eigene Aktivität nicht
                self::assertSame(7, $available(['excludeActivityId' => 'actavpown']));
                // Datum in der Anfrage geht vor
                self::assertSame(8, $available(['excludeActivityId' => 'actavpown', 'startDate' => '2027-05-02', 'endDate' => '2027-05-03']));
                // Ganz ohne Zeitraum: Gesamtbestand
                self::assertSame(10, $available(['excludeActivityId' => 'actavpleer']));
                self::assertSame(10, $available([]));
            } finally {
                $conn->rollBack();
            }
        }, GrossanlassStaffingIntegrationTest::url(), [MaterialAvailabilityController::class]);
    }
}
