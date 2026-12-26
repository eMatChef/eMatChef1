<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\Mail\MailSendLogStore;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:mail-log:purge',
    description: 'Löscht Einträge des Mail-Versandprotokolls (log_system_mail) nach der Aufbewahrungsfrist'
)]
final class PurgeSystemMailLogCommand extends Command
{
    public function __construct(private readonly MailSendLogStore $mailLog)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('dry-run', null, InputOption::VALUE_NONE, 'Nur ankündigen, nichts löschen');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        if ((bool) $input->getOption('dry-run')) {
            $io->note(sprintf('Dry-run: %d Mail-Protokolleintrag/-einträge älter als %d Tage würden gelöscht.', $this->mailLog->countExpired(), MailSendLogStore::RETENTION_DAYS));

            return Command::SUCCESS;
        }

        $count = $this->mailLog->purgeExpired();
        $io->success(sprintf('%d Mail-Protokolleintrag/-einträge gelöscht (älter als %d Tage).', $count, MailSendLogStore::RETENTION_DAYS));

        return Command::SUCCESS;
    }
}
