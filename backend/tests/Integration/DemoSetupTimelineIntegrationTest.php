<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\Department;
use App\Entity\Group;
use App\Service\Clock\BusinessClock;
use App\Service\Demo\Scenario\DemoScenarioKey;
use App\Service\Demo\Scenario\DemoScenarioRegistry;
use App\Service\Demo\Scenario\DemoScenarioRunner;
use App\Service\Demo\Scenario\DemoSeedLedger;
use App\Service\Demo\Scenario\DemoTimelinePlayer;
use App\Tests\Wiring\FreshKernel;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Dotenv\Dotenv;

/**
 * Mitgelieferte Zeitleiste «Grossanlass Einrichtung» über die echten Dienste (ISOLIERTE Test-Datenbank, äussere Transaktion).
 */
final class DemoSetupTimelineIntegrationTest extends TestCase
{
    public function testSetupTimelineAddsLocationAndRessortThenReleasesAtTheRightMoments(): void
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

        FreshKernel::run(function ($kernel): void {
            $c = $kernel->getContainer();
            /** @var EntityManagerInterface $em */
            $em = $c->get('doctrine')->getManager();
            $conn = $em->getConnection();
            $conn->setNestTransactionsWithSavepoints(true);
            $conn->beginTransaction();
            try {
                $registry = $c->get(DemoScenarioRegistry::class);
                $c->get(DemoScenarioRunner::class)->sync($registry->get(DemoScenarioKey::MATERIALVERWALTUNG));
                $c->get(DemoScenarioRunner::class)->sync($registry->get(DemoScenarioKey::GROSSANLASS_SETUP));
                $em->clear();
                $scenario = $registry->get(DemoScenarioKey::GROSSANLASS_SETUP);
                $department = $em->getRepository(Department::class)->findOneBy(['demoScenarioKey' => DemoScenarioKey::GROSSANLASS_SETUP]);
                self::assertInstanceOf(Department::class, $department);
                $player = $c->get(DemoTimelinePlayer::class);
                $origin = \DateTimeImmutable::createFromInterface($scenario->clockOrigin($department));

                // Vor dem ersten Schritt: leere Einrichtung.
                self::assertSame(0, $player->syncTo($scenario, $department, $origin));
                self::assertSame('', $department->getGrossanlassConfig()->getLocationText());

                // Nach 90 Minuten nur der Ort, noch kein Ressort.
                self::assertSame(1, $player->syncTo($scenario, $department, $origin->modify('+90 minutes')));
                self::assertSame('Festplatz Demo', $department->getGrossanlassConfig()->getLocationText());
                self::assertSame(0, $em->getRepository(Group::class)->count(['departmentId' => $department->getId()]));
                self::assertFalse($department->getGrossanlassConfig()->isSetupReleased());

                // Nach zwei Tagen sind Ressort und Freigabe da.
                self::assertSame(2, $player->syncTo($scenario, $department, $origin->modify('+2 days')));
                self::assertSame(1, $em->getRepository(Group::class)->count(['departmentId' => $department->getId()]));
                self::assertTrue($department->getGrossanlassConfig()->isSetupReleased());
            } finally {
                $conn->rollBack();
                $em->clear();
            }
        }, $url, [DemoScenarioRunner::class, DemoScenarioRegistry::class, DemoSeedLedger::class, BusinessClock::class, DemoTimelinePlayer::class]);
    }
}
