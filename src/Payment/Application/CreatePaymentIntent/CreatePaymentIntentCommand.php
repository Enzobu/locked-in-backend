<?php

namespace App\Payment\Application\CreatePaymentIntent;

use App\Identity\Domain\Entity\Customer;

final readonly class CreatePaymentIntentCommand
{
    public function __construct(
        public Customer $customer,
        public int $lockerId,
        public \DateTimeImmutable $startsAt,
        public \DateTimeImmutable $endsAt,
        // Consent to save the card and charge the overtime off session (#92). Required.
        public bool $offSessionConsent = false,
    ) {
    }
}
