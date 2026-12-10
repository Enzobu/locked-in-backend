<?php

namespace App\Booking\Application\CreateReservation;

use App\Identity\Domain\Entity\Customer;
use App\Payment\Domain\Enum\PaymentStatus;

final readonly class CreateReservationCommand
{
    public function __construct(
        public Customer $customer,
        public int $lockerId,
        public \DateTimeImmutable $startsAt,
        public \DateTimeImmutable $endsAt,
        // Set by the payment flow, which prices the reservation before holding the slot.
        public int $plannedAmountCents = 0,
        public PaymentStatus $paymentStatus = PaymentStatus::UNPAID,
    ) {
    }
}
