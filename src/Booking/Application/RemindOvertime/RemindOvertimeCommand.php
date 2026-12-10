<?php

namespace App\Booking\Application\RemindOvertime;

use App\Identity\Domain\Entity\User;

final readonly class RemindOvertimeCommand
{
    public function __construct(
        public User $operator,
        public ?string $reason = null,
    ) {
    }
}
