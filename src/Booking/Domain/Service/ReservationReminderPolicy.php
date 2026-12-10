<?php

namespace App\Booking\Domain\Service;

use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Enum\ReservationReminder;
use App\Booking\Domain\Enum\ReservationStatus;

/**
 * When the end-of-reservation reminders are due (#93). Only an ACTIVE
 * reservation (locker opened) gets them: it is the only one that can run
 * into overtime.
 *
 * - ENDING_SOON: 15 minutes before endsAt;
 * - ENDED: at endsAt;
 * - OVERTIME: at the end of the grace period, when the overtime starts to be charged.
 */
final class ReservationReminderPolicy
{
    public const ENDING_SOON_MINUTES = 15;

    /**
     * The latest reminder due at $now, null when none is due yet. Reminders
     * missed while the scheduler was stopped are not sent afterwards: only
     * the latest due one is.
     */
    public function dueReminder(Reservation $reservation, \DateTimeImmutable $now): ?ReservationReminder
    {
        $endsAt = $reservation->getEndsAt();
        if ($reservation->getStatus() !== ReservationStatus::ACTIVE || $endsAt === null) {
            return null;
        }

        $due = match (true) {
            $now >= $endsAt->modify(sprintf('+%d minutes', ReservationPricingService::OVERTIME_GRACE_MINUTES)) => ReservationReminder::OVERTIME,
            $now >= $endsAt => ReservationReminder::ENDED,
            $now >= $endsAt->modify(sprintf('-%d minutes', self::ENDING_SOON_MINUTES)) => ReservationReminder::ENDING_SOON,
            default => null,
        };

        return $due !== null && $due->isAfter($reservation->getLastReminder()) ? $due : null;
    }

    /**
     * Reservations ending at or before this limit may have a reminder due.
     */
    public function horizon(\DateTimeImmutable $now): \DateTimeImmutable
    {
        return $now->modify(sprintf('+%d minutes', self::ENDING_SOON_MINUTES));
    }
}
