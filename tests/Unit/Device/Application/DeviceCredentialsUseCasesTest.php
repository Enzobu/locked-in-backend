<?php

declare(strict_types=1);

namespace App\Tests\Unit\Device\Application;

use App\Device\Application\AuthenticateDevice\AuthenticateDevice;
use App\Device\Application\AuthenticateDevice\AuthenticateDeviceCommand;
use App\Device\Application\RevokeDeviceCredentials\RevokeDeviceCredentials;
use App\Device\Application\RotateDeviceSecret\RotateDeviceSecret;
use App\Tests\Double\Device\InMemoryLockerDeviceRepository;
use App\Tests\Double\Device\InMemoryLockerGateway;
use App\Tests\Double\Device\WiredLockers;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * Secrets of the locker boards (#71): authentication, rotation, revocation.
 */
final class DeviceCredentialsUseCasesTest extends TestCase
{
    private InMemoryLockerDeviceRepository $devices;
    private InMemoryLockerGateway $gateway;
    private MockClock $clock;

    protected function setUp(): void
    {
        $this->devices = (new InMemoryLockerDeviceRepository())->add(WiredLockers::device('board-1'), WiredLockers::device('board-2'));
        $this->gateway = new InMemoryLockerGateway();
        $this->clock = new MockClock('2026-12-10 10:00:00');
    }

    public function testAuthenticatesABoardWithItsOwnSecretOnly(): void
    {
        $authenticate = new AuthenticateDevice($this->devices);

        self::assertSame($this->devices->devices[0], $authenticate(new AuthenticateDeviceCommand('board-1', WiredLockers::secret('board-1'))));
        self::assertNull($authenticate(new AuthenticateDeviceCommand('board-1', WiredLockers::secret('board-2'))));
        self::assertNull($authenticate(new AuthenticateDeviceCommand('board-3', WiredLockers::secret('board-3'))));
        self::assertNull($authenticate(new AuthenticateDeviceCommand(['board-1'], WiredLockers::secret('board-1'))));
        self::assertNull($authenticate(new AuthenticateDeviceCommand('board-1', null)));
    }

    public function testRotationReplacesTheSecretAndDisconnectsTheBoard(): void
    {
        $device = $this->devices->devices[0];
        $this->clock->modify('+1 day');

        $credentials = (new RotateDeviceSecret($this->devices, $this->gateway, $this->clock))($device);

        self::assertSame($device, $credentials->device);
        self::assertFalse($device->verifySecret(WiredLockers::secret('board-1')));
        self::assertTrue($device->verifySecret($credentials->secret));
        self::assertEquals(new \DateTimeImmutable('2026-12-11 10:00:00'), $device->getCredentialsIssuedAt());
        self::assertSame([['board-1', 'secret_rotated']], $this->gateway->disconnected);
        self::assertSame(1, $this->devices->saves);
    }

    public function testRevocationRemovesTheSecretAndDisconnectsTheBoard(): void
    {
        $device = $this->devices->devices[0];

        (new RevokeDeviceCredentials($this->devices, $this->gateway, $this->clock))($device);

        self::assertFalse($device->hasCredentials());
        self::assertEquals($this->clock->now(), $device->getRevokedAt());
        self::assertSame([['board-1', 'credentials_revoked']], $this->gateway->disconnected);
        self::assertNull((new AuthenticateDevice($this->devices))(new AuthenticateDeviceCommand('board-1', WiredLockers::secret('board-1'))));
    }
}
