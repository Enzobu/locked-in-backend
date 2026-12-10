<?php

namespace App\Payment\Domain\Port;

use App\Payment\Domain\Enum\RefundStatus;

final readonly class Refund
{
    public function __construct(
        public ?string $id,
        public RefundStatus $status,
        // Refunded amount, in cents.
        public int $amountCents = 0,
    ) {
    }
}
