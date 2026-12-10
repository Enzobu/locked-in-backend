<?php

namespace App\Booking\Application\CreateReservation;

use App\Booking\Application\ReservationAvailabilityChecker;
use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Exception\InvalidBookingWindow;
use App\Booking\Domain\Exception\LockerNotBookable;
use App\Booking\Domain\Exception\LockerNotFound;
use App\Booking\Domain\Exception\OutstandingOvertimeDue;
use App\Booking\Domain\Exception\SlotAlreadyBooked;
use App\Booking\Domain\Repository\LockerLookupInterface;
use App\Booking\Domain\Repository\ReservationRepositoryInterface;
use App\Shared\Application\Transaction\TransactionManagerInterface;

/**
 * Holds a locker slot: creates a PENDING reservation after checking the
 * slot is bookable. The lock, the check and the insert run in one
 * transaction, so two concurrent requests cannot book overlapping slots.
 */
final class CreateReservation
{
    public function __construct(
        private readonly LockerLookupInterface $lockers,
        private readonly ReservationRepositoryInterface $reservations,
        private readonly ReservationAvailabilityChecker $availabilityChecker,
        private readonly TransactionManagerInterface $transactions,
    ) {
    }

    /**
     * @throws LockerNotFound
     * @throws OutstandingOvertimeDue when an overtime of the customer is still unpaid
     * @throws InvalidBookingWindow
     * @throws LockerNotBookable
     * @throws SlotAlreadyBooked
     */
    public function __invoke(CreateReservationCommand $command): Reservation
    {
        $locker = $this->lockers->findLocker($command->lockerId) ?? throw new LockerNotFound();

        if ($this->reservations->hasOutstandingOvertime($command->customer)) {
            throw new OutstandingOvertimeDue();
        }

        $now = new \DateTimeImmutable();

        $reservation = (new Reservation())
            ->setCustomer($command->customer)
            ->setLocker($locker)
            ->setStartsAt($command->startsAt)
            ->setEndsAt($command->endsAt)
            ->setCurrency('eur')
            ->setPlannedAmountCents($command->plannedAmountCents);
        $reservation->recordPayment(null, $command->paymentStatus);

        $this->transactions->transactional(function () use ($locker, $command, $reservation, $now): void {
            $this->lockers->lockForBooking($locker);
            $this->availabilityChecker->assertBookable($locker, $command->startsAt, $command->endsAt, $now);
            $this->reservations->save($reservation);
        });

        return $reservation;
    }
}
