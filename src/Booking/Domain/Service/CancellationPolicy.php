<?php

namespace App\Booking\Domain\Service;

use App\Booking\Domain\Entity\Reservation;

/**
 * Refund granted by a cancellation (#76): a paid reservation cancelled
 * before its start is refunded in full; from its start (the locker was
 * blocked for the customer) it is not refunded. The back office can
 * override it (#88).
 */
final class CancellationPolicy
{
    public static function grantsRefund(Reservation $reservation, \DateTimeImmutable $now): bool
    {
        $startsAt = $reservation->getStartsAt();

        return $reservation->isPaid() && ($startsAt === null || $now < $startsAt);
    }
}
