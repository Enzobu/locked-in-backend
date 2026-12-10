<?php

namespace App\Catalog\Application\CreateLockerBay;

final readonly class CreateLockerBayCommand
{
    /**
     * @param string $latitude  decimal degrees, as stored (e.g. "48.8566000")
     * @param string $longitude decimal degrees, as stored
     * @param ?int   $minDuration minutes, null for no minimum
     * @param ?int   $maxDuration minutes, null for no maximum
     */
    public function __construct(
        public int $companyId,
        public string $name,
        public string $latitude,
        public string $longitude,
        public ?int $minDuration = null,
        public ?int $maxDuration = null,
        public int $overtimeSurchargePercent = 0,
    ) {
    }
}
