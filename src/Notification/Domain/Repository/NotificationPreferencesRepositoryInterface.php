<?php

namespace App\Notification\Domain\Repository;

use App\Identity\Domain\Entity\Customer;
use App\Notification\Domain\Entity\NotificationPreferences;

interface NotificationPreferencesRepositoryInterface
{
    public function findOneByCustomer(Customer $customer): ?NotificationPreferences;

    public function save(NotificationPreferences $preferences): void;
}
