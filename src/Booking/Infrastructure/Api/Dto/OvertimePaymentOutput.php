<?php

namespace App\Booking\Infrastructure\Api\Dto;

use App\Booking\Application\SettleOvertime\SettleOvertimeResult;
use App\Payment\Domain\Enum\PaymentStatus;

/**
 * Response of POST /api/reservations/{id}/overtime-payment: what the app needs
 * to open the payment sheet for the unpaid overtime.
 */
final class OvertimePaymentOutput
{
    public function __construct(
        public readonly int $reservationId,
        public readonly int $amountCents,
        public readonly string $currency,
        // Secret the app passes to the Stripe payment sheet.
        public readonly ?string $clientSecret,
        public readonly PaymentStatus $overtimePaymentStatus,
    ) {
    }

    public static function fromResult(SettleOvertimeResult $result): self
    {
        $reservation = $result->reservation;

        return new self(
            reservationId: (int) $reservation->getId(),
            amountCents: $reservation->getOvertimeAmountCents(),
            currency: $reservation->getCurrency(),
            clientSecret: $result->clientSecret,
            overtimePaymentStatus: $reservation->getOvertimePaymentStatus(),
        );
    }
}
