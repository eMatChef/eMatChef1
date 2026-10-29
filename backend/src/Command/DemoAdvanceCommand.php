<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\Clock\BusinessClock;
use App\Service\Demo\DemoEnvironmentGuard;
use App\Service\Demo\Scenario\DemoScenarioException;
use App\Service\Demo\Scenario\DemoScenarioIdentity;
use App\Service\Demo\Scenario\DemoScenarioRegistry;
use App\Service\Demo\Scenario\DemoScenarioRunner;
use App\Service\Demo\Scenario\DemoTimelinePlayer;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:demo:advance', description: 'Erreichte Zeitleisten-Schritte der Demo-Szenarien abspielen (für den Scheduler; nur Demo-Departments, nie beim Seitenaufruf)')]
final class DemoAdvanceCommand extends AbstractDemoScenarioCommand
{
    public function __construct(
        DemoEnvironmentGuard $environmentGuard,
        DemoScenarioRegistry $registry,
        private DemoScenarioRunner $runner,
        private DemoScenarioIdentity $identity,
        private DemoTimelinePlayer $player,
        private BusinessClock $clock,
    ) {
        parent::__construct($environmentGuard, $registry);
    }

    protected function configure(): void
    {
        $this->addScenarioOptions(true);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        if ($this->denied($io)) {
            return Command::FAILURE;
        }
        $scenarios = $this->selectedScenarios($input, $io, true);
        if ($scenarios === null) {
            return Command::FAILURE;
        }
        $failed = false;
        foreach ($scenarios as $scenario) {
            $department = $this->identity->findDepartment($scenario->key());
            if ($department === null || !$this->clock->supportsTravel($department)) {
                $io->note(sprintf('%s: kein Demo-Department mit Zeitreise; übersprungen.', $scenario->key()));
                continue;
            }
            try {
                // Rückwärts liegende Schritte (Uhr zurückgestellt) spielt der Zeitsprung, nie dieser Befehl.
                $applied = $this->runner->withLock($scenario, function () use ($scenario, $department): int {
                    $now = $this->clock->now($department);
                    if ($this->player->plan($scenario, $department, $now)->needsReset()) {
                        return -1;
                    }

                    return $this->player->syncTo($scenario, $department, $now);
                });
            } catch (DemoScenarioException $e) {
                $io->error(sprintf('%s: %s', $scenario->key(), $e->getMessage()));
                $failed = true;
                continue;
            }
            $applied < 0
                ? $io->note(sprintf('%s: Uhr liegt vor angewendeten Schritten; nichts abgespielt (Reset über den Zeitsprung).', $scenario->key()))
                : $io->writeln(sprintf('%s: %d Schritt(e) abgespielt.', $scenario->key(), $applied));
        }

        return $failed ? Command::FAILURE : Command::SUCCESS;
    }
}
