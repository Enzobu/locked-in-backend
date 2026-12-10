<?php

declare(strict_types=1);

namespace App\Tests\Unit\Device\Domain;

use App\Device\Domain\Service\DeviceSecret;
use App\Device\Infrastructure\WebSocket\CommandSigner;
use App\Tests\Double\Device\WiredLockers;
use PHPUnit\Framework\TestCase;

/**
 * Secret, stored hash, signing key and command signature (#71). The values
 * of testTheDocumentedTestVector are in docs/locker-websocket.md, for the
 * firmware to check its implementation against.
 */
final class DeviceCredentialsTest extends TestCase
{
    public function testTheDocumentedTestVector(): void
    {
        $secret = 'dev-device-fixture-secret';
        $command = ['correlationId' => '01939b7e-4a5c-7d2e-9f10-123456789abc', 'action' => 'open', 'channel' => 2, 'expiresAt' => 1796904005];

        self::assertSame('ba12c61906ba85a85a4e1cd127fd344a06545f21ab1c0dddc98a81d9c54b45a9', DeviceSecret::hash($secret));
        self::assertSame('549c1964e857a071a1ada117d623f83742dd175530c7003e60ff25532f2bdf37', DeviceSecret::signingKey($secret));
        self::assertSame("v1\ndev-device\n01939b7e-4a5c-7d2e-9f10-123456789abc\nopen\n2\n1796904005", CommandSigner::signedString('dev-device', $command));
        self::assertSame(
            '48a143e9bc5c1ee07bec6dc31145a538798304917a64d49fcea8f4e65f80eb80',
            CommandSigner::sign(DeviceSecret::signingKey($secret), 'dev-device', $command),
        );
    }

    public function testAGeneratedSecretIsRandomAndWellFormed(): void
    {
        $secret = DeviceSecret::generate();

        self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}$/', $secret);
        self::assertTrue(DeviceSecret::isWellFormed($secret));
        self::assertNotSame($secret, DeviceSecret::generate());
    }

    public function testTheSignatureDependsOnEverySignedField(): void
    {
        $key = DeviceSecret::signingKey('a-long-enough-secret');
        $command = ['correlationId' => 'c-1', 'action' => 'open', 'channel' => 1, 'expiresAt' => 100];
        $signature = CommandSigner::sign($key, 'board-1', $command);

        self::assertNotSame($signature, CommandSigner::sign($key, 'board-2', $command));
        foreach (['correlationId' => 'c-2', 'channel' => 2, 'expiresAt' => 101] as $field => $value) {
            self::assertNotSame($signature, CommandSigner::sign($key, 'board-1', [$field => $value] + $command), $field);
        }
        self::assertNotSame($signature, CommandSigner::sign(DeviceSecret::signingKey('another-long-secret'), 'board-1', $command));
    }

    public function testADeviceVerifiesOnlyItsCurrentSecret(): void
    {
        $device = WiredLockers::device('board-1');
        $first = WiredLockers::secret('board-1');

        self::assertTrue($device->verifySecret($first));
        self::assertFalse($device->verifySecret('board-1-wrong-secret'));
        self::assertFalse($device->verifySecret(null));
        self::assertFalse($device->verifySecret('short'));

        $device->issueCredentials('a-brand-new-secret-value', new \DateTimeImmutable('2026-12-10'));
        self::assertFalse($device->verifySecret($first));
        self::assertTrue($device->verifySecret('a-brand-new-secret-value'));
        self::assertSame(DeviceSecret::signingKey('a-brand-new-secret-value'), $device->getSigningKey());

        $device->revokeCredentials(new \DateTimeImmutable('2026-12-11'));
        self::assertFalse($device->hasCredentials());
        self::assertFalse($device->verifySecret('a-brand-new-secret-value'));
        self::assertNull($device->getSigningKey());
        self::assertEquals(new \DateTimeImmutable('2026-12-11'), $device->getRevokedAt());

        // A new secret re-enables a revoked device.
        $device->issueCredentials('yet-another-secret-value', new \DateTimeImmutable('2026-12-12'));
        self::assertTrue($device->hasCredentials());
        self::assertNull($device->getRevokedAt());
    }

    public function testAMalformedSecretIsNeverIssued(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        WiredLockers::device('board-1')->issueCredentials('too short', new \DateTimeImmutable());
    }
}
