<?php

namespace App\Payment\Infrastructure\Console;

use App\Payment\Application\CreatePayouts\CreatePayouts;
use App\Payment\Application\Invoicing\InvoicingSettings;
use App\Payment\Application\Payout\PayoutPeriod;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Creates the payouts of the companies for a month (the last complete one by
 * default) and transfers every payout still due (#98). Run daily by the
 * scheduler (ReservationMaintenanceSchedule): the payouts of a month are
 * created on the 1st of the next one, then retried until transferred.
 */
#[AsCommand(
    name: 'app:payouts:run',
    description: 'Create the monthly payouts of the companies and transfer those due',
)]
final class RunPayoutsCommand extends Command
{
    public function __construct(
        private readonly CreatePayouts $createPayouts,
        private readonly InvoicingSettings $settings,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('month', null, InputOption::VALUE_REQUIRED, 'Month of the sales, YYYY-MM (default: the last complete month)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $month = $input->getOption('month');
        $period = null;
        if ($month !== null) {
            $date = is_string($month) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) === 1
                ? \DateTimeImmutable::createFromFormat('!Y-m-d', $month.'-01', $this->settings->timezone())
                : false;
            if ($date === false) {
                $io->error('--month must be a month, YYYY-MM.');

                return Command::INVALID;
            }
            $period = PayoutPeriod::month($date, $this->settings->timezone());
        }

        $result = ($this->createPayouts)($period);

        $io->success(sprintf(
            'Created %d payout(s); transferred %d, refused %d, waiting %d (account not active or provider unavailable).',
            $result->created,
            $result->paid,
            $result->failed,
            $result->waiting,
        ));

        return Command::SUCCESS;
    }
}
