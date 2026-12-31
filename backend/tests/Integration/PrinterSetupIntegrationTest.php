<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Controller\DepartmentPrintSettingsController;
use App\Entity\DepartmentPrintPreset;
use App\Entity\PrintDeviceModel;
use App\Entity\PrintLayout;
use App\Entity\PrintMedia;
use App\Entity\User;
use App\Kernel;
use App\Service\PrintCatalog\PrintSheetGeometry;
use App\Tests\Wiring\FreshKernel;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

/** Drucker anlegen: Startlayout, Standard je Art und Rechte. Läuft nur mit EMATCHEF_TEST_DB_URL, endet mit Rollback. */
final class PrinterSetupIntegrationTest extends TestCase
{
    private const DEP = 'odpprinter0000000000';
    private const OTHER = 'odpprinter0000000001';

    public function testNewPrinterGetsStarterLayoutAndDefaultPerKind(): void
    {
        $this->withData(function (EntityManagerInterface $em, callable $create): void {
            $roll = $create('mw', self::DEP, 'brother_ql_820nwb', 'brother_dk_22205', 80);
            self::assertSame(201, $roll->getStatusCode());
            $rollData = json_decode((string) $roll->getContent(), true);
            self::assertTrue($rollData['is_default']);

            $layouts = $em->getRepository(PrintLayout::class)->findBy(['departmentId' => self::DEP]);
            self::assertCount(1, $layouts);
            self::assertSame($rollData['media_id'], $layouts[0]->getMediaId());
            self::assertEquals($rollData['starter_fields'], $layouts[0]->getFields());

            // Tinten-/Laserdrucker ohne Bogen: eigener Standard, der Etikettendrucker behält seinen; kein Etikettenlayout.
            $office = json_decode((string) $create('mw', self::DEP, 'office_a4_laser', 'iso_a4')->getContent(), true);
            self::assertTrue($office['is_default']);
            self::assertTrue($em->find(DepartmentPrintPreset::class, $rollData['id'])?->isDefault());
            self::assertCount(1, $em->getRepository(PrintLayout::class)->findBy(['departmentId' => self::DEP]));

            // Gleiches Etikett nochmals: kein zweites Startlayout. Neuer Standard gilt nur für Etikettendrucker.
            $create('mw', self::DEP, 'brother_ql_700', 'brother_dk_22205', 40, true);
            self::assertCount(1, $em->getRepository(PrintLayout::class)->findBy(['departmentId' => self::DEP]));
            self::assertFalse($em->find(DepartmentPrintPreset::class, $rollData['id'])?->isDefault());
            self::assertTrue($em->find(DepartmentPrintPreset::class, $office['id'])?->isDefault());

            // Mit Etikettenbogen gibt es auch für den Tinten-/Laserdrucker ein Startlayout.
            $create('dc', self::DEP, 'office_a4_laser', 'avery_l7160');
            self::assertCount(2, $em->getRepository(PrintLayout::class)->findBy(['departmentId' => self::DEP]));
        });
    }

    public function testOnlyMatwartAndDepartmentchefMayAddPrinters(): void
    {
        $this->withData(function (EntityManagerInterface $em, callable $create): void {
            self::assertSame(201, $create('dc', self::DEP, 'tsc_da210', 'tsc_50x30')->getStatusCode());
            self::assertSame(403, $create('l1', self::DEP, 'tsc_da210', 'tsc_50x30')->getStatusCode(), 'Leitung ohne Recht');
            self::assertSame(403, $create('u', self::DEP, 'tsc_da210', 'tsc_50x30')->getStatusCode(), 'Mitglied ohne Recht');
            self::assertSame(403, $create('x', self::DEP, 'tsc_da210', 'tsc_50x30')->getStatusCode(), 'Matwart eines fremden Departments');
            self::assertCount(1, $em->getRepository(DepartmentPrintPreset::class)->findBy(['departmentId' => self::DEP]));
        });
    }

