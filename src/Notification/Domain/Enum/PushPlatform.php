<?php

namespace App\Notification\Domain\Enum;

/**
 * Platform of a device registered for push notifications (#93). Both are
 * reached through Firebase Cloud Messaging (APNs behind FCM for iOS).
 */
enum PushPlatform: string
{
    case ANDROID = 'android';
    case IOS = 'ios';
}
