<?php

namespace App\Notification\Domain\Enum;

/**
 * Kinds of push notifications a customer can turn off (#93), see
 * NotificationPreferences.
 */
enum NotificationCategory: string
{
    // End-of-reservation reminders: 15 minutes before, at the end, overtime started.
    case RESERVATION_REMINDERS = 'reservation_reminders';
    // Changes of a reservation: payment confirmed, cancellation and refund.
    case RESERVATION_UPDATES = 'reservation_updates';
}
