<?php

namespace App\Tests\Functional;

use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Enum\ReservationStatus;
use App\Catalog\Domain\Entity\Locker;
use App\Identity\Domain\Entity\Customer;
use App\Payment\Domain\Enum\PaymentStatus;
use App\Payment\Domain\Enum\RefundStatus;
use Symfony\Component\HttpFoundation\Response;

/**
 * Stripe webhook: payment confirmation/failure sync the reservation and locker,
 * handlers are idempotent and the signature is enforced.
 */
final class StripeWebhookTest extends AbstractApiTestCase
{
    private function webhookSecret(): string
    {
        return $_ENV['STRIPE_WEBHOOK_SECRET'] ?? 'whsec_dev_dummy_secret';
    }

    /**
     * @param array<string, mixed> $event
     */
    private function postWebhook(array $event, bool $validSignature = true): \Symfony\Contracts\HttpClient\ResponseInterface
    {
        $payload = json_encode($event, JSON_THROW_ON_ERROR);
        $timestamp = time();
        $signature = $validSignature
            ? hash_hmac('sha256', $timestamp.'.'.$payload, $this->webhookSecret())
            : 'deadbeef';

        return $this->client->request('POST', '/api/stripe/webhook', [
            'headers' => [
                'Content-Type' => 'application/json',
                'Stripe-Signature' => sprintf('t=%d,v1=%s', $timestamp, $signature),
            ],
            'body' => $payload,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function event(string $type, string $piId, string $status, int $reservationId): array
    {
        return ['type' => $type, 'data' => ['object' => [
            'id' => $piId,
            'status' => $status,
            'metadata' => ['flow' => 'initial', 'reservation_id' => (string) $reservationId],
        ]]];
    }

    /**
     * A PENDING reservation whose payment "pi_1" was created, as after
     * POST /api/payments/intents.
     */
    private function seedPendingReservation(string $token, Locker $locker, \DateTimeImmutable $start, \DateTimeImmutable $end): int
    {
        $customer = $this->em->getRepository(Customer::class)->findOneBy([]);
        $reservation = (new Reservation())
            ->setCustomer($customer)
            ->setLocker($locker)
            ->setStartsAt($start)
            ->setEndsAt($end)
            ->setPlannedAmountCents(2400);
        $reservation->recordPayment('pi_1', PaymentStatus::REQUIRES_PAYMENT_METHOD);
        $this->em->persist($reservation);
        $this->em->flush();

        return (int) $reservation->getId();
    }

    private function reservation(int $id): Reservation
    {
        $this->em->clear();

        return $this->em->find(Reservation::class, $id);
    }

    private function locker(int $id): Locker
    {
        return $this->em->find(Locker::class, $id);
    }

    public function testSucceededConfirmsReservationAndReservesLocker(): void
    {
        $customer = $this->createCustomer();
        $locker = $this->createLocker();
        $token = $this->tokenFor($customer);
        $id = $this->seedPendingReservation($token, $locker, $this->future(1, 10), $this->future(1, 12));

        $response = $this->postWebhook($this->event('payment_intent.succeeded', 'pi_1', 'succeeded', $id));

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        $reservation = $this->reservation($id);
        self::assertSame(ReservationStatus::CONFIRMED, $reservation->getStatus());
        self::assertSame(PaymentStatus::SUCCEEDED, $reservation->getPaymentStatus());
        self::assertSame('reserved', $this->locker($locker->getId())->getStatus()->value);
    }

    public function testWebhookIsIdempotent(): void
    {
        $customer = $this->createCustomer();
        $locker = $this->createLocker();
        $token = $this->tokenFor($customer);
        $id = $this->seedPendingReservation($token, $locker, $this->future(1, 10), $this->future(1, 12));

        $this->postWebhook($this->event('payment_intent.succeeded', 'pi_1', 'succeeded', $id));
        $second = $this->postWebhook($this->event('payment_intent.succeeded', 'pi_1', 'succeeded', $id));

        self::assertSame(Response::HTTP_OK, $second->getStatusCode());
        self::assertSame(ReservationStatus::CONFIRMED, $this->reservation($id)->getStatus());
    }

    public function testInvalidSignatureIsRejected(): void
    {
        $customer = $this->createCustomer();
        $locker = $this->createLocker();
        $token = $this->tokenFor($customer);
        $id = $this->seedPendingReservation($token, $locker, $this->future(1, 10), $this->future(1, 12));

        $response = $this->postWebhook($this->event('payment_intent.succeeded', 'pi_1', 'succeeded', $id), validSignature: false);

        self::assertSame(Response::HTTP_BAD_REQUEST, $response->getStatusCode());
    }

    public function testPaymentFailedCancelsAndFreesLocker(): void
    {
        $customer = $this->createCustomer();
        $locker = $this->createLocker();
        $token = $this->tokenFor($customer);
        $id = $this->seedPendingReservation($token, $locker, $this->future(1, 10), $this->future(1, 12));

        $response = $this->postWebhook($this->event('payment_intent.payment_failed', 'pi_1', 'requires_payment_method', $id));

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertSame(ReservationStatus::CANCELLED, $this->reservation($id)->getStatus());
        self::assertSame('available', $this->locker($locker->getId())->getStatus()->value);
    }

    public function testLockerBecomesOccupiedWhenConfirmedSlotCoversNow(): void
    {
        $customer = $this->createCustomer();
        $locker = $this->createLocker();
        $token = $this->tokenFor($customer);
        $id = $this->seedPendingReservation($token, $locker, $this->future(30, 10), $this->future(30, 12));

        // Move the slot so it spans "now", then confirm it.
        $this->em->clear();
        $reservation = $this->em->find(Reservation::class, $id);
        $reservation->setStartsAt(new \DateTimeImmutable('-1 hour'));
        $reservation->setEndsAt(new \DateTimeImmutable('+1 hour'));
        $this->em->flush();

        $this->postWebhook($this->event('payment_intent.succeeded', 'pi_1', 'succeeded', $id));

        self::assertSame('occupied', $this->locker($locker->getId())->getStatus()->value);
    }

    public function testUnknownReservationIsAcked(): void
    {
        $this->createCustomer();
        $response = $this->postWebhook($this->event('payment_intent.succeeded', 'pi_x', 'succeeded', 99999999));

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
    }

    public function testThePaymentMethodIsRecordedWithTheConfirmation(): void
    {
        $this->createCustomer();
        $id = $this->seedPendingReservation('', $this->createLocker(), $this->future(1, 10), $this->future(1, 12));

        $event = $this->event('payment_intent.succeeded', 'pi_1', 'succeeded', $id);
        $event['data']['object']['payment_method'] = 'pm_card_visa';
        $this->postWebhook($event);

        self::assertSame('pm_card_visa', $this->reservation($id)->getPaymentMethodId());
    }

    /**
     * #76: the customer paid while the reservation was being cancelled: the
     * slot is gone, the payment is refunded.
     */
    public function testAPaymentSucceedingAfterTheCancellationIsRefunded(): void
    {
        $gateway = $this->useInMemoryPaymentGateway();
        $this->createCustomer();
        $id = $this->seedPendingReservation('', $this->createLocker(), $this->future(1, 10), $this->future(1, 12));
        $reservation = $this->reservation($id);
        $reservation->cancel(new \DateTimeImmutable());
        $this->em->flush();

        $this->postWebhook($this->event('payment_intent.succeeded', 'pi_1', 'succeeded', $id));

        self::assertSame(['pi_1'], $gateway->callsTo('refund'));
        $reservation = $this->reservation($id);
        self::assertSame(ReservationStatus::CANCELLED, $reservation->getStatus());
        self::assertSame(RefundStatus::SUCCEEDED, $reservation->getRefundStatus());
    }

    /**
     * #76: refunds reported by Stripe (charge.refunded, refund.updated,
     * refund.failed) are recorded on the reservation.
     */
    public function testRefundEventsAreRecorded(): void
    {
        $this->createCustomer();
        $id = $this->seedPendingReservation('', $this->createLocker(), $this->future(1, 10), $this->future(1, 12));
        $reservation = $this->reservation($id);
        $reservation->confirmPayment();
        $reservation->cancel(new \DateTimeImmutable());
        $reservation->recordRefund(RefundStatus::PENDING, 're_1', 2400);
        $this->em->flush();

        $charge = $this->postWebhook(['type' => 'charge.refunded', 'data' => ['object' => [
            'id' => 'ch_1',
            'object' => 'charge',
            'payment_intent' => 'pi_1',
            'amount_refunded' => 2400,
            'refunded' => true,
            'refunds' => ['data' => [['id' => 're_1', 'status' => 'succeeded']]],
        ]]]);
        self::assertSame(Response::HTTP_OK, $charge->getStatusCode());
        self::assertSame(RefundStatus::SUCCEEDED, $this->reservation($id)->getRefundStatus());

        $this->postWebhook(['type' => 'refund.failed', 'data' => ['object' => [
            'id' => 're_1',
            'object' => 'refund',
            'payment_intent' => 'pi_1',
            'status' => 'failed',
            'amount' => 2400,
        ]]]);
        $reservation = $this->reservation($id);
        self::assertSame(RefundStatus::FAILED, $reservation->getRefundStatus());
        self::assertSame('re_1', $reservation->getRefundId());
        self::assertSame(2400, $reservation->getRefundAmountCents());
    }

    public function testARefundEventWithoutPaymentIsRejected(): void
    {
        $response = $this->postWebhook(['type' => 'charge.refunded', 'data' => ['object' => ['id' => 'ch_1']]]);

        self::assertSame(Response::HTTP_BAD_REQUEST, $response->getStatusCode());
    }

    public function testARefundOfAnUnknownPaymentIsAcked(): void
    {
        $response = $this->postWebhook(['type' => 'refund.updated', 'data' => ['object' => ['id' => 're_x', 'payment_intent' => 'pi_x', 'status' => 'succeeded']]]);

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
    }
}
