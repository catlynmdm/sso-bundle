<?php

declare(strict_types=1);

namespace Catlyn\SsoBundle\Command;

use Catlyn\SsoBundle\Log\LoginLogRepository;
use Catlyn\SsoBundle\Settings\SettingsStore;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'catlyn:sso:purge-logs', description: 'Delete login log entries older than the retention period')]
final class PurgeLogsCommand extends Command
{
    public function __construct(
        private readonly LoginLogRepository $logs,
        private readonly SettingsStore $settings,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('days', null, InputOption::VALUE_REQUIRED, 'Override the retention period from the settings');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $days = (int) ($input->getOption('days') ?? $this->settings->get('log_retention_days'));
        if ($days < 1) {
            $output->writeln('<error>Retention must be at least 1 day.</error>');

            return Command::INVALID;
        }

        $deleted = $this->logs->purgeOlderThan($days);
        $output->writeln(sprintf('Deleted %d log entries older than %d days.', $deleted, $days));

        return Command::SUCCESS;
    }
}
