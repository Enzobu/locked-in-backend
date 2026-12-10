<?php

namespace App\Booking\Infrastructure\Console;

use App\Booking\Application\SendReservationReminders\SendReservationReminders;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Sends the end-of-reservation reminders that are due (#93). Run every
 * minute by the scheduler (ReservationMaintenanceSchedule).
 */
#[AsCommand(
    name: 'app:reservations:send-reminders',
    description: 'Send the due end-of-reservation reminders (email and push)',
)]
final class SendReservationRemindersCommand extends Command
{
    public function __construct(
        private readonly SendReservationReminders $sendReservationReminders,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $sent = ($this->sendReservationReminders)(new \DateTimeImmutable());

        (new SymfonyStyle($input, $output))->success(sprintf('Sent %d reminder(s).', $sent));

        return Command::SUCCESS;
    }
}
