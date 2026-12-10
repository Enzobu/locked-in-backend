<?php

namespace App\Booking\Application\SettleOvertime;

use App\Identity\Domain\Entity\Customer;

final readonly class SettleOvertimeCommand
{
    public function __construct(
        public int $reservationId,
        public Customer $customer,
    ) {
    }
}
