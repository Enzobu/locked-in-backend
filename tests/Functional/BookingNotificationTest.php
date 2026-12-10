<?php

namespace App\Tests\Functional;

use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Port\BookingMailerInterface;
use App\Catalog\Domain\Enum\LockerStatus;
use App\Identity\Domain\Entity\Customer;
use App\Notification\Application\SendPushNotification\PushNotificationMessage;
use App\Notification\Domain\Entity\PushDevice;
use App\Notification\Domain\Enum\PushPlatform;
use App\Payment\Domain\Enum\PaymentStatus;
use App\Payment\Domain\Enum\RefundStatus;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;
use Symfony\Component\Mime\Email;

/**
 * Emails (#90, #76) and push notifications (#93) of the Booking module, sent
 * by the real flows: payment webhook, cancellation, close, scheduled reminders.
 */
final class BookingNotificationTest extends AbstractApiTestCase
{
    use ReservationFactory;

    /**
     * @param array<string, mixed> $event
     */
    private function postWebhook(array $event): void
    {
        $payload = json_encode($event, JSON_THROW_ON_ERROR);
        $timestamp = time();
        $secret = $_ENV['STRIPE_WEBHOOK_SECRET'] ?? 'whsec_dev_dummy_secret';

        $response = $this->client->request('POST', '/api/stripe/webhook', [
            'headers' => [
                'Content-Type' => 'application/json',
                'Stripe-Signature' => sprintf('t=%d,v1=%s', $timestamp, hash_hmac('sha256', $timestamp.'.'.$payload, $secret)),
            ],
            'body' => $payload,
        ]);
        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
    }

    private function customerSpeaking(string $locale, string $email = 'customer@test.com'): Customer
    {
        $customer = $this->createCustomer($email);
        $customer->setLocale($locale);
        $customer->setStripeCustomerId('cus_1');
        $this->em->flush();

        return $customer;
    }

    private function pendingReservation(Customer $customer): Reservation
    {
        $reservation = (new Reservation())
            ->setCustomer($customer)
            ->setLocker($this->createLocker())
            ->setStartsAt($this->future(2))
            ->setEndsAt($this->future(2, 12))
            ->setPlannedAmountCents(2400);
        $reservation->recordPayment('pi_1', PaymentStatus::REQUIRES_PAYMENT_METHOD);
        $this->em->persist($reservation);
        $this->em->flush();

        return $reservation;
    }

    private function registerDevice(Customer $customer, string $token = 'fcm-token-1'): void
    {
        $this->em->persist(new PushDevice($customer, $token, PushPlatform::ANDROID, new \DateTimeImmutable()));
        $this->em->flush();
    }

    /**
     * @return list<PushNotificationMessage>
     */
    private function queuedPushNotifications(): array
    {
        $transport = static::getContainer()->get('messenger.transport.async');
        self::assertInstanceOf(InMemoryTransport::class, $transport);

        $messages = [];
        foreach ($transport->getSent() as $envelope) {
            if ($envelope->getMessage() instanceof PushNotificationMessage) {
                $messages[] = $envelope->getMessage();
            }
        }

        return $messages;
    }

    private function runCommand(string $command): string
    {
        $tester = new CommandTester((new Application(self::$kernel))->find($command));
        $tester->execute([]);
        $tester->assertCommandIsSuccessful();

        return $tester->getDisplay();
    }

    /**
     * @return list<Email>
     */
    private function emailsOfType(string $type): array
    {
        return array_values(array_filter($this->sentEmails(), static fn (Email $email): bool => self::emailType($email) === $type));
    }

