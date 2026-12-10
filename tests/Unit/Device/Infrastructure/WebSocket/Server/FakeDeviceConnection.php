<?php

declare(strict_types=1);

namespace App\Tests\Unit\Device\Infrastructure\WebSocket\Server;

use App\Device\Infrastructure\WebSocket\Server\DeviceConnection;

final class FakeDeviceConnection implements DeviceConnection
{
    /** @var list<array<string, mixed>> */
    public array $sent = [];

    /** @var array{int, string}|null */
    public ?array $closedWith = null;

    public function __construct(
        private readonly int $id,
    ) {
    }

    public function id(): int
    {
        return $this->id;
    }

    public function remoteAddress(): ?string
    {
        return '10.0.0.'.$this->id;
    }

    public function send(array $message): void
    {
        $this->sent[] = $message;
    }

    public function close(int $code, string $reason): void
    {
        $this->closedWith = [$code, $reason];
    }

    /**
     * @return list<string>
     */
    public function sentTypes(): array
    {
        return array_map(static fn (array $message): string => (string) ($message['type'] ?? ''), $this->sent);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function lastSent(): ?array
    {
        return $this->sent === [] ? null : $this->sent[array_key_last($this->sent)];
    }
}
