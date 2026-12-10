<?php

namespace App\Booking\Domain\Service;

use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Enum\ReservationStatus;
use App\Booking\Domain\Exception\OutsideOpeningWindow;
use App\Booking\Domain\Exception\ReservationNotOpenable;

/**
 * When a reservation gives access to its locker (#58). Ownership is checked
 * by the caller.
 *
 * - the reservation is CONFIRMED or ACTIVE and its initial payment succeeded;
 * - from EARLY_ACCESS_MINUTES before startsAt;
 * - until endsAt for a CONFIRMED reservation (never opened, so nothing inside);
 * - with no end for an ACTIVE reservation: the customer must always be able to
 *   take their belongings back, the overtime is charged when it is closed.
 */
final class LockerAccessPolicy
{
    public const EARLY_ACCESS_MINUTES = 15;

    /**
     * @throws ReservationNotOpenable when the reservation does not give access (403)
     * @throws OutsideOpeningWindow   when it does, but not at $now (409)
     */
    public function assertCanOpen(Reservation $reservation, \DateTimeImmutable $now): void
    {
        $status = $reservation->getStatus();

        if ($status === ReservationStatus::PENDING) {
            throw ReservationNotOpenable::notPaid();
        }

        if (!in_array($status, ReservationStatus::paidAndOpen(), true)) {
            throw ReservationNotOpenable::status($status);
        }

        if (!$reservation->isPaid()) {
            throw ReservationNotOpenable::notPaid();
        }

        $startsAt = $reservation->getStartsAt() ?? throw new \LogicException('A reservation always has a start.');
        $endsAt = $reservation->getEndsAt() ?? throw new \LogicException('A reservation always has an end.');

        $opensAt = $startsAt->modify(sprintf('-%d minutes', self::EARLY_ACCESS_MINUTES));
        if ($now < $opensAt) {
            throw OutsideOpeningWindow::tooEarly($opensAt);
        }

        if ($status === ReservationStatus::CONFIRMED && $now > $endsAt) {
            throw OutsideOpeningWindow::ended($endsAt);
        }
    }
}
