<?php

declare(strict_types=1);

namespace App\Device\Application\OpenLocker;

use App\Booking\Domain\Entity\Reservation;
use App\Catalog\Domain\Entity\Locker;
use App\Identity\Domain\Entity\Customer;
use App\Identity\Domain\Entity\User;

final readonly class OpenLockerCommand
{
    public function __construct(
        public Locker $locker,
        // Customer who asked for the opening, recorded on the LockerAction.
        public ?Customer $requestedBy = null,
        // Reservation giving access to the locker, recorded on the LockerAction.
        public ?Reservation $reservation = null,
        // Back-office user who opened it remotely (#89), and why.
        public ?User $requestedByUser = null,
        public ?string $reason = null,
    ) {
    }
}
