<?php

namespace App\Catalog\Application\ChangeLockerBaySettings;

/**
 * Full replacement of a bay's booking settings: a null duration means "no limit".
 */
final readonly class ChangeLockerBaySettingsCommand
{
    public function __construct(
        public ?int $minDuration,
        public ?int $maxDuration,
        public int $overtimeSurchargePercent,
    ) {
    }
}
