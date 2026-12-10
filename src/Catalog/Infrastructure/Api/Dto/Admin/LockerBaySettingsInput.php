<?php

namespace App\Catalog\Infrastructure\Api\Dto\Admin;

use App\Catalog\Application\ChangeLockerBaySettings\ChangeLockerBaySettingsCommand;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Body of PUT /api/admin/locker-bays/{id}/settings: replaces the booking
 * settings. A null or absent duration means "no limit".
 */
final class LockerBaySettingsInput
{
    /** Minutes. */
    #[Assert\PositiveOrZero]
    public ?int $minDuration = null;

    /** Minutes. */
    #[Assert\PositiveOrZero]
    public ?int $maxDuration = null;

    #[Assert\NotNull]
    #[Assert\PositiveOrZero]
    public ?int $overtimeSurchargePercent = null;

    public function toCommand(): ChangeLockerBaySettingsCommand
    {
        return new ChangeLockerBaySettingsCommand(
            minDuration: $this->minDuration,
            maxDuration: $this->maxDuration,
            overtimeSurchargePercent: (int) $this->overtimeSurchargePercent,
        );
    }
}
