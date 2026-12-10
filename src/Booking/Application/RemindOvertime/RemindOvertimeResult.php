<?php

namespace App\Booking\Application\RemindOvertime;

use App\Booking\Domain\Entity\Reservation;

final readonly class RemindOvertimeResult
{
    public function __construct(
        public Reservation $reservation,
        // True when the charge was tried again, false when only the email was sent.
        public bool $chargeRetried,
    ) {
    }
}
