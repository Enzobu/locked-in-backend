<?php

namespace App\Notification\Domain\Port;

/**
 * Outcome of sending a push notification to one device.
 */
enum PushDelivery: string
{
    case SENT = 'sent';
    // The token is no longer valid (app uninstalled, token rotated): forget it.
    case INVALID_TOKEN = 'invalid_token';
    // Provider error or unreachable: the notification is lost (no retry, see SendPushNotification).
    case FAILED = 'failed';
    // Push is not configured on this environment (no credentials).
    case DISABLED = 'disabled';
}
