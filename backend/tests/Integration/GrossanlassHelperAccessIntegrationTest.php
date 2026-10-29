<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\Department;
use App\Entity\User;
use App\Service\Grossanlass\GrossanlassApiKeyService;
use App\Service\Grossanlass\GrossanlassHelperAccessService;
use App\Tests\Wiring\FreshKernel;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

/**
 * Einmalzugang für Helfer ohne Login gegen die echte Datenbank: nur Hash gespeichert, 24 Stunden, Widerruf,
 * nur eigene Verfügbarkeit. Läuft nur mit EMATCHEF_TEST_DB_URL; jeder Test endet mit Rollback.
 */
final class GrossanlassHelperAccessIntegrationTest extends TestCase
{
    private const D = 'deptsa000001';

    /** @param callable(GrossanlassHelperAccessService, EntityManagerInterface, Department): void $test */
    private function with(callable $test): void
    {
        $url = GrossanlassStaffingIntegrationTest::url();
        FreshKernel::run(function ($kernel) use ($test): void {
            $c = $kernel->getContainer();
            /** @var EntityManagerInterface $em */
            $em = $c->get('doctrine')->getManager();
            $conn = $em->getConnection();
            $conn->setNestTransactionsWithSavepoints(true);
            $conn->beginTransaction();
            try {
                GrossanlassStaffingIntegrationTest::seed($conn);
                $conn->executeStatement("INSERT INTO department_grossanlass_helper (id,department_id,first_name,last_name,email,created_at,updated_at) VALUES ('hehaa0000001',?,'Lena','Frei','lena@example.org',now(),now())", [self::D]);
                $conn->executeStatement("INSERT INTO department_grossanlass_helper (id,department_id,first_name,last_name,email,created_at,updated_at) VALUES ('hehaa0000002',?,'Ohne','Mail',NULL,now(),now())", [self::D]);
                $em->clear();
                $test($c->get(GrossanlassHelperAccessService::class), $em, $em->find(Department::class, self::D));
            } finally {
                $conn->rollBack();
            }
        }, $url, [GrossanlassHelperAccessService::class]);
    }

    public function testLinkStoresOnlyTheHashAndShowsOnlyTheOwnData(): void
    {
        $this->with(function (GrossanlassHelperAccessService $svc, EntityManagerInterface $em, Department $d): void {
            $conn = $em->getConnection();
            $hv = $em->find(User::class, 'ushsa00000hv');
            [$row, $token] = $svc->createAccess($d, $hv, 'hehaa0000001');

            $stored = $conn->fetchOne('SELECT token_hash FROM department_grossanlass_helper_access WHERE id = ?', [$row->getId()]);
            self::assertSame(hash('sha256', $token), $stored);
            self::assertStringNotContainsString($token, (string) $stored);
            self::assertEqualsWithDelta(24 * 3600, $row->getExpiresAt()->getTimestamp() - time(), 5);

            // mehrfach nutzbar, nur der eigene Helfer
            for ($i = 0; $i < 3; ++$i) {
                $access = $svc->resolve($token);
                self::assertSame('Lena Frei', $svc->overview($access)['helper_name']);
            }
            $window = $svc->addAvailability($access, '2027-06-01T08:00:00', '2027-06-01T12:00:00');
            self::assertCount(1, $svc->overview($access)['availability']);

            // fremdes Fenster eines anderen Helfers bleibt unerreichbar
            $conn->executeStatement("INSERT INTO department_grossanlass_helper_availability (id,department_id,helper_id,starts_at,ends_at,created_at) VALUES ('gha000000099',?, 'hehaa0000002','2027-06-01 08:00','2027-06-01 09:00',now())", [self::D]);
            try {
                $svc->removeAvailability($access, 'gha000000099');
                self::fail('fremdes Fenster');
            } catch (\InvalidArgumentException) {
            }
            $svc->removeAvailability($access, $window['id']);
            self::assertCount(0, $svc->overview($access)['availability']);
        });
    }

