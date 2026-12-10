<?php

namespace App\Tests\Double\Notification;

use App\Identity\Domain\Entity\Customer;
use App\Notification\Domain\Entity\NotificationPreferences;
use App\Notification\Domain\Repository\NotificationPreferencesRepositoryInterface;

final class InMemoryNotificationPreferencesRepository implements NotificationPreferencesRepositoryInterface
{
    /** @var list<NotificationPreferences> */
    public array $preferences = [];

    public function findOneByCustomer(Customer $customer): ?NotificationPreferences
    {
        foreach ($this->preferences as $preferences) {
            if ($preferences->getCustomer() === $customer) {
                return $preferences;
            }
        }

        return null;
    }

    public function save(NotificationPreferences $preferences): void
    {
        if (!in_array($preferences, $this->preferences, true)) {
            $this->preferences[] = $preferences;
        }
    }
}
