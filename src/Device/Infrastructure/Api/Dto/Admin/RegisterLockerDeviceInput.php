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

    public function toCommand(): RegisterLockerDeviceCommand
    {
        return new RegisterLockerDeviceCommand((string) $this->identifier, (int) $this->lockerBayId);
    }
}
