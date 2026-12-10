<?php

/**
 * Fake locker board for the WebSocket server, speaking the firmware protocol
 * (Enzobu/locked-in-iot, src/web/websocket_client.cpp):
 *
 *   - sends {"type":"identify","deviceId":…} once connected;
 *   - answers {"type":"ping"} with {"type":"pong"};
 *   - answers an "open" command with a command_result carrying the configured
 *     status (opened, already_open, failed) and the command's correlationId.
 *
 * Every frame received is printed on stdout as one JSON line, so a test can
 * check what the device got. Used by LockerWebSocketServerTest, and handy by
 * hand against a local server:
 *
 *   php tests/Double/Device/fake-locker-device.php ws://127.0.0.1:22637/ dev-device [status]
 */

declare(strict_types=1);

use Ratchet\Client\Connector;
use Ratchet\Client\WebSocket;
use Ratchet\RFC6455\Messaging\MessageInterface;
use React\EventLoop\Loop;

require dirname(__DIR__, 3).'/vendor/autoload.php';

$url = $argv[1] ?? 'ws://127.0.0.1:8080/';
$deviceId = $argv[2] ?? 'dev-device';
$status = $argv[3] ?? 'opened';

$print = static function (array $line): void {
    fwrite(\STDOUT, json_encode($line, JSON_UNESCAPED_SLASHES).\PHP_EOL);
};

(new Connector(Loop::get()))($url)->then(
    static function (WebSocket $socket) use ($deviceId, $status, $print): void {
        $socket->on('message', static function (MessageInterface $frame) use ($socket, $status, $print): void {
            $message = json_decode($frame->getPayload(), true);
            $print(['received' => $message]);

            if (!is_array($message)) {
                return;
            }

            if (($message['type'] ?? null) === 'ping') {
                $socket->send(json_encode(['type' => 'pong']));

                return;
            }

            if (($message['action'] ?? null) === 'open') {
                $socket->send(json_encode([
                    'type' => 'command_result',
                    'channel' => $message['channel'] ?? null,
                    'status' => $status,
                    'correlationId' => $message['correlationId'] ?? '',
                ]));
            }
        });

        $socket->on('close', static function (?int $code, ?string $reason) use ($print): void {
            $print(['closed' => $code, 'reason' => $reason]);
            Loop::stop();
        });

        $socket->send(json_encode(['type' => 'identify', 'deviceId' => $deviceId, 'ip' => '127.0.0.1']));
    },
    static function (\Throwable $error) use ($print): void {
        $print(['error' => $error->getMessage()]);
        Loop::stop();
        exit(1);
    },
);

Loop::run();
