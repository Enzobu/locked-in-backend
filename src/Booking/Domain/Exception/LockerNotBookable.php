<?php

namespace App\Booking\Domain\Exception;

use App\Catalog\Domain\Entity\Locker;

final class LockerNotBookable extends BookingConflict
{
    public static function because(Locker $locker): self
    {
        return new self(sprintf(
            'Locker %s is not available for booking (status: %s).',
            (string) $locker->getId(),
            $locker->getStatus()->value,
        ));
    }
}
