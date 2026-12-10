<?php

declare(strict_types=1);

namespace App\Tests\Unit\Device\Application;

use App\Device\Application\RecordDeviceSeen\RecordDeviceSeen;
use App\Device\Application\RecordDeviceSeen\RecordDeviceSeenCommand;
use App\Device\Domain\Repository\DeviceLockerRepositoryInterface;
use PHPUnit\Framework\TestCase;

final class RecordDeviceSeenTest extends TestCase
{
    public function testMarksTheDeviceLockersAsSeen(): void
    {
        $repository = new class () implements DeviceLockerRepositoryInterface {
            /** @var list<array{string, \DateTimeImmutable}> */
            public array $calls = [];

            public function markLockersSeen(string $deviceId, \DateTimeImmutable $seenAt): int
            {
                $this->calls[] = [$deviceId, $seenAt];

                return 2;
            }
        };
        $seenAt = new \DateTimeImmutable('2026-12-10 10:00:00');

        $updated = (new RecordDeviceSeen($repository))(new RecordDeviceSeenCommand('device-a', $seenAt));

        self::assertSame(2, $updated);
        self::assertSame([['device-a', $seenAt]], $repository->calls);
    }
}