    public function testThePaymentConfirmationSendsTheReceiptInTheCustomersLanguage(): void
    {
        $customer = $this->customerSpeaking('de');
        $this->registerDevice($customer);
        $reservation = $this->pendingReservation($customer);

        $event = ['type' => 'payment_intent.succeeded', 'data' => ['object' => [
            'id' => 'pi_1',
            'status' => 'succeeded',
            'metadata' => ['flow' => 'initial', 'reservation_id' => (string) $reservation->getId()],
        ]]];
        $this->postWebhook($event);
        $pushes = $this->queuedPushNotifications();
        // Stripe retries events: a replay sends nothing more.
        $this->postWebhook($event);

        $emails = $this->emailsOfType('reservation_confirmed');
        self::assertCount(1, $emails);
        $email = $emails[0];
        $code = 'RES-'.$reservation->getId();
        self::assertSame('customer@test.com', $email->getTo()[0]->getAddress());
        self::assertSame(sprintf('Ihre Reservierung %s ist bestätigt', $code), $email->getSubject());
        self::assertSame($code, $email->getHeaders()->get('X-Locked-In-Reservation')?->getBodyAsString());
        $html = (string) $email->getHtmlBody();
        self::assertStringContainsString('Ihre Quittung', $html);
        self::assertStringContainsString('24,00', $html);
        self::assertStringContainsString('Main St', $html);
        self::assertStringContainsString('lockedin://app/reservations/'.$reservation->getId(), $html);
        self::assertStringContainsString('Bezahlter Betrag', (string) $email->getTextBody());

        self::assertCount(1, $pushes);
        self::assertSame('Reservierung bestätigt', $pushes[0]->title);
        self::assertSame('reservation.confirmed', $pushes[0]->data['type']);
        self::assertSame((string) $reservation->getId(), $pushes[0]->data['reservationId']);
    }

    public function testTheCancellationEmailTellsTheRefund(): void
    {
        $this->useInMemoryPaymentGateway();
        $customer = $this->customerSpeaking('fr');
        $reservation = $this->createReservation($customer, $this->createLocker(LockerStatus::RESERVED), 'confirmed', '+1 day', '+1 day 2 hours');

        $response = $this->authedRequest('POST', '/api/reservations/'.$reservation->getId().'/cancel', $this->tokenFor($customer));

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        $email = $this->lastEmailTo('customer@test.com');
        self::assertSame('reservation_cancelled', self::emailType($email));
        self::assertSame(sprintf('Votre réservation RES-%d est annulée', $reservation->getId()), $email->getSubject());
        self::assertMatchesRegularExpression('/Vous avez été remboursé de 24,00\s€/u', (string) $email->getTextBody());
    }

    public function testCancellingAfterTheStartTellsThereIsNoRefund(): void
    {
        $this->useInMemoryPaymentGateway();
        $customer = $this->customerSpeaking('en');
        $reservation = $this->createReservation($customer, $this->createLocker(LockerStatus::OCCUPIED), 'confirmed', '-10 minutes', '+1 hour');

        $this->authedRequest('POST', '/api/reservations/'.$reservation->getId().'/cancel', $this->tokenFor($customer));

        self::assertStringContainsString('it is not refunded', (string) $this->lastEmailTo('customer@test.com')->getTextBody());
    }

    public function testClosingWithOvertimeSendsTheOvertimeEmail(): void
    {
        $this->useInMemoryPaymentGateway();
        $customer = $this->customerSpeaking('it');
        $reservation = $this->createReservation($customer, $this->createLocker(LockerStatus::OCCUPIED), 'active', '-3 hours', '-40 minutes');

        $response = $this->authedRequest('POST', '/api/reservations/'.$reservation->getId().'/close', $this->tokenFor($customer));

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        $email = $this->lastEmailTo('customer@test.com');
        self::assertSame('overtime_charged', self::emailType($email));
        self::assertStringContainsString('Sforamento', (string) $email->getSubject());
        self::assertStringContainsString('9,00', (string) $email->getHtmlBody());
        self::assertStringContainsString('addebitato sul metodo di pagamento', (string) $email->getTextBody());
    }

