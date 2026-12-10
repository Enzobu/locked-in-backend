<?php

namespace App\Booking\Application;

use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Repository\ReservationRepositoryInterface;
use App\Catalog\Domain\Entity\Locker;
use App\Catalog\Domain\Enum\LockerStatus;

/**
 * Keeps a locker's status in sync with its reservations.
 *
 * OUT_OF_ORDER and OFFLINE are hardware-driven states: they are sticky and only
 * cleared by an operator, never by reservation activity. Every other state is
 * derived from the reservations attached to the locker.
 */
final class LockerStateService
{
    private const STICKY_STATUSES = [
        LockerStatus::OUT_OF_ORDER,
        LockerStatus::OFFLINE,
    ];

    public function __construct(
        private readonly ReservationRepositoryInterface $reservations,
    ) {
    }

    /**
     * Saves a reservation whose status just changed, then refreshes its locker.
     */
    public function saveAndSync(Reservation $reservation, ?\DateTimeImmutable $now = null): void
    {
        // Flush the reservation's new status first so the recompute queries
        // read fresh data, then flush the locker's new status.
        $this->reservations->save($reservation);

        $locker = $reservation->getLocker();
        if ($locker === null) {
            return;
        }

        $this->recompute($locker, $now);
        $this->reservations->save($reservation);
    }

    public function recompute(Locker $locker, ?\DateTimeImmutable $now = null): void
    {
        if (in_array($locker->getStatus(), self::STICKY_STATUSES, true)) {
            return;
        }

        $now ??= new \DateTimeImmutable();

        if ($this->reservations->hasOccupyingReservation($locker, $now)) {
            $locker->setStatus(LockerStatus::OCCUPIED);

            return;
        }

        if ($this->reservations->hasActiveReservation($locker, $now)) {
            $locker->setStatus(LockerStatus::RESERVED);

            return;
        }

        $locker->setStatus(LockerStatus::AVAILABLE);
    }
}
