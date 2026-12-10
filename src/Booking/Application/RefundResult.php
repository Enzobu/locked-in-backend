<?php

namespace App\Booking\Application;

use App\Payment\Domain\Enum\RefundStatus;

/**
 * Outcome of a refund request (ReservationRefunder).
 */
final readonly class RefundResult
{
    public function __construct(
        public RefundStatus $status,
        // Amount asked, or refunded when the provider accepted it, in cents.
        public int $amountCents,
        public ?string $refundId,
        // The provider could not be reached (the refund can be asked again).
        public bool $providerUnavailable,
    ) {
    }

    public function isAccepted(): bool
    {
        return ReservationRefunder::isAccepted($this);
    }

    /**
     * @return array<string, scalar|null>
     */
    public function toAuditDetails(): array
    {
        return [
            'refundStatus' => $this->status->value,
            'refundAmountCents' => $this->amountCents,
            'refundId' => $this->refundId,
        ];
    }
}
