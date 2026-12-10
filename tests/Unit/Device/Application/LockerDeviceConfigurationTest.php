<?php

declare(strict_types=1);

namespace App\Tests\Unit\Device\Application;

use App\Catalog\Domain\Entity\LockerBay;
use App\Catalog\Domain\Repository\LockerBayRepositoryInterface;
use App\Device\Application\DeleteLockerDevice\DeleteLockerDevice;
use App\Device\Application\UpdateLockerDevice\UpdateLockerDevice;
use App\Device\Application\UpdateLockerDevice\UpdateLockerDeviceCommand;
use App\Device\Application\WireLockerDoor\WireLockerDoor;
use App\Device\Application\WireLockerDoor\WireLockerDoorCommand;
use App\Device\Domain\Entity\LockerDevice;
use App\Device\Domain\Exception\DeviceInUse;
use App\Device\Domain\Exception\InvalidDoorWiring;
use App\Device\Domain\Exception\UnknownDeviceReference;
use App\Device\Domain\Port\LockerGatewayInterface;
use App\Tests\Double\Device\InMemoryLockerDeviceRepository;
use App\Tests\Double\Device\InMemoryLockerGateway;
use App\Tests\Double\Device\WiredLockers;
use PHPUnit\Framework\TestCase;

/**
 * Configuration of the boards in the admin API (#89): doors, bay, deletion.
 */
final class LockerDeviceConfigurationTest extends TestCase
{
    private InMemoryLockerDeviceRepository $repository;
    private InMemoryLockerGateway $gateway;
    private LockerBay $bay;
    private LockerBay $otherBay;
    private LockerDevice $device;

    protected function setUp(): void
    {
        $this->bay = (new LockerBay())->setName('Bay');
        $this->otherBay = (new LockerBay())->setName('Other bay');
        (new \ReflectionProperty(LockerBay::class, 'id'))->setValue($this->bay, 1);
        (new \ReflectionProperty(LockerBay::class, 'id'))->setValue($this->otherBay, 2);
        $this->device = WiredLockers::device('board-1', $this->bay);
        $this->repository = (new InMemoryLockerDeviceRepository())->add($this->device);
        $this->gateway = new InMemoryLockerGateway();
    }

    public function testABoardHasEightDoorsByDefault(): void
    {
        self::assertSame(LockerDevice::DEFAULT_CHANNEL_COUNT, $this->device->getChannelCount());
        self::assertTrue($this->device->hasChannel(8));
        self::assertFalse($this->device->hasChannel(9));
        self::assertFalse($this->device->hasChannel(0));

        $this->expectException(\InvalidArgumentException::class);
        new LockerDevice('board-x', $this->bay, null, 65);
    }

    public function testChangesTheDoorCountAboveTheWiredChannels(): void
    {
        $this->repository->addLocker(WiredLockers::on($this->device, 6));

        $this->update(new UpdateLockerDeviceCommand(channelCount: 12));
        self::assertSame(12, $this->device->getChannelCount());

        $this->update(new UpdateLockerDeviceCommand(channelCount: 6));
        self::assertSame(6, $this->device->getChannelCount());

        $this->expectException(DeviceInUse::class);
        $this->expectExceptionMessage('Channel 6 of device "board-1" is wired to a locker: unwire it first.');
        $this->update(new UpdateLockerDeviceCommand(channelCount: 5));
    }

    public function testMovesAnUnwiredBoardToAnotherBay(): void
    {
        $this->update(new UpdateLockerDeviceCommand(lockerBayId: 2));
        self::assertSame($this->otherBay, $this->device->getLockerBay());

        $this->expectException(UnknownDeviceReference::class);
        $this->update(new UpdateLockerDeviceCommand(lockerBayId: 99));
    }

    public function testDoesNotMoveAWiredBoard(): void
    {
        $this->repository->addLocker(WiredLockers::on($this->device, 1));

        // Same bay: nothing to check.
        $this->update(new UpdateLockerDeviceCommand(lockerBayId: 1));

        $this->expectException(DeviceInUse::class);
        $this->update(new UpdateLockerDeviceCommand(lockerBayId: 2));
    }

    public function testDeletesAnUnwiredBoardAndDisconnectsIt(): void
    {
        $this->delete();

        self::assertSame([], $this->repository->devices);
        self::assertSame([['board-1', LockerGatewayInterface::DISCONNECT_DEVICE_DELETED]], $this->gateway->disconnected);
    }

    public function testKeepsAWiredBoard(): void
    {
        $this->repository->addLocker(WiredLockers::on($this->device, 1), WiredLockers::on($this->device, 2));

        try {
            $this->delete();
            self::fail('A board with wired lockers must not be deleted.');
        } catch (DeviceInUse $e) {
            self::assertSame('2 locker(s) are wired to device "board-1": unwire them first.', $e->getMessage());
        }
        self::assertSame([$this->device], $this->repository->devices);
        self::assertSame([], $this->gateway->disconnected);
    }

    public function testADoorIsWiredOnAnExistingChannel(): void
    {
        $locker = (new \App\Catalog\Domain\Entity\Locker())->setLockerBay($this->bay);
        $wire = new WireLockerDoor($this->repository, $this->repository);

        $wire($locker, new WireLockerDoorCommand(1, 8));
        self::assertSame(8, $locker->getChannel());

        $this->expectException(InvalidDoorWiring::class);
        $this->expectExceptionMessage('Device "board-1" has 8 doors: channel 9 does not exist.');
        $wire($locker, new WireLockerDoorCommand(1, 9));
    }

    private function update(UpdateLockerDeviceCommand $command): void
    {
        $bays = [1 => $this->bay, 2 => $this->otherBay];
        $lockerBays = new class ($bays) implements LockerBayRepositoryInterface {
            /**
             * @param array<int, LockerBay> $bays
             */
            public function __construct(private readonly array $bays)
            {
            }

            public function findById(int $id): ?LockerBay
            {
                return $this->bays[$id] ?? null;
            }

            public function save(LockerBay $lockerBay): void
            {
            }
        };

        (new UpdateLockerDevice($this->repository, $this->repository, $lockerBays))($this->device, $command);
    }

    private function delete(): void
    {
        (new DeleteLockerDevice($this->repository, $this->repository, $this->gateway))($this->device);
    }
}
