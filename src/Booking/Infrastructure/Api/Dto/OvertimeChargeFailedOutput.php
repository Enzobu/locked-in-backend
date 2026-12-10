<?php

namespace App\Booking\Infrastructure\Api\Dto;

use App\Booking\Domain\Entity\Reservation;
use App\Payment\Domain\Enum\PaymentStatus;

/**
 * Response of POST /api/reservations/{id}/close (HTTP 402) when the
 * reservation was completed but the overtime charge failed.
 */
final class OvertimeChargeFailedOutput
{
    public function __construct(
        public readonly int $reservationId,
        public readonly string $message,
        public readonly int $overtimeMinutes,
        public readonly int $overtimeAmountCents,
        // Status of the overtime charge.
        public readonly PaymentStatus $status,
    ) {
    }

    public static function fromEntity(Reservation $reservation): self
    {
        return new self(
            reservationId: (int) $reservation->getId(),
            message: 'Overtime detected but off-session charge failed.',
            overtimeMinutes: $reservation->getOvertimeMinutes(),
            overtimeAmountCents: $reservation->getOvertimeAmountCents(),
            status: $reservation->getOvertimePaymentStatus(),
        );
    }
}
