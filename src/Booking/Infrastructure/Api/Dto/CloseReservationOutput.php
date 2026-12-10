<?php

namespace App\Booking\Infrastructure\Api\Dto;

use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Enum\ReservationStatus;
use App\Payment\Domain\Enum\PaymentStatus;

/**
 * Response of POST /api/reservations/{id}/close.
 */
final class CloseReservationOutput
{
    public function __construct(
        public readonly int $reservationId,
        public readonly ReservationStatus $status,
        public readonly ?\DateTimeImmutable $actualEndsAt,
        public readonly int $overtimeMinutes,
        public readonly int $overtimeAmountCents,
        public readonly PaymentStatus $overtimePaymentStatus,
        public readonly ?string $overtimePaymentIntentId,
    ) {
    }

    public static function fromEntity(Reservation $reservation): self
    {
        return new self(
            reservationId: (int) $reservation->getId(),
            status: $reservation->getStatus(),
            actualEndsAt: $reservation->getActualEndsAt(),
            overtimeMinutes: $reservation->getOvertimeMinutes(),
            overtimeAmountCents: $reservation->getOvertimeAmountCents(),
            overtimePaymentStatus: $reservation->getOvertimePaymentStatus(),
            overtimePaymentIntentId: $reservation->getOvertimePaymentIntentId(),
        );
    }
}