    public function testExpiredRevokedAndUnknownLinksAreRejectedAlike(): void
    {
        $this->with(function (GrossanlassHelperAccessService $svc, EntityManagerInterface $em, Department $d): void {
            $conn = $em->getConnection();
            $hv = $em->find(User::class, 'ushsa00000hv');
            [$row, $token] = $svc->createAccess($d, $hv, 'hehaa0000001');

            $conn->executeStatement("UPDATE department_grossanlass_helper_access SET expires_at = now() - interval '1 minute' WHERE id = ?", [$row->getId()]);
            $em->clear();
            foreach ([$token, 'unbekannt-unbekannt-unbekannt', ''] as $bad) {
                try {
                    $svc->resolve($bad);
                    self::fail('abgelaufen/unbekannt');
                } catch (\RuntimeException $e) {
                    self::assertSame('Der Link ist ungültig oder abgelaufen', $e->getMessage());
                }
            }

            [, $fresh] = $svc->createAccess($em->find(Department::class, self::D), $em->find(User::class, 'ushsa00000hv'), 'hehaa0000001');
            self::assertNotNull($svc->resolve($fresh));
            self::assertSame(1, $svc->revokeAll($em->find(Department::class, self::D), $em->find(User::class, 'ushsa00000hv'), 'hehaa0000001'));
            $this->expectException(\RuntimeException::class);
            $svc->resolve($fresh);
        });
    }

    public function testOnlyThePoolManagementIssuesLinksAndAnEmailIsRequired(): void
    {
        $this->with(function (GrossanlassHelperAccessService $svc, EntityManagerInterface $em, Department $d): void {
            try {
                $svc->createAccess($d, $em->find(User::class, 'ushsa000000u'), 'hehaa0000001');
                self::fail('Mitglied darf nicht');
            } catch (\RuntimeException) {
            }
            try {
                $svc->createAccess($d, $em->find(User::class, 'ushsa00000hv'), 'hehaa0000002');
                self::fail('ohne E-Mail');
            } catch (\InvalidArgumentException $e) {
                self::assertStringContainsString('E-Mail', $e->getMessage());
            }
        });
    }

    public function testApiKeyIsHashedScopedToTheEventAndOnlyTouchesAvailability(): void
    {
        $url = GrossanlassStaffingIntegrationTest::url();
        FreshKernel::run(function ($kernel): void {
            $c = $kernel->getContainer();
            /** @var EntityManagerInterface $em */
            $em = $c->get('doctrine')->getManager();
            $conn = $em->getConnection();
            $conn->setNestTransactionsWithSavepoints(true);
            $conn->beginTransaction();
            try {
                GrossanlassStaffingIntegrationTest::seed($conn);
                $conn->executeStatement("INSERT INTO department_grossanlass_helper (id,department_id,first_name,last_name,created_at,updated_at) VALUES ('hehaa0000001',?,'Lena','Frei',now(),now())", [self::D]);
                $em->clear();
                $svc = $c->get(GrossanlassApiKeyService::class);
                $d = $em->find(Department::class, self::D);

                try {
                    $svc->create($d, $em->find(User::class, 'ushsa000000u'), 'Tool');
                    self::fail('Mitglied darf keine Schlüssel erstellen');
                } catch (\RuntimeException) {
                }

                $made = $svc->create($d, $em->find(User::class, 'ushsa00000hv'), 'Dienstplan-Tool');
                self::assertSame(hash('sha256', $made['key']), $conn->fetchOne('SELECT key_hash FROM department_grossanlass_api_key WHERE id = ?', [$made['id']]));
                self::assertStringStartsWith('gak_', $made['key']);
                self::assertArrayNotHasKey('key', $svc->list($d, $em->find(User::class, 'ushsa00000hv'))[0], 'Klartext nie wieder lesbar');

                $key = $svc->resolve($made['key']);
                self::assertSame('Lena Frei', $svc->helpersWithAvailability($key)[0]['name']);
                $window = $svc->addAvailability($key, 'hehaa0000001', '2027-06-01T08:00:00', '2027-06-01T12:00:00');
                self::assertCount(1, $svc->helpersWithAvailability($key)[0]['availability']);
                $svc->removeAvailability($key, $window['id']);
                self::assertCount(0, $svc->helpersWithAvailability($key)[0]['availability']);

                $svc->revoke($d, $em->find(User::class, 'ushsa00000hv'), $made['id']);
                $this->expectException(\RuntimeException::class);
                $svc->resolve($made['key']);
            } finally {
                $conn->rollBack();
            }
        }, $url, [GrossanlassApiKeyService::class]);
    }
}
