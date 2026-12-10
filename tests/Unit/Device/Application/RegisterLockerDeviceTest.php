<?php

declare(strict_types=1);

namespace App\Tests\Unit\Device\Application;

use App\Catalog\Domain\Entity\LockerBay;
use App\Catalog\Domain\Repository\LockerBayRepositoryInterface;
use App\Device\Application\RegisterLockerDevice\RegisterLockerDevice;
use App\Device\Application\RegisterLockerDevice\RegisterLockerDeviceCommand;
use App\Device\Domain\Exception\DeviceIdentifierTaken;
use App\Device\Domain\Exception\UnknownDeviceReference;
use App\Tests\Double\Device\InMemoryLockerDeviceRepository;
use PHPUnit\Framework\TestCase;

final class RegisterLockerDeviceTest extends TestCase
{
    private InMemoryLockerDeviceRepository $devices;
    private RegisterLockerDevice $register;
    private LockerBay $bay;

    protected function setUp(): void
    {
        $this->bay = (new LockerBay())->setName('Bay');
        $bays = new class ($this->bay) implements LockerBayRepositoryInterface {
            public function __construct(private readonly LockerBay $bay)
            {
            }

            public function findById(int $id): ?LockerBay
            {
                return $id === 7 ? $this->bay : null;
            }

            public function save(LockerBay $lockerBay): void
            {
            }
        };
        $this->devices = new InMemoryLockerDeviceRepository();
        $this->register = new RegisterLockerDevice($bays, $this->devices);
    }

    public function testRegistersADeviceInABay(): void
    {
        $device = ($this->register)(new RegisterLockerDeviceCommand('board-1', 7));

        self::assertSame('board-1', $device->getIdentifier());
        self::assertSame($this->bay, $device->getLockerBay());
        self::assertSame([$device], $this->devices->devices);
    }

    public function testRefusesATakenIdentifier(): void
    {
        ($this->register)(new RegisterLockerDeviceCommand('board-1', 7));

        $this->expectException(DeviceIdentifierTaken::class);
        ($this->register)(new RegisterLockerDeviceCommand('board-1', 7));
    }

    public function testRefusesAnUnknownBay(): void
    {
        $this->expectException(UnknownDeviceReference::class);
        ($this->register)(new RegisterLockerDeviceCommand('board-1', 8));
    }
}
