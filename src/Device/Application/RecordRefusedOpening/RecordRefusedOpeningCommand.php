<?php

declare(strict_types=1);

namespace App\Device\Application\RecordRefusedOpening;

use App\Booking\Domain\Entity\Reservation;
use App\Catalog\Domain\Entity\Locker;
use App\Identity\Domain\Entity\Customer;

final readonly class RecordRefusedOpeningCommand
{
    public function __construct(
        public Locker $locker,
        public Customer $requestedBy,
        // Why the opening was refused, stored as the action's error message.
        public string $reason,
        public ?Reservation $reservation = null,
    ) {
    }
}
