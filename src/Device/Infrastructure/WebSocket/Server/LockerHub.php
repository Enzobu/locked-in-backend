<?php

declare(strict_types=1);

namespace App\Device\Infrastructure\WebSocket\Server;

use App\Device\Application\RecordLockerEvent\RecordLockerEventCommand;
use App\Device\Infrastructure\WebSocket\CommandEnvelope;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

/**
 * Protocol logic of the locker WebSocket server, free of any network code:
 * the ReactPHP adapters feed it connections, frames, outbox commands and
 * timer ticks.
 *
 * Device → server messages (JSON text frames, see Enzobu/locked-in-iot#4):
 *   identify        {"type":"identify","deviceId":"…","secret":"…"}  first message, required
 *   command_result  {"type":"command_result","status":"opened","correlationId":"…"}
 *   error           {"type":"error","error":"invalid_locker","correlationId":"…"}
 *   pong            {"type":"pong"}                          answer to our ping
 *   door_opened     {"type":"door_opened","channel":1}       door sensor (#72)
 *   door_closed     {"type":"door_closed","channel":1}
 *   heartbeat       {"type":"heartbeat","doors":[{"channel":1,"state":"closed"}]}
 *
 * Server → device: "welcome" after identify, "ping" every pingInterval, the
 * commands from the outbox (message + correlationId), and "error" frames.
 */
final class LockerHub
{
    public const CLOSE_GOING_AWAY = 1001;
    public const CLOSE_POLICY_VIOLATION = 1008;
    public const CLOSE_REPLACED = 4000;
    // The secret of the device was rotated or revoked (#71).
    public const CLOSE_CREDENTIALS_CHANGED = 4001;
    // Version of the protocol, sent in "welcome".
    public const PROTOCOL_VERSION = 1;
    // Highest door channel accepted from a board.
    private const MAX_CHANNEL = 64;

    /** @var array<int, DeviceSession> by connection id */
    private array $sessions = [];

    /** @var array<string, DeviceSession> by device id, identified sessions only */
    private array $devices = [];

    /** @var array<string, array{envelope: CommandEnvelope, deviceId: string}> commands sent and not answered yet, by correlation id */
    private array $pending = [];

    private ?\DateTimeImmutable $lastOfflineCheck = null;

    public function __construct(
        private readonly DeviceAuthenticator $authenticator,
        private readonly ResponseSink $responses,
        private readonly DeviceActivityRecorder $activity,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger,
        // Seconds between two pings sent to an identified device.
        private readonly int $pingInterval = 30,
        // Seconds without any message after which a device is considered gone.
        private readonly int $idleTimeout = 90,
        // Seconds a new connection has to send "identify".
        private readonly int $identifyTimeout = 10,
        // Minimum seconds between two lastSeenAt writes for the same device.
        private readonly int $seenThrottle = 60,
        // Seconds an unanswered command is remembered after its expiry, to record a late answer.
        private readonly int $pendingGrace = 30,
        // Seconds a door may stay open before an alert (#72).
        private readonly int $doorOpenAlert = 300,
        // Seconds after an open command during which an opening of that door is expected.
        private readonly int $commandedWindow = 30,
        // Seconds between two offline detections (#72).
        private readonly int $offlineCheckInterval = 60,
    ) {
    }


    public function onOpen(DeviceConnection $connection): void
    {
        $this->sessions[$connection->id()] = new DeviceSession($connection, $this->clock->now());
        $this->logger->info('Locker WebSocket connection opened.', $this->context($connection));
    }

    public function onClose(DeviceConnection $connection): void
    {
        $session = $this->sessions[$connection->id()] ?? null;
        unset($this->sessions[$connection->id()]);

        if ($session?->deviceId !== null && ($this->devices[$session->deviceId] ?? null) === $session) {
            unset($this->devices[$session->deviceId]);
        }

        $this->logger->info('Locker WebSocket connection closed.', $this->context($connection, $session?->deviceId));
    }

