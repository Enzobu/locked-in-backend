<?php

declare(strict_types=1);

namespace App\Device\Infrastructure\Api\Dto\Admin;

use App\Device\Application\WireLockerDoor\WireLockerDoorCommand;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Body of PUT /api/admin/lockers/{id}/door: the device (id of an
 * AdminLockerDevice) and the door index on it. Both null unwire the locker.
 */
final class LockerDoorInput
{
    #[Assert\Positive]
    public ?int $deviceId = null;

    #[Assert\Range(min: 1, max: 64)]
    public ?int $channel = null;

    #[Assert\Callback]
    public function validateBothOrNeither(ExecutionContextInterface $context): void
    {
        if (($this->deviceId === null) !== ($this->channel === null)) {
            $context->buildViolation('Give both the device and the channel, or neither to unwire the locker.')
                ->atPath($this->deviceId === null ? 'deviceId' : 'channel')
                ->addViolation();
        }
    }

    public function toCommand(): WireLockerDoorCommand
    {
        return new WireLockerDoorCommand($this->deviceId, $this->channel);
    }
}
