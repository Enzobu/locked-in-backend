<?php

namespace App\Tests\Unit\Notification\Application;

use App\Identity\Domain\Entity\Customer;
use App\Notification\Application\RegisterPushDevice\RegisterPushDevice;
use App\Notification\Application\RegisterPushDevice\RegisterPushDeviceCommand;
use App\Notification\Application\SendPushNotification\DeliverPushNotification;
use App\Notification\Application\SendPushNotification\PushNotificationMessage;
use App\Notification\Application\SendPushNotification\SendPushNotification;
use App\Notification\Application\UnregisterPushDevice\UnregisterPushDevice;
use App\Notification\Application\UpdateNotificationPreferences\UpdateNotificationPreferences;
use App\Notification\Application\UpdateNotificationPreferences\UpdateNotificationPreferencesCommand;
use App\Notification\Domain\Enum\NotificationCategory;
use App\Notification\Domain\Enum\PushPlatform;
use App\Notification\Domain\Port\PushDelivery;
use App\Tests\Double\BookingFixtures;
use App\Tests\Double\Notification\InMemoryNotificationPreferencesRepository;
use App\Tests\Double\Notification\InMemoryPushDeviceRepository;
use App\Tests\Double\Notification\InMemoryPushGateway;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;

#[CoversClass(RegisterPushDevice::class)]
#[CoversClass(UnregisterPushDevice::class)]
#[CoversClass(UpdateNotificationPreferences::class)]
#[CoversClass(SendPushNotification::class)]
#[CoversClass(DeliverPushNotification::class)]
final class PushNotificationsTest extends TestCase
{
    use BookingFixtures;

    private InMemoryPushDeviceRepository $devices;
    private InMemoryNotificationPreferencesRepository $preferences;
    /** @var list<object> */
    private array $dispatched = [];
    private SendPushNotification $send;

    protected function setUp(): void
    {
        $this->devices = new InMemoryPushDeviceRepository();
        $this->preferences = new InMemoryNotificationPreferencesRepository();
        $bus = new class ($this->dispatched) implements MessageBusInterface {
            /** @param list<object> $dispatched */
            public function __construct(private array &$dispatched)
            {
            }

            public function dispatch(object $message, array $stamps = []): Envelope
            {
                $this->dispatched[] = $message;

                return new Envelope($message, $stamps);
            }
        };
        $this->send = new SendPushNotification($this->devices, $this->preferences, $bus);
    }

    private function register(Customer $customer, string $token, PushPlatform $platform = PushPlatform::ANDROID): void
    {
        (new RegisterPushDevice($this->devices))(new RegisterPushDeviceCommand($customer, $token, $platform));
    }

    public function testRegisteringATokenTwiceKeepsOneDevice(): void
    {
        $customer = $this->customer();

        $this->register($customer, 'token-1');
        $this->register($customer, 'token-1', PushPlatform::IOS);

        self::assertCount(1, $this->devices->devices);
        self::assertSame(PushPlatform::IOS, $this->devices->devices[0]->getPlatform());
    }

    public function testATokenRegisteredByAnotherAccountMovesToIt(): void
    {
        $first = $this->customer();
        $second = $this->customer();
        $this->register($first, 'shared-phone');

        $this->register($second, 'shared-phone');

        self::assertSame([], $this->devices->findByCustomerId((int) $first->getId()));
        self::assertCount(1, $this->devices->findByCustomerId((int) $second->getId()));
    }

    public function testUnregisteringOnlyRemovesATokenOfTheCustomer(): void
    {
        $owner = $this->customer();
        $other = $this->customer();
        $this->register($owner, 'token-1');
        $unregister = new UnregisterPushDevice($this->devices);

        $unregister($other, 'token-1');
        self::assertCount(1, $this->devices->devices);

        $unregister($owner, 'token-1');
        $unregister($owner, 'unknown');
        self::assertSame([], $this->devices->devices);
    }

    public function testANotificationIsQueuedForACustomerWithADevice(): void
    {
        $customer = $this->customer();
        $this->register($customer, 'token-1');

        self::assertTrue(($this->send)($customer, NotificationCategory::RESERVATION_UPDATES, 'Title', 'Body', ['type' => 'reservation.confirmed']));

        self::assertCount(1, $this->dispatched);
        $message = $this->dispatched[0];
        self::assertInstanceOf(PushNotificationMessage::class, $message);
        self::assertSame($customer->getId(), $message->customerId);
        self::assertSame(['type' => 'reservation.confirmed', 'category' => 'reservation_updates'], $message->data);
    }

    public function testNothingIsQueuedWithoutDevice(): void
    {
        self::assertFalse(($this->send)($this->customer(), NotificationCategory::RESERVATION_UPDATES, 'Title', 'Body'));
        self::assertSame([], $this->dispatched);
    }

    public function testACategoryTurnedOffIsNotSent(): void
    {
        $customer = $this->customer();
        $this->register($customer, 'token-1');
        (new UpdateNotificationPreferences($this->preferences))(new UpdateNotificationPreferencesCommand($customer, reservationReminders: false));

        self::assertFalse(($this->send)($customer, NotificationCategory::RESERVATION_REMINDERS, 'Title', 'Body'));
        self::assertTrue(($this->send)($customer, NotificationCategory::RESERVATION_UPDATES, 'Title', 'Body'));
        self::assertCount(1, $this->dispatched);
    }

    public function testAnAbsentPreferenceIsLeftUnchanged(): void
    {
        $customer = $this->customer();
        $update = new UpdateNotificationPreferences($this->preferences);
        $update(new UpdateNotificationPreferencesCommand($customer, reservationReminders: false, reservationUpdates: false));

        $preferences = $update(new UpdateNotificationPreferencesCommand($customer, reservationUpdates: true));

        self::assertFalse($preferences->hasReservationReminders());
        self::assertTrue($preferences->hasReservationUpdates());
        self::assertCount(1, $this->preferences->preferences);
    }

    public function testAnAnonymizedCustomerIsNeverNotified(): void
    {
        $customer = $this->customer();
        $this->register($customer, 'token-1');
        $customer->anonymize(new \DateTimeImmutable());

        self::assertFalse(($this->send)($customer, NotificationCategory::RESERVATION_UPDATES, 'Title', 'Body'));
    }

    public function testDeliveryReachesEveryDeviceAndForgetsInvalidTokens(): void
    {
        $customer = $this->customer();
        $this->register($customer, 'valid');
        $this->register($customer, 'uninstalled');
        $this->register($this->customer(), 'someone-else');
        $gateway = new InMemoryPushGateway();
        $gateway->outcomes['uninstalled'] = PushDelivery::INVALID_TOKEN;

        $outcomes = (new DeliverPushNotification($this->devices, $gateway, new NullLogger()))(
            new PushNotificationMessage((int) $customer->getId(), 'Title', 'Body', ['type' => 'reservation.ended']),
        );

        self::assertSame(['sent' => 1, 'invalid_token' => 1], $outcomes);
        self::assertSame(['valid', 'uninstalled'], array_map(static fn ($m): string => $m->token, $gateway->sent));
        self::assertSame('Title', $gateway->sent[0]->title);
        self::assertSame(['type' => 'reservation.ended'], $gateway->sent[0]->data);
        self::assertNull($this->devices->findOneByToken('uninstalled'));
        self::assertNotNull($this->devices->findOneByToken('valid'));
    }
}
