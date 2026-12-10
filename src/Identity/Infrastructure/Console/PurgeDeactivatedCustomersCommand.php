<?php

namespace App\Identity\Infrastructure\Console;

use App\Identity\Application\PurgeDeactivatedCustomers\PurgeDeactivatedCustomers;
use App\Identity\Application\PurgeDeactivatedCustomers\PurgeDeactivatedCustomersCommand as PurgeCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Anonymizes the customer accounts deactivated by the back office for longer
 * than the retention period (GDPR storage limitation).
 *
 * Meant to be run periodically (cron / Symfony Scheduler), e.g. daily:
 *   0 3 * * *  php bin/console app:customers:purge-deactivated
 */
#[AsCommand(
    name: 'app:customers:purge-deactivated',
    description: 'Anonymize customer accounts deactivated for longer than the retention period',
)]
final class PurgeDeactivatedCustomersCommand extends Command
{
    // Retention period proposed in #66, to be validated (see docs/architecture.md).
    private const DEFAULT_MONTHS = 12;

    public function __construct(
        private readonly PurgeDeactivatedCustomers $purgeDeactivatedCustomers,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('months', null, InputOption::VALUE_REQUIRED, 'Anonymize accounts deactivated at least this many months ago', (string) self::DEFAULT_MONTHS)
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'List the accounts that would be anonymized without changing anything');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $months = $input->getOption('months');
        if (!is_string($months) || !ctype_digit($months) || (int) $months < 1) {
            $io->error('--months must be a positive integer.');

            return Command::INVALID;
        }

        $dryRun = (bool) $input->getOption('dry-run');
        $threshold = (new \DateTimeImmutable())->modify(sprintf('-%d months', (int) $months));

        $result = ($this->purgeDeactivatedCustomers)(new PurgeCommand($threshold, $dryRun));

        foreach ($result->skipped as $id => $reason) {
            $io->warning(sprintf('Customer %d skipped: %s', $id, $reason));
        }

        $io->success(sprintf(
            '%s %d customer account(s) deactivated before %s; %d skipped.',
            $dryRun ? 'Would anonymize' : 'Anonymized',
            count($result->anonymized),
            $threshold->format('Y-m-d'),
            count($result->skipped),
        ));

        return Command::SUCCESS;
    }
}
