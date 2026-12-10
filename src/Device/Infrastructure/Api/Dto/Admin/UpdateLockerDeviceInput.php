<?php

declare(strict_types=1);

namespace App\Device\Infrastructure\Api\Dto\Admin;

use App\Device\Application\UpdateLockerDevice\UpdateLockerDeviceCommand;
use App\Device\Domain\Entity\LockerDevice;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Body of PATCH /api/admin/locker-devices/{id} (#89). An absent or null field
 * is left unchanged. The identifier is not editable.
 */
final class UpdateLockerDeviceInput
{
    #[Assert\Range(min: 1, max: LockerDevice::MAX_CHANNEL_COUNT)]
    public ?int $channelCount = null;

    // Bay the board was moved to; only when no locker is wired to it.
    #[Assert\Positive]
    public ?int $lockerBayId = null;

    public function toCommand(): UpdateLockerDeviceCommand
    {
        return new UpdateLockerDeviceCommand($this->channelCount, $this->lockerBayId);
    }
}
