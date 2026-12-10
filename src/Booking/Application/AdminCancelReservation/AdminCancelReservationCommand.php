<?php

namespace App\Booking\Application\AdminCancelReservation;

use App\Booking\Application\CancelReservation\CancellationRefund;
use App\Identity\Domain\Entity\User;

final readonly class AdminCancelReservationCommand
{
    public function __construct(
        public User $operator,
        public string $reason,
        public CancellationRefund $refund,
    ) {
    }
}
