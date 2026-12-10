<?php

namespace App\Booking\Infrastructure\Console;

use App\Booking\Application\CompleteEndedReservations\CompleteEndedReservations;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Completes the reservations the customer did not close (#74): CONFIRMED ones
 * as soon as their slot has ended, ACTIVE ones after a grace delay, with the
 * overtime charged. Run by the scheduler (ReservationMaintenanceSchedule).
 */
#[AsCommand(
    name: 'app:reservations:complete-ended',
    description: 'Complete the ended reservations nobody closed, charge their overtime and free their lockers',
)]
final class CompleteEndedReservationsCommand extends Command
{
    public function __construct(
        private readonly CompleteEndedReservations $completeEndedReservations,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption(
            'active-grace',
            null,
            InputOption::VALUE_REQUIRED,
            'Minutes after the end of an ACTIVE reservation before it is closed automatically',
            (string) CompleteEndedReservations::DEFAULT_ACTIVE_GRACE_MINUTES,
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $grace = max(0, (int) $input->getOption('active-grace'));
        $completed = ($this->completeEndedReservations)(new \DateTimeImmutable(), $grace);

        (new SymfonyStyle($input, $output))->success(sprintf(
            'Completed %d unused reservation(s) and %d overdue active reservation(s).',
            $completed['unused'],
            $completed['overdue'],
        ));

        return Command::SUCCESS;
    }
}
