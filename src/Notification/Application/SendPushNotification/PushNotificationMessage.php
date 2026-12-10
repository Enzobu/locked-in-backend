<?php

namespace App\Notification\Application\SendPushNotification;

/**
 * A push notification queued for every device of a customer (Messenger,
 * transport async). Texts are already in the customer's language.
 */
final class PushNotificationMessage
{
    /**
     * @param array<string, string> $data
     */
    public function __construct(
        public readonly int $customerId,
        public readonly string $title,
        public readonly string $body,
        public readonly array $data = [],
    ) {
    }
}
