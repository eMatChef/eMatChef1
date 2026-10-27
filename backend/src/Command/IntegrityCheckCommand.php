<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\Integrity\IntegrityChecker;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:integrity:check', description: 'Prüft Rollen, Adminrollen, IDs und QR-Codes (nur lesend)')]
final class IntegrityCheckCommand extends Command
{
    public function __construct(private readonly IntegrityChecker $checker)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $violations = $this->checker->check();
        foreach ($violations as $v) {
            $output->writeln('<error>' . $v . '</error>');
        }
        $output->writeln($violations === [] ? '<info>Integrität OK.</info>' : sprintf('%d Verstösse.', count($violations)));

        return $violations === [] ? Command::SUCCESS : Command::FAILURE;
    }
}
