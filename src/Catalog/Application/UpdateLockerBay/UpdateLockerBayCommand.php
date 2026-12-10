<?php

namespace App\Catalog\Application\UpdateLockerBay;

use App\Catalog\Domain\Entity\LockerBayAddress;

/**
 * Partial update of a bay's identity, location and address: a null field is left
 * unchanged. Durations and surcharge go through ChangeLockerBaySettings.
 */
final readonly class UpdateLockerBayCommand
{
    public function __construct(
        public ?string $name = null,
        public ?string $latitude = null,
        public ?string $longitude = null,
        public ?LockerBayAddress $address = null,
    ) {
    }
}
