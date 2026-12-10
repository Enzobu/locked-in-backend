<?php

namespace App\Booking\Application\RefundReservation;

use App\Identity\Domain\Entity\User;

final readonly class RefundReservationCommand
{
    public function __construct(
        public User $operator,
        public string $reason,
        // Null: everything left to refund.
        public ?int $amountCents = null,
    ) {
    }
}
