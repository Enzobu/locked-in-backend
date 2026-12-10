<?php

declare(strict_types=1);

namespace App\Tests\Double\Device;

use App\Catalog\Domain\Entity\Locker;
use App\Device\Domain\Enum\LockerCommandOutcome;
use App\Device\Domain\Port\LockerCommandResult;
use App\Device\Domain\Port\LockerGatewayInterface;

/**
 * In-memory locker gateway: answers with a configured outcome and remembers
 * the lockers it was asked to open. Replaces the WebSocket gateway in the
 * test environment (config/services.yaml, when@test).
 */
final class InMemoryLockerGateway implements LockerGatewayInterface
{
    public const DEVICE_ID = 'in-memory-device';

    /** @var list<Locker> */
    public array $openedLockers = [];

    /** @var list<array{string, string}> device identifier and reason */
    public array $disconnected = [];

    private LockerCommandOutcome $outcome = LockerCommandOutcome::OPENED;
    private ?string $error = null;
    private ?\Throwable $exception = null;

    public function willAnswer(LockerCommandOutcome $outcome, ?string $error = null): self
    {
        $this->outcome = $outcome;
        $this->error = $error;
        $this->exception = null;

        return $this;
    }

    public function willThrow(\Throwable $exception): self
    {
        $this->exception = $exception;

        return $this;
    }

    public function open(Locker $locker): LockerCommandResult
    {
        $this->openedLockers[] = $locker;

        if ($this->exception !== null) {
            throw $this->exception;
        }

        return new LockerCommandResult($this->outcome, $locker->getDevice()?->getIdentifier() ?? self::DEVICE_ID, $this->error);
    }

    public function disconnect(string $deviceIdentifier, string $reason): void
    {
        $this->disconnected[] = [$deviceIdentifier, $reason];
    }
}
