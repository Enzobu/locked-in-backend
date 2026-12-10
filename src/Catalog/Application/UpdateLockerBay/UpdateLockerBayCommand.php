<?php

namespace App\Catalog\Application\UpdateLockerBay;

/**
 * Partial update of a bay's identity and location: a null field is left
 * unchanged. Durations and surcharge go through ChangeLockerBaySettings.
 */
final readonly class UpdateLockerBayCommand
{
    public function __construct(
        public ?string $name = null,
        public ?string $latitude = null,
        public ?string $longitude = null,
    ) {
    }
}
