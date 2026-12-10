<?php

namespace App\Payment\Application\CreatePayouts;

final readonly class CreatePayoutsResult
{
    public function __construct(
        // Payouts created for the period (carried over ones included).
        public int $created,
        // Payouts transferred by this run (any period).
        public int $paid,
        // Payouts the provider refused to transfer (retried at the next run).
        public int $failed,
        // Payouts still waiting: company account not active, provider unavailable.
        public int $waiting,
    ) {
    }
}
