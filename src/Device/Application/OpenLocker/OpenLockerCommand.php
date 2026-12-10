<?php

declare(strict_types=1);

namespace App\Device\Application\OpenLocker;

use App\Booking\Domain\Entity\Reservation;
use App\Catalog\Domain\Entity\Locker;
use App\Identity\Domain\Entity\Customer;

final readonly class OpenLockerCommand
{
    public function __construct(
        public Locker $locker,
        // Customer who asked for the opening, recorded on the LockerAction.
        public ?Customer $requestedBy = null,
        // Reservation giving access to the locker, recorded on the LockerAction.
        public ?Reservation $reservation = null,
    ) {
    }
}
