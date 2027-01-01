<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Controller\MaterialAvailabilityController;
use App\Entity\User;
use App\Tests\Wiring\FreshKernel;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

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
                $conn->executeStatement("INSERT INTO department (id,organisation_id,name,created_at,updated_at,demo_mode,is_grossanlass) VALUES ('odpavpgast0000000000','orgavptest0000000000','Gast',now(),now(),false,false)");
                $conn->executeStatement("INSERT INTO material_item (id,department_id,name,material_type,created_at,updated_at) VALUES ('mitavpcombo000000000','odpavptest0000000000','Küche','virtual_combo',now(),now())");
                foreach (['own' => 'odpavptest0000000000', 'gast' => 'odpavpgast0000000000'] as $key => $department) {
                    $conn->executeStatement("INSERT INTO profile (id,email,first_name,last_name,roles,created_at,updated_at) VALUES (?,?,'T','T','[\"ROLE_USER\"]',now(),now())", ["opravp$key", "avp-$key@example.invalid"]);
                    $conn->executeStatement("INSERT INTO \"user\" (id,profile_id,state,password,email_verified,created_at,updated_at) VALUES (?,?,'active','pw',true,now(),now())", ["ousavp$key", "opravp$key"]);
                    $conn->executeStatement("INSERT INTO membership (user_id,department_id,role,is_primary) VALUES (?,?,'dep-mw',false)", ["ousavp$key", $department]);
                }
                $login = static function (string $key) use ($kernel, $em): void {
                    $user = $em->find(User::class, "ousavp$key");
                    $kernel->getContainer()->get('security.token_storage')->setToken(new UsernamePasswordToken($user, 'main', $user->getRoles()));
                };
                $login('own');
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

                // Fremde Abteilung: kein Bestand, auch nicht mit der ID einer Aktivität, die man nicht sehen darf
                $login('gast');
                $status = static fn (array $query): int => $controller->getAvailableForPeriod(new Request(['departmentId' => 'odpavptest0000000000', ...$query]))->getStatusCode();
                $comboStatus = static fn (array $query): int => $controller->configuratorAvailability('mitavpcombo000000000', new Request($query))->getStatusCode();
                self::assertSame(403, $status([]));
                self::assertSame(403, $status(['activityId' => 'actavpown']));
                self::assertSame(404, $comboStatus(['excludeActivityId' => 'actavpown']));
                // Angenommene Einladung: Bestand des Gastgebers über die gemeinsame Aktivität
                $conn->executeStatement("UPDATE activity SET invited_departments = '[{\"id\":\"odpavpgast0000000000\",\"status\":\"accepted\"}]' WHERE id = 'actavpown'");
                $em->clear();
                self::assertSame(200, $status(['activityId' => 'actavpown']));
                self::assertSame(200, $comboStatus(['excludeActivityId' => 'actavpown']));
                self::assertSame(403, $status(['activityId' => 'actavpjuli']));
            } finally {
                $conn->rollBack();
            }
        }, GrossanlassStaffingIntegrationTest::url(), [MaterialAvailabilityController::class, 'security.token_storage']);
    }
}
