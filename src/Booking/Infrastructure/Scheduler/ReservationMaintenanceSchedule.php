<?php

namespace App\Booking\Infrastructure\Scheduler;

use Symfony\Component\Console\Messenger\RunCommandMessage;
use Symfony\Component\Scheduler\Attribute\AsSchedule;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;
use Symfony\Contracts\Cache\CacheInterface;

/**
 * Reservation lifecycle jobs (#74, #75), reminders (#93), the purge of the
 * payment webhook deduplication (#82) and the invoicing safety net (#91) and the payouts (#98), run by the worker
 * `messenger:consume scheduler_reservations` (service `scheduler` of
 * compose.yml). Each job is a console command, which can also be run by hand.
 *
 * Stateful: after a stop, the last missed run of each job is executed once.
 */
#[AsSchedule('reservations')]
final class ReservationMaintenanceSchedule implements ScheduleProviderInterface
{
    public function __construct(
        private readonly CacheInterface $cache,
    ) {
    }

    public function getSchedule(): Schedule
    {
        return (new Schedule())
            ->stateful($this->cache)
            ->processOnlyLastMissedRun(true)
            ->add(
                // PENDING reservations older than 30 minutes: payment cancelled, slot freed.
                RecurringMessage::every('5 minutes', new RunCommandMessage('app:reservations:expire')),
                // Ended reservations nobody closed: completed, overtime charged, locker freed.
                RecurringMessage::every('5 minutes', new RunCommandMessage('app:reservations:complete-ended')),
                // End-of-reservation reminders (#93): 15 minutes before the end, at the end, overtime started.
                RecurringMessage::every('1 minute', new RunCommandMessage('app:reservations:send-reminders')),
                // Declined overtime charges: retried (3 attempts, 6 hours apart).
                RecurringMessage::every('1 hour', new RunCommandMessage('app:reservations:retry-overtime')),
                // Deduplication table of the payment webhook (#82): events older than 30 days forgotten.
                RecurringMessage::every('1 day', new RunCommandMessage('app:payments:purge-processed-events')),
                // Invoices and credit notes missed by the webhook, failed invoice emails (#91).
                RecurringMessage::every('1 hour', new RunCommandMessage('app:invoices:sync')),
                // Monthly payouts of the companies (#98): created for the last month, then retried until transferred.
                RecurringMessage::every('1 day', new RunCommandMessage('app:payouts:run')),
            );
    }
}
