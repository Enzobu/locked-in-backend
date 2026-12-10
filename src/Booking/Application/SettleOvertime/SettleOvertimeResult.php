<?php

namespace App\Booking\Application\SettleOvertime;

use App\Booking\Domain\Entity\Reservation;

final readonly class SettleOvertimeResult
{
    public function __construct(
        public Reservation $reservation,
        // Secret the app passes to the payment sheet to pay (or authenticate) the overtime.
        public ?string $clientSecret,
    ) {
    }
}
