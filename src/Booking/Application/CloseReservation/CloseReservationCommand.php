<?php

namespace App\Booking\Application\CloseReservation;

use App\Identity\Domain\Entity\Customer;

/**
 * The reservation always ends at the server time (#75): the client cannot
 * choose its end.
 */
final readonly class CloseReservationCommand
{
    public function __construct(
        public int $reservationId,
        public Customer $customer,
    ) {
    }
}
