<?php

namespace App\Booking\Application\ExpireStaleReservations;

use App\Booking\Application\LockerStateService;
use App\Booking\Domain\Repository\ReservationRepositoryInterface;

/**
 * Expires unpaid PENDING reservations created at or before a threshold and
 * frees their lockers, so a payment that is never completed does not block a
 * locker forever.
 */
final class ExpireStaleReservations
{
    public function __construct(
        private readonly ReservationRepositoryInterface $reservations,
        private readonly LockerStateService $lockerState,
    ) {
    }

    /**
     * @return int number of expired reservations
     */
    public function __invoke(\DateTimeImmutable $createdBefore): int
    {
        $expired = 0;
        foreach ($this->reservations->findExpirablePending($createdBefore) as $reservation) {
            if ($reservation->expire()) {
                $this->lockerState->saveAndSync($reservation);
                ++$expired;
            }
        }

        return $expired;
    }
}
