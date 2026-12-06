<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\Department;
use App\Service\Clock\BusinessClock;
use App\Service\Demo\Organisation\DemoOrganisationCatalog;
use App\Service\Demo\Scenario\DemoScenarioException;
use App\Service\Demo\Scenario\DemoScenarioKey;
use App\Service\Demo\Scenario\DemoScenarioRegistry;
use App\Service\Demo\Scenario\DemoScenarioRunner;
use App\Service\Demo\Scenario\DemoSeedLedger;
use App\Service\Demo\Scenario\DemoTimelineAction;
use App\Service\Demo\Scenario\DemoTimelinePlayer;
use App\Tests\Wiring\FreshKernel;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Dotenv\Dotenv;

/**
 * Zeitleisten-Spieler gegen eine ISOLIERTE Test-Datenbank (EMATCHEF_TEST_DB_URL; Name `val_*` oder `*_test`, nie `mvdb`).
 * Jeder Test läuft in einer äusseren Transaktion, die zurückgerollt wird.
 */
final class DemoTimelinePlayerIntegrationTest extends TestCase
{
    private const KEY = DemoScenarioKey::MATERIALVERWALTUNG;

    /** @param callable(DemoTimelinePlayer, Department, object, list<string>, EntityManagerInterface): void $test */
    private function withPlayer(callable $test): void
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

        FreshKernel::run(function ($kernel) use ($test): void {
            $c = $kernel->getContainer();
            /** @var EntityManagerInterface $em */
            $em = $c->get('doctrine')->getManager();
            $conn = $em->getConnection();
            $conn->setNestTransactionsWithSavepoints(true);
            $conn->beginTransaction();
            $file = tempnam(sys_get_temp_dir(), 'timeline');
            try {
                $registry = $c->get(DemoScenarioRegistry::class);
                $c->get(DemoScenarioRunner::class)->sync($registry->get(self::KEY));
                $em->clear();

                $catalog = json_decode((string) file_get_contents(DemoOrganisationCatalog::FILE), true, 512, JSON_THROW_ON_ERROR);
                $catalog['scenarios'][self::KEY]['timeline'] = [
                    ['id' => 'second', 'at' => '2027-03-02T10:00:00', 'action' => 'test.note', 'params' => ['n' => 2], 'covers' => ['note:2']],
                    ['id' => 'first', 'at' => '2027-03-01T09:00:00', 'action' => 'test.note', 'params' => ['n' => 1], 'covers' => ['note:1']],
                    ['id' => 'third', 'at' => '2027-03-03T11:00:00', 'action' => 'test.note', 'params' => ['n' => 3]],
                ];
                file_put_contents($file, json_encode($catalog, JSON_THROW_ON_ERROR));

                $clock = $c->get(BusinessClock::class);
                $seen = [];
                $action = new class($clock, $seen) implements DemoTimelineAction {
                    /** @param list<string> $seen */
                    public function __construct(private BusinessClock $clock, public array &$seen)
                    {
                    }

                    public function isIdempotent(): bool
                    {
                        return false;
                    }

                    public function key(): string
                    {
                        return 'test.note';
                    }

                    public function apply(\App\Service\Demo\Scenario\SeedContext $context, \App\Service\Demo\Organisation\SyncReport $report, array $params, \DateTimeImmutable $at): void
                    {
                        $department = $context->requireDepartment();
                        $this->seen[] = $params['n'] . '@' . $this->clock->now($department)->format('Y-m-d H:i');
                    }
                };
                $player = new DemoTimelinePlayer(new DemoOrganisationCatalog($file), $c->get(DemoSeedLedger::class), $clock, $em, [$action]);
                $department = $em->getRepository(Department::class)->findOneBy(['demoScenarioKey' => self::KEY]);
                self::assertInstanceOf(Department::class, $department);
                $test($player, $department, $registry->get(self::KEY), $seen, $em);
            } finally {
                @unlink($file);
                $conn->rollBack();
                $em->clear();
            }
        }, $url, [DemoScenarioRunner::class, DemoScenarioRegistry::class, DemoSeedLedger::class, BusinessClock::class]);
    }

    public function testForwardAppliesOnlyStepsUpToTargetInTimeOrderWithClockAtStepTime(): void
    {
        $this->withPlayer(function (DemoTimelinePlayer $player, Department $d, $scenario, array &$seen): void {
            self::assertSame(2, $player->syncTo($scenario, $d, new \DateTimeImmutable('2027-03-02T12:00:00')));
            self::assertSame(['1@2027-03-01 09:00', '2@2027-03-02 10:00'], $seen);

            // Zweiter Sprung auf denselben Zeitpunkt wendet nichts mehr an; weiter vorwärts nur der fehlende Schritt.
            self::assertSame(0, $player->syncTo($scenario, $d, new \DateTimeImmutable('2027-03-02T12:00:00')));
            self::assertSame(1, $player->syncTo($scenario, $d, new \DateTimeImmutable('2027-03-04T00:00:00')));
            self::assertCount(3, $seen);
        });
    }

    public function testBackwardJumpNeedsResetAndReplaysAfterForgettingSteps(): void
    {
        $this->withPlayer(function (DemoTimelinePlayer $player, Department $d, $scenario, array &$seen): void {
            $player->syncTo($scenario, $d, new \DateTimeImmutable('2027-03-03T12:00:00'));

            $plan = $player->plan($scenario, $d, new \DateTimeImmutable('2027-03-01T12:00:00'));
            self::assertTrue($plan->needsReset());
            self::assertSame(['second', 'third'], array_map(static fn ($s) => $s->id, $plan->beyondTarget));
            try {
                $player->syncTo($scenario, $d, new \DateTimeImmutable('2027-03-01T12:00:00'));
                self::fail('Rückwärtssprung ohne Reset muss verweigert werden.');
            } catch (DemoScenarioException $e) {
                self::assertStringContainsString('Reset', $e->getMessage());
            }

            self::assertSame(3, $player->forgetSteps($scenario));
            $seen = [];
            self::assertSame(1, $player->syncTo($scenario, $d, new \DateTimeImmutable('2027-03-01T12:00:00')));
            self::assertSame(['1@2027-03-01 09:00'], $seen);
        });
    }

    public function testVerifyIgnoresViolationsOfStepsThatAreNotYetPlayed(): void
    {
        $this->withPlayer(function (DemoTimelinePlayer $player, Department $d, $scenario): void {
            $violations = ['Seed-Eintrag «materialverwaltung:note:1» fehlt', 'Seed-Eintrag «materialverwaltung:note:2» fehlt', 'Seed-Eintrag «materialverwaltung:group:x» fehlt'];

            // Nichts abgespielt: beide Notizen stehen noch aus, die Gruppe gehört nicht zur Zeitleiste und bleibt ein Verstoss.
            self::assertSame([$violations[2]], $player->withoutPending($scenario, $d, $violations));

            // Erster Schritt gespielt: sein fehlender Schlüssel ist jetzt ein echter Verstoss, der zweite steht noch aus.
            $player->syncTo($scenario, $d, new \DateTimeImmutable('2027-03-01T12:00:00'));
            self::assertSame([$violations[0], $violations[2]], $player->withoutPending($scenario, $d, $violations));
        });
    }
}
