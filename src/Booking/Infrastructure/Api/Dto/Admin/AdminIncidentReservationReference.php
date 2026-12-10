<?php

namespace App\Booking\Infrastructure\Api\Dto\Admin;

use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Enum\ReservationStatus;
use App\Payment\Domain\Enum\RefundStatus;

/**
 * Reservation of an admin incident, with what the support needs to choose a
 * remedy.
 */
final class AdminIncidentReservationReference
{
    public function __construct(
        public readonly ?int $id,
        public readonly ?string $publicCode,
        public readonly ReservationStatus $status,
        public readonly ?\DateTimeImmutable $startsAt,
        public readonly ?\DateTimeImmutable $endsAt,
        public readonly ?int $lockerId,
        public readonly int $refundableAmountCents,
        public readonly RefundStatus $refundStatus,
    ) {
    }

    public static function fromEntity(Reservation $reservation): self
    {
        return new self(
            $reservation->getId(),
            $reservation->getPublicCode(),
            $reservation->getStatus(),
            $reservation->getStartsAt(),
            $reservation->getEndsAt(),
            $reservation->getLocker()?->getId(),
            $reservation->getRefundableAmountCents(),
            $reservation->getRefundStatus(),
        );
    }
}
