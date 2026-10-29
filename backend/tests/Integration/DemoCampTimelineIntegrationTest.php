<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\Department;
use App\Entity\Group;
use App\Service\Clock\BusinessClock;
use App\Service\Demo\Scenario\DemoScenarioException;
use App\Service\Demo\Scenario\DemoScenarioKey;
use App\Service\Demo\Scenario\DemoScenarioRegistry;
use App\Service\Demo\Scenario\DemoScenarioRunner;
use App\Service\Demo\Scenario\DemoSeedLedger;
use App\Service\Demo\Scenario\DemoTimelineJump;
use App\Tests\Wiring\FreshKernel;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Dotenv\Dotenv;

/** Zeitleiste «Grossanlass Camp»: fester Ausgangspunkt 2027, Schritte über die echten Dienste (ISOLIERTE Test-Datenbank). */
final class DemoCampTimelineIntegrationTest extends TestCase
{
    public function testCampStartsAtItsFixedOriginAndPlaysItsStepsOnJumps(): void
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
                $runner = $c->get(DemoScenarioRunner::class);
                $runner->sync($registry->get(DemoScenarioKey::MATERIALVERWALTUNG));
                $runner->sync($registry->get(DemoScenarioKey::GROSSANLASS_CAMP));
                $em->clear();
                $department = $em->getRepository(Department::class)->findOneBy(['demoScenarioKey' => DemoScenarioKey::GROSSANLASS_CAMP]);
                self::assertInstanceOf(Department::class, $department);
                $clock = $c->get(BusinessClock::class);
                self::assertSame('2027-05-12', $clock->now($department)->format('Y-m-d'));
                self::assertSame('2027-07-12', $department->getGrossanlassConfig()->getPlannedEventStart()->format('Y-m-d'));

                $jump = $c->get(DemoTimelineJump::class);
                $names = static fn (): array => array_map(static fn (Group $g): string => $g->getName(), $em->getRepository(Group::class)->findBy(['departmentId' => $department->getId()]));
                self::assertNotContains('Sanität', $names());

                self::assertSame('done', $jump->jump($department, new \DateTimeImmutable('2027-05-21T08:00:00'), false)['status']);
                self::assertContains('Sanität', $names());

                self::assertSame('done', $jump->jump($department, new \DateTimeImmutable('2027-06-16T08:00:00'), false)['status']);
                $em->clear();
                $department = $em->getRepository(Department::class)->findOneBy(['demoScenarioKey' => DemoScenarioKey::GROSSANLASS_CAMP]);
                self::assertStringContainsString('Anreise Samstag', $department->getGrossanlassConfig()->getNotes());

                // Camp hat noch keinen Reset: Rückwärts wird nach der Rückfrage verweigert, nichts geht still verloren.
                self::assertSame('confirm', $jump->jump($department, new \DateTimeImmutable('2027-05-13T08:00:00'), false)['status']);
                $this->expectException(DemoScenarioException::class);
                $jump->jump($department, new \DateTimeImmutable('2027-05-13T08:00:00'), true);
            } finally {
                $conn->rollBack();
                $em->clear();
            }
        }, $url, [DemoScenarioRunner::class, DemoScenarioRegistry::class, DemoSeedLedger::class, BusinessClock::class, DemoTimelineJump::class]);
    }
}