    public function testAverySheetsSitSymmetricallyOnThePage(): void
    {
        $this->withData(function (EntityManagerInterface $em): void {
            $gaps = ['avery_l7160' => [2.54, 0.0], 'avery_l6140' => [2.56, 0.0], 'avery_l6107' => [2.5, 0.03], 'avery_l4716' => [3.0, 4.0]];
            foreach ($gaps as $key => $gap) {
                $media = $em->getRepository(PrintMedia::class)->findOneBy(['catalogKey' => $key]);
                self::assertInstanceOf(PrintMedia::class, $media);
                $spec = PrintSheetGeometry::specFromMedia($media);
                self::assertSame($gap, [$spec['gap_x_mm'], $spec['gap_y_mm']], $key);
                $cells = PrintSheetGeometry::cells($spec);
                $last = $cells[count($cells) - 1];
                self::assertEqualsWithDelta($spec['margin_left_mm'], 210 - $last['x'] - $last['w'], 0.25, "$key rechts");
                self::assertEqualsWithDelta($spec['margin_top_mm'], 297 - $last['y'] - $last['h'], 0.25, "$key unten");
            }
            self::assertSame('3424', $em->getRepository(PrintMedia::class)->findOneBy(['catalogKey' => 'avery_3655'])?->getSku());
        });
    }

    /** @param callable(EntityManagerInterface, callable): void $test */
    private function withData(callable $test): void
    {
        FreshKernel::run(function (Kernel $kernel) use ($test): void {
            /** @var EntityManagerInterface $em */
            $em = $kernel->getContainer()->get('doctrine')->getManager();
            $conn = $em->getConnection();
            $conn->beginTransaction();
            try {
                $conn->executeStatement("INSERT INTO organisation (id,name,created_at,updated_at) VALUES ('orgprinter0000000000','Org',now(),now())");
                foreach ([self::DEP, self::OTHER] as $id) {
                    $conn->executeStatement("INSERT INTO department (id,organisation_id,name,created_at,updated_at,demo_mode,is_grossanlass) VALUES (?,'orgprinter0000000000',?,now(),now(),false,false)", [$id, $id]);
                }
                foreach (['mw' => ['dep-mw', self::DEP], 'dc' => ['dep-dc', self::DEP], 'l1' => ['dep-l1', self::DEP], 'u' => ['dep-u', self::DEP], 'x' => ['dep-mw', self::OTHER]] as $key => [$role, $dep]) {
                    $conn->executeStatement("INSERT INTO profile (id,email,first_name,last_name,nickname,roles,created_at,updated_at) VALUES (?,?,'T','T','T','[\"ROLE_USER\"]',now(),now())", ["oprprinter$key", "printer$key@example.org"]);
                    $conn->executeStatement("INSERT INTO \"user\" (id,profile_id,state,password,email_verified,created_at,updated_at) VALUES (?,?,'active','pw',true,now(),now())", ["ousprinter$key", "oprprinter$key"]);
                    $conn->executeStatement('INSERT INTO membership (user_id,department_id,role,is_primary) VALUES (?,?,?,false)', ["ousprinter$key", $dep, $role]);
                }
                $create = static function (string $user, string $dep, string $model, string $media, ?int $cut = null, bool $default = false) use ($kernel, $em): Response {
                    $em->clear();
                    $entity = $em->find(User::class, "ousprinter$user");
                    self::assertInstanceOf(User::class, $entity);
                    $tokens = new TokenStorage();
                    $tokens->setToken(new UsernamePasswordToken($entity, 'main', $entity->getRoles()));
                    $container = new Container();
                    $container->set('security.token_storage', $tokens);
                    $controller = $kernel->getContainer()->get(DepartmentPrintSettingsController::class);
                    self::assertInstanceOf(DepartmentPrintSettingsController::class, $controller);
                    $controller->setContainer($container);

                    return $controller->createPreset($dep, new Request(content: (string) json_encode([
                        'name' => $model,
                        'device_model_id' => $em->getRepository(PrintDeviceModel::class)->findOneBy(['catalogKey' => $model])?->getId(),
                        'media_id' => $em->getRepository(PrintMedia::class)->findOneBy(['catalogKey' => $media])?->getId(),
                        'cut_length_mm' => $cut,
                        'is_default' => $default,
                    ])));
                };
                $test($em, $create);
            } finally {
                $conn->rollBack();
            }
        }, GrossanlassStaffingIntegrationTest::url(), [DepartmentPrintSettingsController::class]);
    }
}
