<?php

namespace App\Tests\Double\Notification;

use App\Notification\Domain\Port\PushDelivery;
use App\Notification\Domain\Port\PushGatewayInterface;
use App\Notification\Domain\Port\PushMessage;

/**
 * Records the push notifications instead of calling FCM. The outcome of a
 * token can be configured.
 */
final class InMemoryPushGateway implements PushGatewayInterface
{
    /** @var list<PushMessage> */
    public array $sent = [];

    /** @var array<string, PushDelivery> */
    public array $outcomes = [];

    public function send(PushMessage $message): PushDelivery
    {
        $this->sent[] = $message;

        return $this->outcomes[$message->token] ?? PushDelivery::SENT;
    }
}
