<?php

declare(strict_types=1);

namespace App\Device\Infrastructure\WebSocket;

/**
 * A command on its way from the API to a device, as stored in the Redis
 * outbox. The message is what the device receives; the rest is routing data
 * for the WebSocket server, never sent to the device.
 */
final readonly class CommandEnvelope
{
    /**
     * @param array<string, mixed> $message
     */
    public function __construct(
        public string $correlationId,
        public string $deviceId,
        // Unix time (seconds, with milliseconds) after which the command must not be delivered.
        public float $expiresAt,
        public array $message,
        // Database id of the locker, used to record LockerEvents.
        public ?int $lockerId = null,
    ) {
    }

    public function isExpiredAt(\DateTimeImmutable $now): bool
    {
        return (float) $now->format('U.u') >= $this->expiresAt;
    }

    /**
     * The frame sent to the device: the message plus the correlation id the
     * device must echo in its answer.
     *
     * @return array<string, mixed>
     */
    public function deviceMessage(): array
    {
        return $this->message + ['correlationId' => $this->correlationId];
    }

    public function toJson(): string
    {
        return json_encode([
            'correlationId' => $this->correlationId,
            'deviceId' => $this->deviceId,
            'expiresAt' => $this->expiresAt,
            'lockerId' => $this->lockerId,
            'message' => $this->message,
        ], JSON_THROW_ON_ERROR);
    }

    /**
     * @throws \InvalidArgumentException when the JSON is not a valid envelope
     */
    public static function fromJson(string $json): self
    {
        try {
            $data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new \InvalidArgumentException('Command envelope is not valid JSON.', 0, $e);
        }

        if (
            !\is_array($data)
            || !\is_string($data['correlationId'] ?? null) || $data['correlationId'] === ''
            || !\is_string($data['deviceId'] ?? null) || $data['deviceId'] === ''
            || !\is_int($data['expiresAt'] ?? null) && !\is_float($data['expiresAt'] ?? null)
            || !\is_array($data['message'] ?? null)
            || isset($data['lockerId']) && !\is_int($data['lockerId'])
        ) {
            throw new \InvalidArgumentException('Command envelope is missing a field or has a wrong type.');
        }

        return new self(
            $data['correlationId'],
            $data['deviceId'],
            (float) $data['expiresAt'],
            $data['message'],
            $data['lockerId'] ?? null,
        );
    }
}
