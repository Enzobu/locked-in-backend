<?php

namespace App\Notification\Application\UpdateNotificationPreferences;

use App\Notification\Domain\Entity\NotificationPreferences;
use App\Notification\Domain\Repository\NotificationPreferencesRepositoryInterface;

final class UpdateNotificationPreferences
{
    public function __construct(
        private readonly NotificationPreferencesRepositoryInterface $preferences,
    ) {
    }

    public function __invoke(UpdateNotificationPreferencesCommand $command): NotificationPreferences
    {
        $preferences = $this->preferences->findOneByCustomer($command->customer)
            ?? new NotificationPreferences($command->customer);

        $preferences->change($command->reservationReminders, $command->reservationUpdates, new \DateTimeImmutable());
        $this->preferences->save($preferences);

        return $preferences;
    }
}
