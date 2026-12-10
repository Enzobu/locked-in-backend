<?php

namespace App\Notification\Application\SendPushNotification;

use App\Notification\Domain\Port\PushDelivery;
use App\Notification\Domain\Port\PushGatewayInterface;
use App\Notification\Domain\Port\PushMessage;
use App\Notification\Domain\Repository\PushDeviceRepositoryInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Delivers a queued push notification to every device of the customer (#93).
 *
 * - A token reported invalid by the provider is forgotten.
 * - A failure is logged and not retried: the notifications are short-lived
 *   (a reminder that arrives late is useless) and a retry would send the
 *   notification again to the devices that already got it. The emails carry
 *   what must not be missed.
 */
#[AsMessageHandler]
final class DeliverPushNotification
{
    public function __construct(
        private readonly PushDeviceRepositoryInterface $devices,
        private readonly PushGatewayInterface $gateway,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @return array<string, int> number of devices per outcome
     */
    public function __invoke(PushNotificationMessage $message): array
    {
        $outcomes = [];
        foreach ($this->devices->findByCustomerId($message->customerId) as $device) {
            $delivery = $this->gateway->send(new PushMessage($device->getToken(), $message->title, $message->body, $message->data));
            $outcomes[$delivery->value] = ($outcomes[$delivery->value] ?? 0) + 1;

            if ($delivery === PushDelivery::INVALID_TOKEN) {
                $this->devices->remove($device);
            } elseif ($delivery === PushDelivery::FAILED) {
                $this->logger->warning('Push notification to device {device} of customer {customer} failed.', [
                    'device' => $device->getId(),
                    'customer' => $message->customerId,
                ]);
            }
        }

        return $outcomes;
    }
}
