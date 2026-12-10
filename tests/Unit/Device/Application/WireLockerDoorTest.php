<?php

declare(strict_types=1);

namespace App\Tests\Unit\Device\Application;

use App\Catalog\Domain\Entity\Locker;
use App\Catalog\Domain\Entity\LockerBay;
use App\Device\Application\WireLockerDoor\WireLockerDoor;
use App\Device\Application\WireLockerDoor\WireLockerDoorCommand;
use App\Device\Domain\Exception\InvalidDoorWiring;
use App\Device\Domain\Exception\UnknownDeviceReference;
use App\Tests\Double\Device\InMemoryLockerDeviceRepository;
use App\Tests\Double\Device\WiredLockers;
use PHPUnit\Framework\TestCase;

final class WireLockerDoorTest extends TestCase
{
    private InMemoryLockerDeviceRepository $repository;
    private WireLockerDoor $wire;
    private LockerBay $bay;

    protected function setUp(): void
    {
        $this->bay = (new LockerBay())->setName('Bay');
        $this->repository = (new InMemoryLockerDeviceRepository())->add(WiredLockers::device('board-1', $this->bay));
        $this->wire = new WireLockerDoor($this->repository, $this->repository);
    }

    public function testWiresTheLockerToADoorOfADeviceOfItsBay(): void
    {
        $locker = (new Locker())->setLockerBay($this->bay);

        ($this->wire)($locker, new WireLockerDoorCommand(1, 4));

        self::assertSame($this->repository->devices[0], $locker->getDevice());
        self::assertSame(4, $locker->getChannel());
        self::assertSame(1, $this->repository->saves);
    }

    public function testBothNullUnwiresTheLocker(): void
    {
        $locker = WiredLockers::on($this->repository->devices[0], 2);

        ($this->wire)($locker, new WireLockerDoorCommand(null, null));

        self::assertFalse($locker->isWired());
    }

    public function testRefusesAChannelUsedByAnotherLocker(): void
    {
        $this->repository->addLocker(WiredLockers::on($this->repository->devices[0], 1));
        $locker = (new Locker())->setLockerBay($this->bay);

        $this->expectException(InvalidDoorWiring::class);
        $this->expectExceptionMessage('Channel 1 of device "board-1" is already wired to another locker.');

        ($this->wire)($locker, new WireLockerDoorCommand(1, 1));
    }

    public function testRefusesADeviceOfAnotherBay(): void
    {
        $locker = (new Locker())->setLockerBay((new LockerBay())->setName('Elsewhere'));

        try {
            ($this->wire)($locker, new WireLockerDoorCommand(1, 1));
            self::fail('Expected InvalidDoorWiring.');
        } catch (InvalidDoorWiring $e) {
            self::assertSame(InvalidDoorWiring::OTHER_BAY, $e->reason);
        }
        self::assertFalse($locker->isWired());
    }

    public function testRefusesAnUnknownDevice(): void
    {
        $this->expectException(UnknownDeviceReference::class);

        ($this->wire)((new Locker())->setLockerBay($this->bay), new WireLockerDoorCommand(42, 1));
    }

    public function testADoorIsADeviceAndAChannel(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new WireLockerDoorCommand(1, null);
    }
}
