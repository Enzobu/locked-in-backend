<?php

namespace App\Booking\Application\CompleteEndedReservations;

use App\Booking\Application\ReservationCloser;
use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Repository\ReservationRepositoryInterface;
use Psr\Log\LoggerInterface;

/**
 * Automatic completion of the reservations the customer did not close (#74):
 *
 * - CONFIRMED (locker never opened) as soon as the slot has ended: the locker
 *   can no longer be opened, nothing is inside;
 * - ACTIVE once the slot has ended for more than the grace delay: the overtime
 *   up to the automatic close is charged, and the locker is freed for the next
 *   reservation. The customer can no longer open it (support opens it).
 */
final class CompleteEndedReservations
{
    /**
     * Delay after endsAt before an ACTIVE reservation is closed automatically.
     * It bounds the overtime charged to a customer who forgot to close.
     */
    public const DEFAULT_ACTIVE_GRACE_MINUTES = 120;

    public function __construct(
        private readonly ReservationRepositoryInterface $reservations,
        private readonly ReservationCloser $closer,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @return array{unused: int, overdue: int} number of completed reservations, by kind
     */
    public function __invoke(\DateTimeImmutable $now, int $activeGraceMinutes = self::DEFAULT_ACTIVE_GRACE_MINUTES): array
    {
        $endedBefore = $now->modify(sprintf('-%d minutes', max(0, $activeGraceMinutes)));

        return [
            'unused' => $this->closeAll($this->reservations->findEndedConfirmed($now), $now),
            'overdue' => $this->closeAll($this->reservations->findOverdueActive($endedBefore), $now),
        ];
    }

    /**
     * @param list<Reservation> $reservations
     */
    private function closeAll(array $reservations, \DateTimeImmutable $now): int
    {
        $closed = 0;
        foreach ($reservations as $reservation) {
            try {
                $this->closer->close($reservation, $now);
                ++$closed;
            } catch (\DomainException $e) {
                // Changed by a concurrent request since it was read: skip it.
                $this->logger->warning('Reservation {id} not completed automatically: {error}', [
                    'id' => $reservation->getId(),
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $closed;
    }
}
