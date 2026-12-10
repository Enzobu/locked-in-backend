<?php

declare(strict_types=1);

namespace App\Device\Infrastructure\Api\Dto\Admin;

use App\Device\Application\RegisterLockerDevice\RegisterLockerDeviceCommand;
use App\Device\Domain\Entity\LockerDevice;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Body of POST /api/admin/locker-devices.
 */
final class RegisterLockerDeviceInput
{
    #[Assert\NotBlank]
    #[Assert\Regex(pattern: LockerDevice::IDENTIFIER_PATTERN, message: 'A device identifier is 1 to 100 letters, digits or "._:-".')]
    public ?string $identifier = null;

    #[Assert\NotNull]
    #[Assert\Positive]
    public ?int $lockerBayId = null;

    // Number of doors of the board (#89), 8 when absent.
    #[Assert\Range(min: 1, max: LockerDevice::MAX_CHANNEL_COUNT)]
    public ?int $channelCount = null;

    public function toCommand(): RegisterLockerDeviceCommand
    {
        return new RegisterLockerDeviceCommand((string) $this->identifier, (int) $this->lockerBayId, $this->channelCount ?? LockerDevice::DEFAULT_CHANNEL_COUNT);
    }
}
