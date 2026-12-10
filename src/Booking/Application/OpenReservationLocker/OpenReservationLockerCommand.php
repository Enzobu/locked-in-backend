<?php

namespace App\Booking\Application\OpenReservationLocker;

use App\Identity\Domain\Entity\Customer;

final readonly class OpenReservationLockerCommand
{
    public function __construct(
        public int $reservationId,
        public Customer $customer,
    ) {
    }
}
