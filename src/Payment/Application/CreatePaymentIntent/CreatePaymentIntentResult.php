<?php

namespace App\Payment\Application\CreatePaymentIntent;

use App\Booking\Domain\Entity\Reservation;

final readonly class CreatePaymentIntentResult
{
    public function __construct(
        public Reservation $reservation,
        public ?string $clientSecret,
        // True when an identical PENDING reservation was reused instead of creating one.
        public bool $reused = false,
    ) {
    }
}
