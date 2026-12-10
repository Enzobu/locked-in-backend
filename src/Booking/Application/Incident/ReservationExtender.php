<?php

namespace App\Booking\Application\Incident;

use App\Booking\Application\Audit\Actor;
use App\Booking\Application\LockerStateService;
use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Enum\ReservationAuditAction;
use App\Booking\Domain\Exception\InvalidExtension;
use App\Booking\Domain\Exception\InvalidReservationTransition;
use App\Booking\Domain\Repository\LockerLookupInterface;
use App\Booking\Domain\Repository\ReservationAuditTrailInterface;
use App\Booking\Domain\Repository\ReservationRepositoryInterface;
use App\Shared\Application\Transaction\TransactionManagerInterface;

/**
 * Free extension of a paid reservation (#99, commercial gesture after an
 * incident): the end moves later, the price does not change. Refused when
 * the locker is booked by someone else on the extra time (checked under the
 * lock of the locker, like a booking).
 */
final class ReservationExtender
{
    public const MAX_EXTENSION_MINUTES = 1440;

    public function __construct(
        private readonly LockerLookupInterface $lockers,
        private readonly ReservationRepositoryInterface $reservations,
        private readonly TransactionManagerInterface $transactions,
        private readonly LockerStateService $lockerState,
        private readonly ReservationAuditTrailInterface $auditTrail,
    ) {
    }

    /**
     * @throws InvalidReservationTransition when the reservation is not CONFIRMED or ACTIVE
     * @throws InvalidExtension             when the locker is booked on the extra time
     */
    public function extend(Reservation $reservation, int $minutes, Actor $actor, ?string $reason, \DateTimeImmutable $now): Reservation
    {
        $minutes = max(1, min(self::MAX_EXTENSION_MINUTES, $minutes));
        $locker = $reservation->getLocker() ?? throw new \LogicException('A reservation always has a locker.');
        $previousEnd = $reservation->getEndsAt() ?? throw new \LogicException('A reservation always has an end.');
        $newEnd = $previousEnd->modify(sprintf('+%d minutes', $minutes));

        $this->transactions->transactional(function () use ($reservation, $locker, $previousEnd, $newEnd): void {
            $this->lockers->lockForBooking($locker);
            if ($this->reservations->findOverlapping($locker, $previousEnd, $newEnd, $reservation->getId()) !== []) {
                throw new InvalidExtension();
            }

            $reservation->extendUntil($newEnd);
            $this->reservations->save($reservation);
        });

        $this->lockerState->saveAndSync($reservation, $now);
        $this->auditTrail->add($actor->entry($reservation, ReservationAuditAction::EXTENDED, $reason, [
            'minutes' => $minutes,
            'previousEndsAt' => $previousEnd->format(\DateTimeInterface::ATOM),
            'endsAt' => $newEnd->format(\DateTimeInterface::ATOM),
        ], $now));

        return $reservation;
    }
}
