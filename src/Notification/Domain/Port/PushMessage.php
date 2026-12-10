<?php

namespace App\Notification\Domain\Port;

/**
 * A push notification for one device.
 */
final class PushMessage
{
    /**
     * @param array<string, string> $data payload read by the app (type, reservationId…)
     */
    public function __construct(
        public readonly string $token,
        public readonly string $title,
        public readonly string $body,
        public readonly array $data = [],
    ) {
    }
}
