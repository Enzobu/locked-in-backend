<?php

namespace App\Booking\Infrastructure\Api\Dto;

use App\Booking\Application\OpenReservationLocker\OpenReservationLockerResult;
use App\Booking\Domain\Enum\ReservationStatus;

/**
 * Response of POST /api/reservations/{id}/open.
 */
final class LockerOpeningOutput
{
    public function __construct(
        public readonly int $reservationId,
        // Id of the opened locker.
        public readonly int $locker,
        // "opened", or "already_open" when the door was not closed.
        public readonly string $status,
        // Status of the reservation after the opening ("active" after the first one).
        public readonly ReservationStatus $reservationStatus,
    ) {
    }

    public static function fromResult(OpenReservationLockerResult $result): self
    {
        return new self(
            reservationId: (int) $result->reservation->getId(),
            locker: (int) $result->reservation->getLocker()?->getId(),
            status: $result->command->outcome->value,
            reservationStatus: $result->reservation->getStatus(),
        );
    }
}
