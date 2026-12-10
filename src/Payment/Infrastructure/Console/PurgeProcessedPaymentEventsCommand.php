<?php

namespace App\Payment\Infrastructure\Console;

use App\Payment\Application\PurgeProcessedPaymentEvents\PurgeProcessedPaymentEvents;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Purges the deduplication table of the payment webhook (#82). Run daily by
 * the scheduler (ReservationMaintenanceSchedule).
 */
#[AsCommand(
    name: 'app:payments:purge-processed-events',
    description: 'Forget the payment provider events processed before the retention period',
)]
final class PurgeProcessedPaymentEventsCommand extends Command
{
    public function __construct(
        private readonly PurgeProcessedPaymentEvents $purgeProcessedPaymentEvents,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption(
            'older-than',
            null,
            InputOption::VALUE_REQUIRED,
            sprintf('Retention in days (at least %d)', PurgeProcessedPaymentEvents::DEFAULT_RETENTION_DAYS),
            (string) PurgeProcessedPaymentEvents::DEFAULT_RETENTION_DAYS,
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $days = $input->getOption('older-than');
        if (!is_string($days) || !ctype_digit($days) || (int) $days < PurgeProcessedPaymentEvents::DEFAULT_RETENTION_DAYS) {
            $io->error(sprintf('--older-than must be an integer of at least %d (days).', PurgeProcessedPaymentEvents::DEFAULT_RETENTION_DAYS));

            return Command::INVALID;
        }

        $deleted = ($this->purgeProcessedPaymentEvents)(new \DateTimeImmutable(), (int) $days);

        $io->success(sprintf('Forgot %d payment event(s) processed more than %d days ago.', $deleted, (int) $days));

        return Command::SUCCESS;
    }
}