    public function testTheReminderBeforeTheEndIsSentOnceByEmailAndPush(): void
    {
        $customer = $this->customerSpeaking('en');
        $this->registerDevice($customer);
        $this->createReservation($customer, $this->createLocker(LockerStatus::OCCUPIED), 'active', '-2 hours', '+10 minutes');

        self::assertStringContainsString('Sent 1 reminder(s).', $this->runCommand('app:reservations:send-reminders'));
        self::assertStringContainsString('Sent 0 reminder(s).', $this->runCommand('app:reservations:send-reminders'));

        $emails = $this->emailsOfType('reservation_ending_soon');
        self::assertCount(1, $emails);
        self::assertStringContainsString('Your reservation ends at', (string) $emails[0]->getTextBody());
        self::assertStringContainsString('€3.00', (string) $emails[0]->getTextBody());
        $pushes = $this->queuedPushNotifications();
        self::assertCount(1, $pushes);
        self::assertSame('reservation.ending_soon', $pushes[0]->data['type']);
        self::assertSame('reservation_reminders', $pushes[0]->data['category']);
    }

    public function testRemindersTurnedOffSendNoPushButTheEmail(): void
    {
        $customer = $this->customerSpeaking('fr');
        $this->registerDevice($customer);
        $this->createReservation($customer, $this->createLocker(LockerStatus::OCCUPIED), 'active', '-2 hours', '+10 minutes');
        $this->authedRequest('PATCH', '/api/notification-preferences', $this->tokenFor($customer), ['reservationReminders' => false], 'application/merge-patch+json');

        $this->runCommand('app:reservations:send-reminders');

        self::assertSame([], $this->queuedPushNotifications());
        self::assertCount(1, $this->emailsOfType('reservation_ending_soon'));
    }

    /**
     * Every Booking email renders in every language, without a missing text.
     */
    public function testEveryEmailRendersInEveryLanguage(): void
    {
        $mailer = static::getContainer()->get(BookingMailerInterface::class);
        $locker = $this->createLocker(priceCents: 1200, surchargePercent: 20);

        foreach (Customer::LOCALES as $locale) {
            $customer = $this->customerSpeaking($locale, $locale.'@test.com');
            $completed = $this->createReservation($customer, $locker, 'active', '-3 hours', '-1 hour');
            $completed->complete(new \DateTimeImmutable(), 60, 1200);
            $completed->recordOvertimePayment(null, PaymentStatus::FAILED);
            $cancelled = $this->createReservation($customer, $locker, 'cancelled', '+1 day', '+1 day 1 hour');
            $cancelled->recordRefund(RefundStatus::PENDING, 're_1', 2400);
            $this->em->flush();

            $mailer->sendReservationConfirmed($completed);
            $mailer->sendReservationEndingSoon($completed);
            $mailer->sendOvertimeCharged($completed);
            $mailer->sendReservationCancelled($cancelled);
            $mailer->sendLatePaymentRefunded($cancelled);

            $emails = $this->sentEmails($locale.'@test.com');
            self::assertCount(5, $emails, $locale);
            foreach ($emails as $email) {
                $type = (string) self::emailType($email);
                foreach ([(string) $email->getSubject(), (string) $email->getHtmlBody(), (string) $email->getTextBody()] as $content) {
                    self::assertDoesNotMatchRegularExpression('/\b(booking|common|reservation_[a-z_]+|overtime_charged|late_payment_refunded)\.[a-z_]+\b/', $content, $locale.' '.$type);
                    self::assertDoesNotMatchRegularExpression('/%[a-z]+%/', $content, $locale.' '.$type);
                }
                self::assertStringContainsString('RES-', (string) $email->getSubject(), $locale.' '.$type);
                self::assertSame($locale, $email->getLocale(), $type);
            }
        }
    }

    public function testEveryLanguageHasEveryPushText(): void
    {
        $translator = static::getContainer()->get('translator');
        $catalogue = static fn (string $locale): array => $translator->getCatalogue($locale)->all('push');

        $reference = array_keys($catalogue('fr'));
        sort($reference);
        self::assertNotEmpty($reference);
        foreach (Customer::LOCALES as $locale) {
            $keys = array_keys($catalogue($locale));
            sort($keys);
            self::assertSame($reference, $keys, $locale);
        }
    }
}
