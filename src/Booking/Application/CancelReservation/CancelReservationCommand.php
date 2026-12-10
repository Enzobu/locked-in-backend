<?php

namespace App\Booking\Application\CancelReservation;

use App\Identity\Domain\Entity\Customer;

final readonly class CancelReservationCommand
{
    public function __construct(
        public int $reservationId,
        public Customer $customer,
    ) {
    }
}
