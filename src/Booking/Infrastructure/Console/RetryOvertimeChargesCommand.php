<?php

namespace App\Booking\Infrastructure\Console;

use App\Booking\Application\RetryOvertimeCharges\RetryOvertimeCharges;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Retries the declined overtime charges (#75). Run by the scheduler
 * (ReservationMaintenanceSchedule).
 */
#[AsCommand(
    name: 'app:reservations:retry-overtime',
    description: 'Retry the declined off-session overtime charges',
)]
final class RetryOvertimeChargesCommand extends Command
{
    public function __construct(
        private readonly RetryOvertimeCharges $retryOvertimeCharges,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $result = ($this->retryOvertimeCharges)(new \DateTimeImmutable());

        (new SymfonyStyle($input, $output))->success(sprintf(
            'Retried %d overtime charge(s), %d paid.',
            $result['retried'],
            $result['paid'],
        ));

        return Command::SUCCESS;
    }
}
