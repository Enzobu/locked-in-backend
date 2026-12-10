<?php

declare(strict_types=1);

namespace App\Device\Application\RegisterLockerDevice;

use App\Catalog\Domain\Repository\LockerBayRepositoryInterface;
use App\Device\Application\IssuedDeviceCredentials;
use App\Device\Domain\Entity\LockerDevice;
use App\Device\Domain\Exception\DeviceIdentifierTaken;
use App\Device\Domain\Exception\UnknownDeviceReference;
use App\Device\Domain\Repository\LockerDeviceRepositoryInterface;
use App\Device\Domain\Service\DeviceSecret;
use Psr\Clock\ClockInterface;

/**
 * Registers a locker board installed in a bay and issues its secret (#71).
 * Its lockers are then wired to its doors with WireLockerDoor.
 */
final class RegisterLockerDevice
{
    public function __construct(
        private readonly LockerBayRepositoryInterface $lockerBays,
        private readonly LockerDeviceRepositoryInterface $devices,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * @throws UnknownDeviceReference|DeviceIdentifierTaken
     */
    public function __invoke(RegisterLockerDeviceCommand $command): IssuedDeviceCredentials
    {
        $lockerBay = $this->lockerBays->findById($command->lockerBayId)
            ?? throw UnknownDeviceReference::of('Locker bay', $command->lockerBayId);

        if ($this->devices->findOneByIdentifier($command->identifier) !== null) {
            throw DeviceIdentifierTaken::of($command->identifier);
        }

        $now = $this->clock->now();
        $secret = DeviceSecret::generate();
        $device = new LockerDevice($command->identifier, $lockerBay, $now, $command->channelCount);
        $device->issueCredentials($secret, $now);
        $this->devices->save($device);

        return new IssuedDeviceCredentials($device, $secret);
    }
}
