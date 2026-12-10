<?php

namespace App\Notification\Infrastructure\Api\Dto;

use App\Identity\Domain\Entity\Customer;
use App\Notification\Application\UpdateNotificationPreferences\UpdateNotificationPreferencesCommand;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Body of PATCH /api/notification-preferences. An absent or null field is
 * left unchanged.
 */
final class UpdateNotificationPreferencesInput
{
    #[Assert\Type('bool')]
    public ?bool $reservationReminders = null;

    #[Assert\Type('bool')]
    public ?bool $reservationUpdates = null;

    public function toCommand(Customer $customer): UpdateNotificationPreferencesCommand
    {
        return new UpdateNotificationPreferencesCommand($customer, $this->reservationReminders, $this->reservationUpdates);
    }
}
