<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\Department;
use App\Entity\User;
use App\Service\Grossanlass\GrossanlassUserCardService;
use App\Service\Media\MediaFileAccessService;
use App\Service\Media\MediaStorageService;
use App\Tests\Wiring\FreshKernel;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Angaben zum Führerausweis auf der Benutzerkarte: nur MW, CMW, Logistik, OK-Leitung und die eigene Karte.
 * Läuft nur mit EMATCHEF_TEST_DB_URL, endet mit Rollback.
 */
final class GrossanlassUserCardDriveDetailsIntegrationTest extends TestCase
{
    private const DEP = 'odpgadrive0000000000';

    public function testDriveDetailsOnlyForResponsibleRoles(): void
    {
        FreshKernel::run(function ($kernel): void {
            $services = $kernel->getContainer();
            /** @var EntityManagerInterface $em */
            $em = $services->get('doctrine')->getManager();
            $conn = $em->getConnection();
            $conn->beginTransaction();
            try {
                $conn->executeStatement("INSERT INTO organisation (id,name,created_at,updated_at) VALUES ('orggadrive0000000000','Org',now(),now())");
                $conn->executeStatement("INSERT INTO department (id,organisation_id,name,created_at,updated_at,demo_mode,is_grossanlass) VALUES (?,'orggadrive0000000000','GA',now(),now(),false,true)", [self::DEP]);
                $expected = ['mw' => true, 'cmw' => true, 'lw' => true, 'clw' => true, 'dc' => true, 'hv' => false, 'subhv' => false, 'bl' => false, 'komm' => false, 'u' => false, 'h' => false];
                foreach ([...array_keys($expected), 'fahrer'] as $key) {
                    $conn->executeStatement("INSERT INTO profile (id,email,first_name,last_name,roles,created_at,updated_at) VALUES (?,?,'T',?,'[\"ROLE_USER\"]',now(),now())", ["oprdrive$key", "drive$key@example.org", $key]);
                    $conn->executeStatement("INSERT INTO \"user\" (id,profile_id,state,password,email_verified,created_at,updated_at) VALUES (?,?,'active','pw',true,now(),now())", ["ousdrive$key", "oprdrive$key"]);
                    $conn->executeStatement('INSERT INTO membership (user_id,department_id,role,is_primary) VALUES (?,?,?,false)', ["ousdrive$key", self::DEP, 'ga-' . ($key === 'fahrer' ? 'u' : $key)]);
                }
                $conn->executeStatement("INSERT INTO user_drive_license (user_id,drive_classes,updated_at) VALUES ('ousdrivefahrer','[\"b\"]',now())");
                $conn->executeStatement("INSERT INTO department_grossanlass_user_card (department_id,user_id,may_drive,drive_classes,drive_proof_kind,drive_verified,drive_document_filename) VALUES (?,'ousdrivefahrer',true,'[\"b\"]','document',true,'nachweis.pdf')", [self::DEP]);

                $cards = $services->get(GrossanlassUserCardService::class);
                $media = $services->get(MediaFileAccessService::class);
                $department = $em->find(Department::class, self::DEP);
                self::assertInstanceOf(Department::class, $department);

                $hv = $em->find(User::class, 'ousdrivehv');
                self::assertInstanceOf(User::class, $hv);
                self::assertTrue($cards->updateCard($department, $hv, 'ousdrivefahrer', ['print' => true])['printed'], 'Karten drucken bleibt möglich');

                foreach ($expected + ['fahrer' => true] as $key => $sees) {
                    $viewer = $em->find(User::class, "ousdrive$key");
                    self::assertInstanceOf(User::class, $viewer);
                    $card = array_column($cards->listCards($department, $viewer), null, 'user_id')['ousdrivefahrer'];
                    self::assertTrue($card['may_drive'], "$key sieht die Fahrfreigabe");
                    self::assertSame($sees ? ['b'] : [], $card['drive_classes'], $key);
                    self::assertSame($sees ? 'document' : 'none', $card['drive_proof_kind'], $key);
                    self::assertSame($sees, $card['drive_verified'], $key);
                    self::assertSame($sees, $card['drive_document'] !== null, $key);
                    self::assertSame($sees ? ['b'] : null, $card['profile_license']['drive_classes'] ?? null, $key);

                    if ($key === 'fahrer') {
                        continue;
                    }
                    try {
                        $media->assertCanView($viewer, MediaStorageService::CONTEXT_GROSSANLASS_USER_CARD, self::DEP, 'ousdrivefahrer');
                        $opens = true;
                    } catch (AccessDeniedHttpException) {
                        $opens = false;
                    }
                    self::assertSame($sees, $opens, "Nachweis-Datei $key");

                    try {
                        $cards->updateCard($department, $viewer, 'ousdrivefahrer', ['drive_classes' => ['b'], 'verify_in_person' => true]);
                        $checks = true;
                    } catch (\RuntimeException) {
                        $checks = false;
                    }
                    self::assertSame($sees, $checks, "Ausweis prüfen $key");
                    if ($sees) {
                        $em->getConnection()->executeStatement("UPDATE department_grossanlass_user_card SET drive_proof_kind='document' WHERE user_id='ousdrivefahrer'");
                        $em->clear();
                        $department = $em->find(Department::class, self::DEP);
                        self::assertInstanceOf(Department::class, $department);
                    }
                }
            } finally {
                $conn->rollBack();
            }
        }, GrossanlassStaffingIntegrationTest::url(), [GrossanlassUserCardService::class, MediaFileAccessService::class]);
    }
}
