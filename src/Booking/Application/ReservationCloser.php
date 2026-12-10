<?php

namespace App\Booking\Application;

use App\Booking\Application\Notification\ReservationNotifier;
use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Enum\ReservationStatus;
use App\Booking\Domain\Exception\InvalidReservationTransition;
use App\Booking\Domain\Service\ReservationPricingService;

/**
 * Completes a reservation at the server time, by the customer or by the
 * scheduler (#74, #75):
 *
 * - an ACTIVE reservation (locker opened) ends now; the overtime past endsAt
 *   is charged off session;
 * - a CONFIRMED reservation (locker never opened) ends at the earliest of now
 *   and endsAt, without overtime: the customer could not use the locker after
 *   endsAt.
 *
 * Then the locker status is recomputed, which frees it.
 */
final class ReservationCloser
{
    public function __construct(
        private readonly ReservationPricingService $pricing,
        private readonly OvertimeCharger $overtimeCharger,
        private readonly LockerStateService $lockerState,
        private readonly ReservationNotifier $notifier,
    ) {
    }

    /**
     * @return bool false when an overtime is due and could not be charged
     *
     * @throws InvalidReservationTransition when the reservation is not CONFIRMED or ACTIVE
     */
    public function close(Reservation $reservation, \DateTimeImmutable $now): bool
    {
        $locker = $reservation->getLocker() ?? throw new \LogicException('A reservation always has a locker.');
        $plannedEndsAt = $reservation->getEndsAt() ?? throw new \LogicException('A reservation always has an end.');

        if ($reservation->getStatus() === ReservationStatus::ACTIVE) {
            $overtime = $this->pricing->computeOvertime($locker, $plannedEndsAt, $now);
            $reservation->complete($now, $overtime['overtimeMinutes'], $overtime['overtimeAmountCents']);
        } else {
            $reservation->complete(min($now, $plannedEndsAt), 0, 0);
        }

        $charged = true;
        if ($reservation->getOvertimeAmountCents() > 0) {
            // Saved before the call to the provider, so a concurrent close sees
            // the reservation completed; the idempotency key covers the race.
            $this->lockerState->saveAndSync($reservation, $now);
            $charged = $this->overtimeCharger->charge($reservation, $now);
        }

        $this->lockerState->saveAndSync($reservation, $now);
        // Overtime: the customer is told the amount and whether it was paid (#90).
        $this->notifier->overtimeCharged($reservation);

        return $charged;
    }
}
