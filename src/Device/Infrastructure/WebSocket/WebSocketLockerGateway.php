<?php

declare(strict_types=1);

namespace App\Device\Infrastructure\WebSocket;

use App\Catalog\Domain\Entity\Locker;
use App\Device\Domain\Enum\LockerCommandOutcome;
use App\Device\Domain\Port\LockerCommandResult;
use App\Device\Domain\Port\LockerGatewayInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Sends locker commands through the Redis outbox consumed by the WebSocket
 * server, and translates the device answer into a business outcome.
 */
final class WebSocketLockerGateway implements LockerGatewayInterface
{
    private const OPEN_TIMEOUT_MS = 5_000;

    public function __construct(
        private readonly PendingCommandRegistry $pendingCommandRegistry,
        #[Autowire('%env(string:LOCKER_WS_DEFAULT_DEVICE_ID)%')]
        private readonly string $defaultDeviceId,
    ) {
    }

    public function open(Locker $locker): LockerCommandResult
    {
        $deviceId = $this->resolveDeviceId($locker);

        $response = $this->pendingCommandRegistry->dispatchAndWait(
            $deviceId,
            [
                'type' => 'command',
                'action' => 'open',
                'locker' => $locker->getId(),
            ],
            self::OPEN_TIMEOUT_MS,
            $locker->getId(),
        );

        if ($response === null) {
            return new LockerCommandResult(LockerCommandOutcome::TIMEOUT, $deviceId, 'timeout');
        }

        $status = $response['status'] ?? null;

        return match ($status) {
            'opened' => new LockerCommandResult(LockerCommandOutcome::OPENED, $deviceId),
            'already_open' => new LockerCommandResult(LockerCommandOutcome::ALREADY_OPEN, $deviceId),
            default => new LockerCommandResult(LockerCommandOutcome::FAILED, $deviceId, $this->describeFailure($response)),
        };
    }

    /**
     * The device configured on the locker, or the default device when none is
     * set (single-board setup, see #70).
     */
    private function resolveDeviceId(Locker $locker): string
    {
        $deviceId = $locker->getDeviceId();

        return $deviceId !== null && $deviceId !== '' ? $deviceId : $this->defaultDeviceId;
    }

    private function describeFailure(array $response): string
    {
        foreach (['error', 'message'] as $key) {
            if (isset($response[$key]) && \is_scalar($response[$key]) && (string) $response[$key] !== '') {
                return (string) $response[$key];
            }
        }

        $status = $response['status'] ?? null;

        return \is_scalar($status) ? 'Device reported status "'.$status.'".' : 'Device answered without a status.';
    }
}
