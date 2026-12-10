<?php

namespace App\Catalog\Application;

use App\Catalog\Domain\Exception\InvalidDurationRange;

/**
 * Rules shared by the use cases that set a locker bay's booking durations.
 */
final class LockerBaySettings
{
    /**
     * @throws InvalidDurationRange
     */
    public static function assertDurationRange(?int $minDuration, ?int $maxDuration): void
    {
        if ($minDuration !== null && $maxDuration !== null && $maxDuration < $minDuration) {
            throw new InvalidDurationRange();
        }
    }
}
