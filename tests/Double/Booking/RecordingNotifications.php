<?php

namespace App\Tests\Double\Booking;

use App\Booking\Application\Notification\ReservationNotifier;
use Psr\Log\NullLogger;

/**
 * A ReservationNotifier whose emails and push notifications are recorded
 * (unit tests).
 */
final class RecordingNotifications
{
    public readonly RecordingBookingMailer $mailer;
    public readonly RecordingBookingPushNotifier $push;
    public readonly ReservationNotifier $notifier;

    public function __construct()
    {
        $this->mailer = new RecordingBookingMailer();
        $this->push = new RecordingBookingPushNotifier();
        $this->notifier = new ReservationNotifier($this->mailer, $this->push, new NullLogger());
    }
}
