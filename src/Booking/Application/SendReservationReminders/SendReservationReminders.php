<?php

namespace App\Booking\Application\SendReservationReminders;

use App\Booking\Application\Notification\ReservationNotifier;
use App\Booking\Domain\Repository\ReservationRepositoryInterface;
use App\Booking\Domain\Service\ReservationReminderPolicy;

/**
 * Sends the end-of-reservation reminders that are due (#93): 15 minutes
 * before the end (email and push), at the end, and when the overtime starts
 * to be charged (push). Run every minute by the scheduler.
 *
 * The reminder is recorded on the reservation before it is sent: a reminder
 * is sent at most once, even if the job runs twice.
 */
final class SendReservationReminders
{
    public function __construct(
        private readonly ReservationRepositoryInterface $reservations,
        private readonly ReservationReminderPolicy $policy,
        private readonly ReservationNotifier $notifier,
    ) {
    }

    /**
     * @return int number of reminders sent
     */
    public function __invoke(\DateTimeImmutable $now): int
    {
        $sent = 0;
        foreach ($this->reservations->findActiveEndingBefore($this->policy->horizon($now)) as $reservation) {
            $reminder = $this->policy->dueReminder($reservation, $now);
            if ($reminder === null || !$reservation->recordReminder($reminder)) {
                continue;
            }

            $this->reservations->save($reservation);
            $this->notifier->reminder($reservation, $reminder);
            ++$sent;
        }

        return $sent;
    }
}
