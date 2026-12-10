<?php

namespace App\Notification\Application\UpdateNotificationPreferences;

use App\Identity\Domain\Entity\Customer;

/**
 * A null preference is left unchanged.
 */
final class UpdateNotificationPreferencesCommand
{
    public function __construct(
        public readonly Customer $customer,
        public readonly ?bool $reservationReminders = null,
        public readonly ?bool $reservationUpdates = null,
    ) {
    }
}
