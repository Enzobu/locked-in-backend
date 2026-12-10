<?php

namespace App\Identity\Infrastructure\Api\Dto;

use App\Booking\Domain\Entity\Reservation;

/**
 * A reservation of the customer in the data export, with its payments.
 */
final class ExportedReservationOutput
{
    public function __construct(
        public readonly ?int $id,
        public readonly ?int $lockerId,
        public readonly ?\DateTimeImmutable $startsAt,
        public readonly ?\DateTimeImmutable $endsAt,
        public readonly string $status,
        public readonly int $plannedAmountCents,
        public readonly string $currency,
        public readonly ?string $paymentId,
        public readonly string $paymentStatus,
        public readonly ?\DateTimeImmutable $actualEndsAt,
        public readonly int $overtimeMinutes,
        public readonly int $overtimeAmountCents,
        public readonly ?string $overtimePaymentId,
        public readonly string $overtimePaymentStatus,
        public readonly ?\DateTimeImmutable $cancelledAt,
        public readonly ?string $refundId,
        public readonly string $refundStatus,
        // Consent to save the card and charge the overtime off session (#92).
        public readonly ?\DateTimeImmutable $offSessionConsentAt,
        public readonly ?string $offSessionConsentTermsVersion,
        // Dispute opened on a payment of the reservation (#82).
        public readonly string $disputeStatus,
        public readonly ?\DateTimeImmutable $createdAt,
        public readonly ?\DateTimeImmutable $updatedAt,
    ) {
    }

    public static function fromEntity(Reservation $reservation): self
    {
        return new self(
            id: $reservation->getId(),
            lockerId: $reservation->getLocker()?->getId(),
            startsAt: $reservation->getStartsAt(),
            endsAt: $reservation->getEndsAt(),
            status: $reservation->getStatus()->value,
            plannedAmountCents: $reservation->getPlannedAmountCents(),
            currency: $reservation->getCurrency(),
            paymentId: $reservation->getPaymentIntentId(),
            paymentStatus: $reservation->getPaymentStatus()->value,
            actualEndsAt: $reservation->getActualEndsAt(),
            overtimeMinutes: $reservation->getOvertimeMinutes(),
            overtimeAmountCents: $reservation->getOvertimeAmountCents(),
            overtimePaymentId: $reservation->getOvertimePaymentIntentId(),
            overtimePaymentStatus: $reservation->getOvertimePaymentStatus()->value,
            cancelledAt: $reservation->getCancelledAt(),
            refundId: $reservation->getRefundId(),
            refundStatus: $reservation->getRefundStatus()->value,
            offSessionConsentAt: $reservation->getOffSessionConsentAt(),
            offSessionConsentTermsVersion: $reservation->getOffSessionConsentTermsVersion(),
            disputeStatus: $reservation->getDisputeStatus()->value,
            createdAt: $reservation->getCreatedAt(),
            updatedAt: $reservation->getUpdatedAt(),
        );
    }
}
