<?php

namespace App\Booking\Application\AdminCloseReservation;

use App\Identity\Domain\Entity\User;

final readonly class AdminCloseReservationCommand
{
    public function __construct(
        public User $operator,
        public string $reason,
        // Close an ACTIVE reservation without charging any overtime.
        public bool $waiveOvertime = false,
    ) {
    }
}
