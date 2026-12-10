<?php

namespace App\Booking\Application\Incident;

use App\Booking\Application\Audit\Actor;
use App\Booking\Application\LockerStateService;
use App\Booking\Application\ReservationAvailabilityChecker;
use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Enum\ReservationAuditAction;
use App\Booking\Domain\Enum\ReservationStatus;
use App\Booking\Domain\Exception\FallbackNotAvailable;
use App\Booking\Domain\Exception\InvalidReservationTransition;
use App\Booking\Domain\Exception\LockerNotBookable;
use App\Booking\Domain\Exception\SlotAlreadyBooked;
use App\Booking\Domain\Repository\LockerLookupInterface;
use App\Booking\Domain\Repository\ReservationAuditTrailInterface;
use App\Booking\Domain\Repository\ReservationRepositoryInterface;
use App\Catalog\Domain\Entity\Locker;
use App\Shared\Application\Transaction\TransactionManagerInterface;

/**
 * Moves a paid reservation never opened to another locker (#99), when the
 * booked one does not open. The new locker must be in service and free for
 * the rest of the reservation; the check runs under the lock of the new
 * locker, like a booking (#73). Window and price do not change.
 */
final class LockerReassigner
{
    public function __construct(
        private readonly LockerLookupInterface $lockers,
        private readonly ReservationRepositoryInterface $reservations,
        private readonly TransactionManagerInterface $transactions,
        private readonly LockerStateService $lockerState,
        private readonly ReservationAuditTrailInterface $auditTrail,
    ) {
    }

    /**
     * @param Locker|null $target the locker chosen by the back office; null picks
     *                            the first free locker of the same bay and size
     *
     * @throws InvalidReservationTransition when the reservation is not CONFIRMED
     * @throws FallbackNotAvailable         when no locker of the bay is free
     * @throws LockerNotBookable            when the chosen locker is out of service
     * @throws SlotAlreadyBooked            when the chosen locker is booked
     */
    public function reassign(Reservation $reservation, ?Locker $target, Actor $actor, ?string $reason, \DateTimeImmutable $now): Reservation
    {
        $previous = $reservation->getLocker() ?? throw new \LogicException('A reservation always has a locker.');
        // Fails before any lock when the reservation cannot move.
        if ($reservation->getStatus() !== ReservationStatus::CONFIRMED) {
            throw InvalidReservationTransition::cannot('moved to another locker', $reservation->getStatus());
        }

        $startsAt = max($now, $reservation->getStartsAt() ?? $now);
        $endsAt = $reservation->getEndsAt() ?? throw new \LogicException('A reservation always has an end.');

        $locker = $this->transactions->transactional(function () use ($reservation, $target, $previous, $startsAt, $endsAt): Locker {
            $candidates = $target !== null ? [$target] : $this->lockers->findReplacementCandidates($previous);
            foreach ($candidates as $candidate) {
                if ($candidate === $previous || $candidate->getId() === $previous->getId()) {
                    continue;
                }

                $this->lockers->lockForBooking($candidate);
                if (!ReservationAvailabilityChecker::isInService($candidate)) {
                    if ($target !== null) {
                        throw LockerNotBookable::because($candidate);
                    }
                    continue;
                }
                if ($endsAt > $startsAt && $this->reservations->findOverlapping($candidate, $startsAt, $endsAt, $reservation->getId()) !== []) {
                    if ($target !== null) {
                        throw new SlotAlreadyBooked();
                    }
                    continue;
                }

                $reservation->reassignTo($candidate);
                $this->reservations->save($reservation);

                return $candidate;
            }

            throw $target !== null ? new SlotAlreadyBooked() : FallbackNotAvailable::noLockerAvailable();
        });

        $this->lockerState->saveAndSync($reservation, $now);
        $this->lockerState->recompute($previous, $now);
        $this->reservations->save($reservation);

        $this->auditTrail->add($actor->entry($reservation, ReservationAuditAction::LOCKER_REASSIGNED, $reason, [
            'fromLockerId' => $previous->getId(),
            'fromLockerNumber' => $previous->getNumber(),
            'toLockerId' => $locker->getId(),
            'toLockerNumber' => $locker->getNumber(),
        ], $now));

        return $reservation;
    }
}
