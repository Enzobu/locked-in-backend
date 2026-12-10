<?php

namespace App\Booking\Infrastructure\Api\Dto;

use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Enum\ReservationStatus;
use App\Payment\Domain\Enum\PaymentStatus;

/**
 * Response of POST /api/reservations/{id}/close, always 200 once the
 * reservation is completed (#75). When the overtime could not be charged,
 * overtimeOutstanding is true: the app offers to pay it with
 * POST /api/reservations/{id}/overtime-payment.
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
        // True while the overtime is unpaid: no new reservation until it is settled.
        public readonly bool $overtimeOutstanding,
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
            overtimeOutstanding: $reservation->hasOutstandingOvertime(),
        );
    }
}
