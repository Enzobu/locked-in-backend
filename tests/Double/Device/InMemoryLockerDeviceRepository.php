<?php

declare(strict_types=1);

namespace App\Tests\Double\Device;

use App\Catalog\Domain\Entity\Locker;
use App\Catalog\Domain\Enum\LockerStatus;
use App\Device\Domain\Entity\LockerDevice;
use App\Device\Domain\Exception\DeviceIdentifierTaken;
use App\Device\Domain\Exception\InvalidDoorWiring;
use App\Device\Domain\Repository\DeviceLockerRepositoryInterface;
use App\Device\Domain\Repository\LockerDeviceRepositoryInterface;

/**
 * Devices and the lockers wired to them, in memory. Ids are the position in
 * the list, starting at 1.
 */
final class InMemoryLockerDeviceRepository implements LockerDeviceRepositoryInterface, DeviceLockerRepositoryInterface
{
    /** @var list<LockerDevice> */
    public array $devices = [];

    /** @var list<Locker> */
    public array $lockers = [];

    public int $saves = 0;

    public function add(LockerDevice ...$devices): self
    {
        foreach ($devices as $device) {
            $this->devices[] = $device;
        }

        return $this;
    }

    public function addLocker(Locker ...$lockers): self
    {
        foreach ($lockers as $locker) {
            $this->lockers[] = $locker;
        }

        return $this;
    }

    public function findById(int $id): ?LockerDevice
    {
        return $this->devices[$id - 1] ?? null;
    }

    public function findOneByIdentifier(string $identifier): ?LockerDevice
    {
        foreach ($this->devices as $device) {
            if ($device->getIdentifier() === $identifier) {
                return $device;
            }
        }

        return null;
    }

    public function findSilentSince(\DateTimeImmutable $before): array
    {
        return array_values(array_filter(
            $this->devices,
            static fn (LockerDevice $device): bool => $device->hasCredentials()
                && ($device->getLastSeenAt() ?? $device->getCreatedAt()) < $before,
        ));
    }

    public function findLockersOf(LockerDevice $device, LockerStatus $status): array
    {
        return array_values(array_filter(
            $this->lockers,
            static fn (Locker $locker): bool => $locker->getDevice() === $device && $locker->getStatus() === $status,
        ));
    }

    public function findLockersOfExcept(LockerDevice $device, array $statuses): array
    {
        return array_values(array_filter(
            $this->lockers,
            static fn (Locker $locker): bool => $locker->getDevice() === $device && !\in_array($locker->getStatus(), $statuses, true),
        ));
    }

    public function saveLockers(): void
    {
        ++$this->saves;
    }

    public function save(LockerDevice $device): void
    {
        $other = $this->findOneByIdentifier($device->getIdentifier());
        if ($other !== null && $other !== $device) {
            throw DeviceIdentifierTaken::of($device->getIdentifier());
        }
        if (!\in_array($device, $this->devices, true)) {
            $this->devices[] = $device;
        }
        ++$this->saves;
    }

    public function markLockersSeen(LockerDevice $device, \DateTimeImmutable $seenAt): int
    {
        $count = 0;
        foreach ($this->lockers as $locker) {
            if ($locker->getDevice() === $device) {
                $locker->setLastSeenAt($seenAt);
                ++$count;
            }
        }

        return $count;
    }

    public function findLockerOnChannel(LockerDevice $device, int $channel): ?Locker
    {
        foreach ($this->lockers as $locker) {
            if ($locker->getDevice() === $device && $locker->getChannel() === $channel) {
                return $locker;
            }
        }

        return null;
    }

    public function saveWiring(Locker $locker): void
    {
        $device = $locker->getDevice();
        $channel = $locker->getChannel();
        foreach ($this->lockers as $other) {
            if ($other !== $locker && $device !== null && $other->getDevice() === $device && $other->getChannel() === $channel) {
                throw InvalidDoorWiring::channelTaken($device->getIdentifier(), (int) $channel);
            }
        }
        if (!\in_array($locker, $this->lockers, true)) {
            $this->lockers[] = $locker;
        }
        ++$this->saves;
    }

    public function findWiredLockers(LockerDevice $device): array
    {
        $lockers = array_values(array_filter($this->lockers, static fn (Locker $locker): bool => $locker->getDevice() === $device));
        usort($lockers, static fn (Locker $a, Locker $b): int => $a->getChannel() <=> $b->getChannel());

        return $lockers;
    }

    public function remove(LockerDevice $device): void
    {
        $this->devices = array_values(array_filter($this->devices, static fn (LockerDevice $d): bool => $d !== $device));
        ++$this->saves;
    }
}
