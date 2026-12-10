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
    ) {
    }
}
