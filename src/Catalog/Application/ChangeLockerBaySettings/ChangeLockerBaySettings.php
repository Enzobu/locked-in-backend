<?php

namespace App\Catalog\Application\ChangeLockerBaySettings;

use App\Catalog\Application\LockerBaySettings;
use App\Catalog\Domain\Entity\LockerBay;
use App\Catalog\Domain\Exception\InvalidDurationRange;
use App\Catalog\Domain\Repository\LockerBayRepositoryInterface;

/**
 * Sets the minimum and maximum booking durations and the overtime surcharge of
 * a locker bay. Replaces the two Twig actions "durations" and "overtime surcharge".
 */
final class ChangeLockerBaySettings
{
    public function __construct(
        private readonly LockerBayRepositoryInterface $lockerBays,
    ) {
    }

    /**
     * @throws InvalidDurationRange
     */
    public function __invoke(LockerBay $lockerBay, ChangeLockerBaySettingsCommand $command): LockerBay
    {
        LockerBaySettings::assertDurationRange($command->minDuration, $command->maxDuration);

        $lockerBay
            ->setMinDuration($command->minDuration)
            ->setMaxDuration($command->maxDuration)
            ->setOvertimeSurchargePercent($command->overtimeSurchargePercent);

        $this->lockerBays->save($lockerBay);

        return $lockerBay;
    }
}
