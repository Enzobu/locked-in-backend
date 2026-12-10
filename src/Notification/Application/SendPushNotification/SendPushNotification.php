<?php

namespace App\Notification\Application\SendPushNotification;

use App\Identity\Domain\Entity\Customer;
use App\Notification\Domain\Enum\NotificationCategory;
use App\Notification\Domain\Repository\NotificationPreferencesRepositoryInterface;
use App\Notification\Domain\Repository\PushDeviceRepositoryInterface;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Sends a push notification to every device of a customer (#93), when the
 * customer accepts its category (NotificationPreferences).
 *
 * The notification is queued (Messenger, transport async) and delivered by
 * the worker (DeliverPushNotification): the caller never waits for the push
 * provider.
 */
final class SendPushNotification
{
    public function __construct(
        private readonly PushDeviceRepositoryInterface $devices,
        private readonly NotificationPreferencesRepositoryInterface $preferences,
        private readonly MessageBusInterface $bus,
    ) {
    }

    /**
     * @param array<string, string> $data payload read by the app
     *
     * @return bool true when the notification was queued
     */
    public function __invoke(Customer $customer, NotificationCategory $category, string $title, string $body, array $data = []): bool
    {
        $customerId = $customer->getId();
        if ($customerId === null || $customer->isAnonymized()) {
            return false;
        }

        $preferences = $this->preferences->findOneByCustomer($customer);
        if ($preferences !== null && !$preferences->allows($category)) {
            return false;
        }

        if (!$this->devices->hasDevices($customer)) {
            return false;
        }

        $this->bus->dispatch(new PushNotificationMessage($customerId, $title, $body, $data + ['category' => $category->value]));

        return true;
    }
}
