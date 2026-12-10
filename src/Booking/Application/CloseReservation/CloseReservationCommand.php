<?php

namespace App\Booking\Application\CloseReservation;

use App\Identity\Domain\Entity\Customer;

final readonly class CloseReservationCommand
{
    public function __construct(
        public int $reservationId,
        public Customer $customer,
        // End time reported by the client; the server time when null.
        public ?\DateTimeImmutable $actualEndsAt = null,
    ) {
    }
}
