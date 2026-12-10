<?php

namespace App\Booking\Application\OpenReservationLocker;

use App\Booking\Application\LockerStateService;
use App\Booking\Domain\Enum\ReservationStatus;
use App\Booking\Domain\Exception\LockerStillOccupied;
use App\Booking\Domain\Exception\OutsideOpeningWindow;
use App\Booking\Domain\Exception\ReservationNotFound;
use App\Booking\Domain\Exception\ReservationNotOpenable;
use App\Booking\Domain\Exception\TooManyOpeningAttempts;
use App\Booking\Domain\Repository\ReservationRepositoryInterface;
use App\Booking\Domain\Service\LockerAccessPolicy;
use App\Device\Application\OpenLocker\OpenLocker;
use App\Device\Application\OpenLocker\OpenLockerCommand;
use App\Identity\Domain\Entity\Customer;

/**
 * Opens the locker of a reservation for its customer (#58), after checking
 * that the reservation is theirs, paid, and in its opening window
 * (LockerAccessPolicy). The first successful opening starts the reservation
 * (CONFIRMED -> ACTIVE).
 *
 * Every attempt on an existing reservation is journaled as a LockerAction:
 * REFUSED by the rules here, then SUCCESS or FAILED by Device's OpenLocker.
 */
final class OpenReservationLocker
{
    public function __construct(
        private readonly ReservationRepositoryInterface $reservations,
        private readonly LockerAccessPolicy $policy,
        private readonly LockerOpeningAttempts $attempts,
        private readonly OpenLocker $openLocker,
        private readonly LockerStateService $lockerState,
    ) {
    }

    /**
     * @throws TooManyOpeningAttempts
     * @throws ReservationNotFound    when the reservation does not exist or belongs to another customer
     * @throws ReservationNotOpenable when it is not paid, or not CONFIRMED or ACTIVE
     * @throws OutsideOpeningWindow
     * @throws LockerStillOccupied    when another reservation on the locker is still in use
     */
    public function __invoke(OpenReservationLockerCommand $command): OpenReservationLockerResult
    {
        $this->attempts->throttleCustomer($command->customer);

        return $this->open($command->reservationId, $command->customer);
    }

    private function open(int $reservationId, Customer $customer): OpenReservationLockerResult
    {
        $reservation = $this->reservations->findById($reservationId)
            ?? throw new ReservationNotFound($reservationId);
        $locker = $reservation->getLocker() ?? throw new \LogicException('A reservation always has a locker.');

        if (!$reservation->isOwnedBy($customer)) {
            // Same answer as an unknown reservation: its existence is not revealed.
            $this->attempts->refuse(new ReservationNotFound($reservationId), $locker, $customer, $reservation);
        }

        $now = new \DateTimeImmutable();
        try {
            $this->policy->assertCanOpen($reservation, $now);
            if ($this->reservations->hasOtherActiveReservation($locker, (int) $reservation->getId())) {
                throw new LockerStillOccupied();
            }
        } catch (ReservationNotOpenable|OutsideOpeningWindow|LockerStillOccupied $e) {
            $this->attempts->refuse($e, $locker, $customer, $reservation);
        }

        $this->attempts->throttleLocker($locker);

        $result = ($this->openLocker)(new OpenLockerCommand($locker, $customer, $reservation));

        if ($result->isSuccessful() && $reservation->getStatus() === ReservationStatus::CONFIRMED) {
            $reservation->start();
            $this->lockerState->saveAndSync($reservation, $now);
        }

        return new OpenReservationLockerResult($reservation, $result);
    }
}
