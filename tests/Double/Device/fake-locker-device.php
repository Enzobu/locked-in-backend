<?php

/**
 * Fake locker board for the WebSocket server, speaking the protocol of
 * docs/locker-websocket.md as the firmware must (Enzobu/locked-in-iot):
 *
 *   - sends {"type":"identify","deviceId":…,"secret":…} once connected;
 *   - answers {"type":"ping"} with {"type":"pong"};
 *   - checks each "open" command like the firmware must (#71): signature with
 *     the key derived from its secret, expiry against the server time given
 *     in "welcome", correlation id never seen before. A bad command gets
 *     {"type":"error","error":"invalid_signature"|"command_expired"|"command_replayed"};
 *   - answers a valid command with a command_result carrying the configured
 *     status (opened, already_open, failed), its channel and correlationId,
 *     then reports {"type":"door_opened","channel":…} when it opened (#72);
 *   - sends a heartbeat with the state of its doors after "welcome" (#72).
 *
 * Every frame received is printed on stdout as one JSON line, so a test can
 * check what the device got. Used by LockerWebSocketServerTest, and handy by
 * hand against a local server (the fixtures give every board the secret
 * "<identifier>-fixture-secret"):
 *
 *   php tests/Double/Device/fake-locker-device.php ws://127.0.0.1:22637/ dev-device [status] [secret]
 */

declare(strict_types=1);

use App\Device\Domain\Service\DeviceSecret;
use App\Device\Infrastructure\WebSocket\CommandSigner;
use Ratchet\Client\Connector;
use Ratchet\Client\WebSocket;
use Ratchet\RFC6455\Messaging\MessageInterface;
use React\EventLoop\Loop;

require dirname(__DIR__, 3).'/vendor/autoload.php';

$url = $argv[1] ?? 'ws://127.0.0.1:8080/';
$deviceId = $argv[2] ?? 'dev-device';
$status = $argv[3] ?? 'opened';
$secret = $argv[4] ?? $deviceId.'-fixture-secret';

$print = static function (array $line): void {
    fwrite(\STDOUT, json_encode($line, JSON_UNESCAPED_SLASHES).\PHP_EOL);
};

// Clock offset learnt from "welcome", as a board without NTP would do.
$clockOffset = 0;
$seen = [];

/**
 * @param array<string, mixed> $command
 */
$refusal = static function (array $command) use ($deviceId, $secret, &$clockOffset, &$seen): ?string {
    $fields = ['correlationId' => $command['correlationId'] ?? null, 'action' => $command['action'] ?? null, 'channel' => $command['channel'] ?? null, 'expiresAt' => $command['expiresAt'] ?? null];
    if (!is_string($fields['correlationId']) || !is_string($fields['action']) || !is_int($fields['channel']) || !is_int($fields['expiresAt'])) {
        return 'invalid_message';
    }
    $expected = CommandSigner::sign(DeviceSecret::signingKey($secret), $deviceId, $fields);
    if (!is_string($command['signature'] ?? null) || !hash_equals($expected, $command['signature'])) {
        return 'invalid_signature';
    }
    if (time() + $clockOffset > $fields['expiresAt']) {
        return 'command_expired';
    }
    if (isset($seen[$fields['correlationId']])) {
        return 'command_replayed';
    }
    $seen[$fields['correlationId']] = true;

    return null;
};

(new Connector(Loop::get()))($url)->then(
    static function (WebSocket $socket) use ($deviceId, $secret, $status, $print, $refusal, &$clockOffset): void {
        $socket->on('message', static function (MessageInterface $frame) use ($socket, $status, $print, $refusal, &$clockOffset): void {
            $message = json_decode($frame->getPayload(), true);
            $print(['received' => $message]);

            if (!is_array($message)) {
                return;
            }

            $type = $message['type'] ?? null;
            if ($type === 'welcome' && is_int($message['serverTime'] ?? null)) {
                $clockOffset = $message['serverTime'] - time();
                $socket->send(json_encode(['type' => 'heartbeat', 'doors' => [['channel' => 1, 'state' => 'closed'], ['channel' => 2, 'state' => 'closed']]]));

                return;
            }

            if ($type === 'ping') {
                $socket->send(json_encode(['type' => 'pong']));

                return;
            }

            if ($type === 'command' && ($message['action'] ?? null) === 'open') {
                $error = $refusal($message);
                $socket->send(json_encode($error !== null
                    ? ['type' => 'error', 'error' => $error, 'correlationId' => $message['correlationId'] ?? '']
                    : ['type' => 'command_result', 'channel' => $message['channel'], 'status' => $status, 'correlationId' => $message['correlationId']]));
                if ($error === null && $status === 'opened') {
                    $socket->send(json_encode(['type' => 'door_opened', 'channel' => $message['channel']]));
                }
            }
        });

        $socket->on('close', static function (?int $code, ?string $reason) use ($print): void {
            $print(['closed' => $code, 'reason' => $reason]);
            Loop::stop();
        });

        $socket->send(json_encode(['type' => 'identify', 'deviceId' => $deviceId, 'secret' => $secret, 'ip' => '127.0.0.1']));
    },
    static function (\Throwable $error) use ($print): void {
        $print(['error' => $error->getMessage()]);
        Loop::stop();
        exit(1);
    },
);

Loop::run();