    public function onMessage(DeviceConnection $connection, string $payload): void
    {
        $session = $this->sessions[$connection->id()] ?? null;
        if ($session === null) {
            return;
        }

        try {
            $message = json_decode($payload, true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            $message = null;
        }

        if (!\is_array($message) || !\is_string($message['type'] ?? null)) {
            $connection->send(['type' => 'error', 'error' => 'invalid_message']);

            return;
        }

        $now = $this->clock->now();
        $session->lastMessageAt = $now;

        if ($message['type'] === 'identify') {
            $this->identify($session, $message, $now);

            return;
        }

        if (!$session->isIdentified()) {
            $connection->send(['type' => 'error', 'error' => 'not_identified']);

            return;
        }

        $this->recordSeen($session, $now);

        match ($message['type']) {
            'command_result', 'error' => $this->handleAnswer($session, $message, $now),
            'door_opened', 'door_closed' => $this->handleDoorEvent($session, $message, $now),
            'heartbeat' => $this->handleHeartbeat($session, $message, $now),
            'pong' => null,
            default => $this->logger->debug('Ignored device message.', $this->context($connection, $session->deviceId) + ['type' => $message['type']]),
        };
    }

    /**
     * A command popped from the Redis outbox.
     */
    public function dispatch(CommandEnvelope $envelope): void
    {
        $now = $this->clock->now();
        $context = ['deviceId' => $envelope->deviceId, 'correlationId' => $envelope->correlationId];

        if ($envelope->isExpiredAt($now)) {
            // The API has already answered "timeout": opening now would surprise the customer.
            $this->logger->warning('Dropped an expired locker command.', $context);
            $this->recordEvent($envelope, RecordLockerEventCommand::COMMAND_EXPIRED, ['command' => $envelope->deviceMessage()], $now);

            return;
        }

        $session = $this->devices[$envelope->deviceId] ?? null;
        if ($session === null) {
            $this->logger->warning('Locker command for a device that is not connected.', $context);
            $this->responses->publish($envelope->correlationId, [
                'type' => 'error',
                'error' => 'device_offline',
                'correlationId' => $envelope->correlationId,
            ]);
            $this->recordEvent($envelope, RecordLockerEventCommand::COMMAND_UNDELIVERABLE, [
                'command' => $envelope->deviceMessage(),
                'reason' => 'device_offline',
            ], $now);

            return;
        }

        $this->pending[$envelope->correlationId] = ['envelope' => $envelope, 'deviceId' => $envelope->deviceId];
        $channel = $envelope->message['channel'] ?? null;
        if (\is_int($channel) && ($envelope->message['action'] ?? null) === 'open') {
            $session->lastOpenCommandAt[$channel] = $now;
        }
        $session->connection->send($envelope->deviceMessage());
        $this->logger->info('Locker command sent.', $context);
        $this->recordEvent($envelope, RecordLockerEventCommand::COMMAND_SENT, ['command' => $envelope->deviceMessage()], $now);
    }

    /**
     * Closes the connection of a device whose secret changed (#71): it must
     * identify again with its new secret.
     */
    public function disconnect(string $deviceId, string $reason): void
    {
        $session = $this->devices[$deviceId] ?? null;
        if ($session === null) {
            return;
        }

        $this->logger->warning('Disconnecting a locker device.', $this->context($session->connection, $deviceId) + ['reason' => $reason]);
        unset($this->devices[$deviceId], $this->sessions[$session->connection->id()]);
        $session->connection->send(['type' => 'error', 'error' => $reason]);
        $session->connection->close(self::CLOSE_CREDENTIALS_CHANGED, $reason);
    }

    /**
     * Periodic housekeeping: identify and heartbeat timeouts, pings, and
     * forgetting unanswered commands.
     */
    public function tick(): void
    {
        $now = $this->clock->now();
        $nowTs = $now->getTimestamp();

        foreach ($this->sessions as $session) {
            if (!$session->isIdentified()) {
                if ($nowTs - $session->connectedAt->getTimestamp() >= $this->identifyTimeout) {
                    $session->connection->close(self::CLOSE_POLICY_VIOLATION, 'identify timeout');
                }

                continue;
            }

            if ($nowTs - $session->lastMessageAt->getTimestamp() >= $this->idleTimeout) {
                $this->logger->warning('Locker device stopped answering, closing.', $this->context($session->connection, $session->deviceId));
                $session->connection->close(self::CLOSE_GOING_AWAY, 'heartbeat timeout');

                continue;
            }

            $lastPing = $session->lastPingAt ?? $session->connectedAt;
            if ($nowTs - $lastPing->getTimestamp() >= $this->pingInterval) {
                $session->connection->send(['type' => 'ping']);
                $session->lastPingAt = $now;
            }
        }

        foreach ($this->devices as $session) {
            $this->checkDoorsLeftOpen($session, $now);
        }

        if ($this->lastOfflineCheck === null || $nowTs - $this->lastOfflineCheck->getTimestamp() >= $this->offlineCheckInterval) {
            $this->lastOfflineCheck = $now;
            $this->activity->detectOfflineDevices($now);
        }

        $forgetBefore = (float) $now->format('U.u') - $this->pendingGrace;
        foreach ($this->pending as $correlationId => $pending) {
            if ($pending['envelope']->expiresAt < $forgetBefore) {
                unset($this->pending[$correlationId]);
            }
        }
    }

    /**
     * Server shutdown: devices reconnect to the next instance.
     */
    public function closeAll(): void
    {
        foreach ($this->sessions as $session) {
            $session->connection->close(self::CLOSE_GOING_AWAY, 'server shutdown');
        }
    }

    /**
     * @return list<string> ids of the identified devices
     */
    public function connectedDevices(): array
    {
        return array_keys($this->devices);
    }

    public function connectionCount(): int
    {
        return \count($this->sessions);
    }

    public function pendingCount(): int
    {
        return \count($this->pending);
    }

    /**
     * @param array<string, mixed> $message
     */
    private function identify(DeviceSession $session, array $message, \DateTimeImmutable $now): void
    {
        $connection = $session->connection;

        if ($session->isIdentified()) {
            $connection->send(['type' => 'error', 'error' => 'already_identified']);

            return;
        }

        $deviceId = $this->authenticator->authenticate($message, $connection);
        if ($deviceId === null) {
            $this->logger->warning('Rejected a locker device identification.', $this->context($connection));
            $connection->send(['type' => 'error', 'error' => 'identify_rejected']);
            $connection->close(self::CLOSE_POLICY_VIOLATION, 'identify rejected');

            return;
        }

        // The board reconnects after a network loss, often before the server
        // notices the old TCP connection is dead: the newest authenticated
        // connection wins. Refusing it instead would leave the real board out
        // for up to idleTimeout, and favour whoever connected first (#71).
        $previous = $this->devices[$deviceId] ?? null;
        if ($previous !== null) {
            $this->logger->warning('Locker device connected twice, closing the previous connection.', $this->context($connection, $deviceId));
            unset($this->sessions[$previous->connection->id()]);
            $previous->connection->close(self::CLOSE_REPLACED, 'replaced by a new connection');
        }

        $session->deviceId = $deviceId;
        $this->devices[$deviceId] = $session;
        // serverTime lets a board without NTP check the command expiry (#71).
        $connection->send(['type' => 'welcome', 'deviceId' => $deviceId, 'protocol' => self::PROTOCOL_VERSION, 'serverTime' => $now->getTimestamp()]);
        $this->logger->info('Locker device identified.', $this->context($connection, $deviceId));
        $this->recordSeen($session, $now);
    }

    /**
     * @param array<string, mixed> $message a "command_result" or "error" message
     */
    private function handleAnswer(DeviceSession $session, array $message, \DateTimeImmutable $now): void
    {
        $correlationId = $message['correlationId'] ?? null;
        $context = $this->context($session->connection, $session->deviceId);

        if (!\is_string($correlationId) || $correlationId === '') {
            $this->logger->warning('Device answer without correlation id.', $context + ['answer' => $message]);

            return;
        }

        $pending = $this->pending[$correlationId] ?? null;
        if ($pending === null) {
            $this->logger->warning('Device answer for an unknown or forgotten command.', $context + ['correlationId' => $correlationId]);

            return;
        }

        if ($pending['deviceId'] !== $session->deviceId) {
            // Only the device the command was sent to may answer it.
            $this->logger->warning('Device answered a command sent to another device.', $context + ['correlationId' => $correlationId]);

            return;
        }

        unset($this->pending[$correlationId]);
        $this->responses->publish($correlationId, $message);
        $this->logger->info('Locker command answered.', $context + ['correlationId' => $correlationId, 'status' => $message['status'] ?? $message['error'] ?? null]);
        $this->recordEvent($pending['envelope'], RecordLockerEventCommand::COMMAND_RESULT, $message, $now);
    }

    /**
     * @param array<string, mixed> $message a "door_opened" or "door_closed" message
     */
    private function handleDoorEvent(DeviceSession $session, array $message, \DateTimeImmutable $now): void
    {
        $channel = $message['channel'] ?? null;
        if (!\is_int($channel) || $channel < 1 || $channel > self::MAX_CHANNEL) {
            $session->connection->send(['type' => 'error', 'error' => 'invalid_message']);

            return;
        }

        $this->applyDoorState($session, $channel, $message['type'] === 'door_opened', $now, 'event');
    }

    /**
     * Sent periodically and right after "welcome", with the state of every
     * door: catches an event lost while disconnected.
     *
     * @param array<string, mixed> $message
     */
    private function handleHeartbeat(DeviceSession $session, array $message, \DateTimeImmutable $now): void
    {
        $doors = $message['doors'] ?? [];
        if (!\is_array($doors)) {
            $session->connection->send(['type' => 'error', 'error' => 'invalid_message']);

            return;
        }

        foreach ($doors as $door) {
            $channel = \is_array($door) ? ($door['channel'] ?? null) : null;
            $state = \is_array($door) ? ($door['state'] ?? null) : null;
            if (!\is_int($channel) || $channel < 1 || $channel > self::MAX_CHANNEL || !\in_array($state, ['open', 'closed'], true)) {
                $session->connection->send(['type' => 'error', 'error' => 'invalid_message']);

                return;
            }
            $this->applyDoorState($session, $channel, $state === 'open', $now, 'heartbeat');
        }
    }

    /**
     * Records a change of door state: always as the live state of the locker
     * (#89); as a door event, except the first state learnt from a heartbeat
     * (after a reconnection), recorded only for an open door, and never
     * raises a forced-opening alert: the opening may predate the connection.
     */
    private function applyDoorState(DeviceSession $session, int $channel, bool $open, \DateTimeImmutable $now, string $source): void
    {
        $known = $session->doors[$channel] ?? null;
        if ($known !== null && $known['open'] === $open) {
            return;
        }

        $session->doors[$channel] = ['open' => $open, 'since' => $now, 'alerted' => false];
        $deviceId = (string) $session->deviceId;
        $this->activity->doorState($deviceId, $channel, $open, $now);
        if ($known === null && $source === 'heartbeat' && !$open) {
            return;
        }

        if (!$open) {
            $payload = ['source' => $source];
            if ($known !== null) {
                $payload['openSeconds'] = $now->getTimestamp() - $known['since']->getTimestamp();
            }
            $this->activity->doorEvent($deviceId, $channel, RecordLockerEventCommand::DOOR_CLOSED, $payload, $now);

            return;
        }

        $commandAt = $session->lastOpenCommandAt[$channel] ?? null;
        $commanded = $commandAt !== null && $now->getTimestamp() - $commandAt->getTimestamp() <= $this->commandedWindow;
        $this->activity->doorEvent($deviceId, $channel, RecordLockerEventCommand::DOOR_OPENED, ['source' => $source, 'commanded' => $commanded], $now);

        if (!$commanded && !($known === null && $source === 'heartbeat')) {
            $this->logger->error('Locker door opened without a command.', $this->context($session->connection, $deviceId) + ['channel' => $channel]);
            $this->activity->doorEvent($deviceId, $channel, RecordLockerEventCommand::ALERT_DOOR_FORCED, ['source' => $source], $now);
        }
    }

    private function checkDoorsLeftOpen(DeviceSession $session, \DateTimeImmutable $now): void
    {
        foreach ($session->doors as $channel => $door) {
            $openSeconds = $now->getTimestamp() - $door['since']->getTimestamp();
            if ($door['open'] && !$door['alerted'] && $openSeconds >= $this->doorOpenAlert) {
                $session->doors[$channel]['alerted'] = true;
                $this->logger->error('Locker door left open.', $this->context($session->connection, $session->deviceId) + ['channel' => $channel, 'openSeconds' => $openSeconds]);
                $this->activity->doorEvent((string) $session->deviceId, $channel, RecordLockerEventCommand::ALERT_DOOR_LEFT_OPEN, ['openSeconds' => $openSeconds], $now);
            }
        }
    }

    private function recordSeen(DeviceSession $session, \DateTimeImmutable $now): void
    {
        if ($session->deviceId === null) {
            return;
        }

        $last = $session->lastSeenRecordedAt;
        if ($last !== null && $now->getTimestamp() - $last->getTimestamp() < $this->seenThrottle) {
            return;
        }

        $session->lastSeenRecordedAt = $now;
        $this->activity->deviceSeen($session->deviceId, $now);
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function recordEvent(CommandEnvelope $envelope, string $type, array $payload, \DateTimeImmutable $now): void
    {
        if ($envelope->lockerId !== null) {
            $this->activity->lockerEvent($envelope->lockerId, $type, $payload + ['deviceId' => $envelope->deviceId], $now);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function context(DeviceConnection $connection, ?string $deviceId = null): array
    {
        return array_filter([
            'connection' => $connection->id(),
            'remoteAddress' => $connection->remoteAddress(),
            'deviceId' => $deviceId,
        ], static fn (mixed $value): bool => $value !== null);
    }
}
