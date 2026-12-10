<?php

declare(strict_types=1);

namespace App\Device\Infrastructure\WebSocket\Server;

use Ratchet\RFC6455\Messaging\CloseFrameChecker;
use Ratchet\RFC6455\Messaging\Frame;
use Ratchet\RFC6455\Messaging\FrameInterface;
use Ratchet\RFC6455\Messaging\MessageBuffer;
use Ratchet\RFC6455\Messaging\MessageInterface;
use React\Stream\ThroughStream;

/**
 * A WebSocket connection over the upgraded HTTP stream: decodes incoming
 * frames with ratchet/rfc6455 and forwards text messages to the hub.
 */
final class Rfc6455Connection implements DeviceConnection
{
    // Device messages are a few hundred bytes; anything bigger is refused.
    private const MAX_PAYLOAD_BYTES = 65_536;

    // Not readonly: the callbacks given to the buffer reference it, and PHPStan
    // cannot tell they only run once the constructor has assigned it.
    private MessageBuffer $buffer;
    private bool $closing = false;

    public function __construct(
        private readonly int $id,
        private readonly ?string $remoteAddress,
        // Data written here is sent to the client.
        private readonly ThroughStream $outgoing,
        // Data received from the client is written here by the HTTP server.
        ThroughStream $incoming,
        LockerHub $hub,
    ) {
        $this->buffer = new MessageBuffer(
            new CloseFrameChecker(),
            function (MessageInterface $message) use ($hub): void {
                if ($message->isBinary()) {
                    $this->close(Frame::CLOSE_BAD_DATA, 'binary frames are not supported');

                    return;
                }
                $hub->onMessage($this, $message->getPayload());
            },
            function (FrameInterface $frame): void {
                $this->onControlFrame($frame);
            },
            true,
            null,
            self::MAX_PAYLOAD_BYTES,
            self::MAX_PAYLOAD_BYTES,
            function (string $data): void {
                if ($this->outgoing->isWritable()) {
                    $this->outgoing->write($data);
                }
            },
        );

        $incoming->on('data', function (string $data): void {
            $this->buffer->onData($data);
        });
    }

    public function id(): int
    {
        return $this->id;
    }

    public function remoteAddress(): ?string
    {
        return $this->remoteAddress;
    }

    public function send(array $message): void
    {
        if ($this->closing) {
            return;
        }

        $this->buffer->sendMessage(json_encode($message, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
    }

    public function close(int $code, string $reason): void
    {
        if ($this->closing) {
            return;
        }

        $this->closing = true;
        $this->buffer->sendFrame($this->buffer->newCloseFrame($code, $reason));
        $this->outgoing->end();
    }

    private function onControlFrame(FrameInterface $frame): void
    {
        switch ($frame->getOpcode()) {
            case Frame::OP_PING:
                $this->buffer->sendFrame($this->buffer->newFrame($frame->getPayload(), true, Frame::OP_PONG));
                break;
            case Frame::OP_CLOSE:
                // Echo the close frame (RFC 6455, 5.5.1), then end the connection.
                if (!$this->closing) {
                    $this->closing = true;
                    $this->buffer->sendFrame($this->buffer->newFrame($frame->getPayload(), true, Frame::OP_CLOSE));
                    $this->outgoing->end();
                }
                break;
            default:
                // Pong frames need no answer.
                break;
        }
    }
}
