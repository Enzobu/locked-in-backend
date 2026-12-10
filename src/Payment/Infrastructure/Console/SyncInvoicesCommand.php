<?php

namespace App\Payment\Infrastructure\Console;

use App\Payment\Application\SyncInvoices\SyncInvoices;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Safety net of the invoicing (#91): issues the invoices and credit notes due
 * by the reservations updated in the last days, then retries the failed
 * emails. Run every hour by the scheduler (ReservationMaintenanceSchedule).
 * --days=0 goes through every reservation (first run, recovery).
 */
#[AsCommand(
    name: 'app:invoices:sync',
    description: 'Issue the missing invoices and credit notes, and email the documents not sent yet',
)]
final class SyncInvoicesCommand extends Command
{
    public const DEFAULT_DAYS = 7;

    public function __construct(
        private readonly SyncInvoices $syncInvoices,
        private readonly ClockInterface $clock,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('days', null, InputOption::VALUE_REQUIRED, 'Reservations updated in the last N days (0: all)', (string) self::DEFAULT_DAYS);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $days = $input->getOption('days');
        if (!is_string($days) || !ctype_digit($days)) {
            $io->error('--days must be a positive integer (0: all reservations).');

            return Command::INVALID;
        }

        $since = (int) $days === 0
            ? new \DateTimeImmutable('@0')
            : $this->clock->now()->modify(sprintf('-%d days', (int) $days));
        $result = ($this->syncInvoices)($since);

        $message = sprintf('Issued %d document(s), emailed %d document(s) not sent yet.', $result->issued, $result->emailed);
        if ($result->failed > 0) {
            $io->error($message.' A reservation failed and stopped the run: see the logs.');

            return Command::FAILURE;
        }

        $io->success($message);

        return Command::SUCCESS;
    }
}
