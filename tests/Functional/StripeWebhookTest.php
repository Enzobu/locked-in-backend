<?php

namespace App\Tests\Functional;

use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Enum\ReservationStatus;
use App\Catalog\Domain\Entity\Locker;
use App\Identity\Domain\Entity\Customer;
use App\Payment\Domain\Enum\DisputeStatus;
use App\Payment\Domain\Enum\PaymentStatus;
use App\Payment\Domain\Enum\RefundStatus;
use Symfony\Component\HttpFoundation\Response;

/**
 * Stripe webhook: payment confirmation/failure sync the reservation and locker,
 * handlers are idempotent and the signature is enforced.
 */
final class StripeWebhookTest extends AbstractApiTestCase
{
    /**
     * @param array{type: string, data: array{object: array<string, mixed>}, id?: string} $event
     */
    private function postWebhook(array $event, bool $validSignature = true, ?int $signedAt = null): \Symfony\Contracts\HttpClient\ResponseInterface
    {
        return $this->postStripeEvent($event['type'], $event['data']['object'], $event['id'] ?? null, $signedAt, $validSignature);
    }

    /**
     * @return array<string, mixed>
     */
    private function event(string $type, string $piId, string $status, int $reservationId, int $amount = 2400, string $currency = 'eur'): array
    {
        return ['type' => $type, 'data' => ['object' => [
            'id' => $piId,
            'object' => 'payment_intent',
            'status' => $status,
            'amount' => $amount,
            'amount_received' => $status === 'succeeded' ? $amount : 0,
            'currency' => $currency,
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
        // Generic message: the verification detail is only logged.
        self::assertSame(['message' => 'Invalid webhook signature.'], $response->toArray(false));
        self::assertSame(ReservationStatus::PENDING, $this->reservation($id)->getStatus());
    }

    /**
     * #82: a captured event cannot be replayed once the 5-minute tolerance has passed.
     */
    public function testAnEventSignedTooLongAgoIsRejected(): void
    {
        $this->createCustomer();
        $id = $this->seedPendingReservation('', $this->createLocker(), $this->future(1, 10), $this->future(1, 12));

        $response = $this->postWebhook($this->event('payment_intent.succeeded', 'pi_1', 'succeeded', $id), signedAt: time() - 301);

        self::assertSame(Response::HTTP_BAD_REQUEST, $response->getStatusCode());
        self::assertSame(ReservationStatus::PENDING, $this->reservation($id)->getStatus());
    }

    /**
     * #82: an event redelivered by Stripe (same id) is acknowledged, not handled again.
     */
    public function testARedeliveredEventIsHandledOnce(): void
    {
        $gateway = $this->useInMemoryPaymentGateway();
        $this->createCustomer();
        $id = $this->seedPendingReservation('', $this->createLocker(), $this->future(1, 10), $this->future(1, 12));
        $reservation = $this->reservation($id);
        $reservation->cancel(new \DateTimeImmutable());
        $this->em->flush();

        $event = $this->event('payment_intent.succeeded', 'pi_1', 'succeeded', $id);
        $event['id'] = 'evt_redelivered';
        self::assertSame(['received' => true], $this->postWebhook($event)->toArray());
        // The refund was recorded as failed: a second handling would refund again.
        $this->em->clear();
        $reservation = $this->reservation($id);
        $reservation->recordRefund(RefundStatus::FAILED);
        $this->em->flush();

        $second = $this->postWebhook($event);

        self::assertSame(Response::HTTP_OK, $second->getStatusCode());
        self::assertSame(['received' => true, 'duplicate' => true], $second->toArray());
        self::assertSame(['pi_1'], $gateway->callsTo('refund'));
        self::assertSame(1, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM processed_payment_event WHERE event_id = ?', ['evt_redelivered']));
    }

    public function testAnEventWithoutIdIsRejected(): void
    {
        $payload = json_encode(['type' => 'payment_intent.succeeded', 'data' => ['object' => ['id' => 'pi_1']]], JSON_THROW_ON_ERROR);
        $timestamp = time();

        $response = $this->client->request('POST', '/api/stripe/webhook', [
            'headers' => [
                'Content-Type' => 'application/json',
                'Stripe-Signature' => sprintf('t=%d,v1=%s', $timestamp, hash_hmac('sha256', $timestamp.'.'.$payload, $_ENV['STRIPE_WEBHOOK_SECRET'] ?? 'whsec_dev_dummy_secret')),
            ],
            'body' => $payload,
        ]);

        self::assertSame(Response::HTTP_BAD_REQUEST, $response->getStatusCode());
    }

    public function testIgnoredEventTypesAreAcknowledgedWithoutBeingRecorded(): void
    {
        $response = $this->postStripeEvent('customer.created', ['id' => 'cus_1', 'object' => 'customer']);

        self::assertSame(['received' => true, 'ignored' => true], $response->toArray());
        self::assertSame(0, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM processed_payment_event'));
    }

    /**
     * #82: a payment of another amount than the reservation's does not confirm it.
     */
    public function testASuccessWithAnotherAmountDoesNotConfirm(): void
    {
        $gateway = $this->useInMemoryPaymentGateway();
        $this->createCustomer();
        $id = $this->seedPendingReservation('', $this->createLocker(), $this->future(1, 10), $this->future(1, 12));

        $this->postWebhook($this->event('payment_intent.succeeded', 'pi_1', 'succeeded', $id, amount: 100));

        $reservation = $this->reservation($id);
        self::assertSame(ReservationStatus::CANCELLED, $reservation->getStatus());
        self::assertSame(['pi_1'], $gateway->callsTo('refund'));
    }

    /**
     * #82: disputes (chargebacks) are recorded on the reservation.
     */
    public function testDisputeEventsAreRecorded(): void
    {
        $this->createCustomer();
        $id = $this->seedPendingReservation('', $this->createLocker(), $this->future(1, 10), $this->future(1, 12));
        $this->postWebhook($this->event('payment_intent.succeeded', 'pi_1', 'succeeded', $id));

        $response = $this->postStripeEvent('charge.dispute.created', [
            'id' => 'dp_1',
            'object' => 'dispute',
            'payment_intent' => 'pi_1',
            'charge' => 'ch_1',
            'amount' => 2400,
            'status' => 'needs_response',
        ]);

        self::assertSame(['received' => true], $response->toArray());
        $reservation = $this->reservation($id);
        self::assertSame(DisputeStatus::NEEDS_RESPONSE, $reservation->getDisputeStatus());
        self::assertSame('dp_1', $reservation->getDisputeId());
    }

    /**
     * #82: a declined card is retried on the same payment; the slot stays held.
     */
    public function testAFailedPaymentAttemptKeepsTheReservationPending(): void
    {
        $customer = $this->createCustomer();
        $locker = $this->createLocker();
        $token = $this->tokenFor($customer);
        $id = $this->seedPendingReservation($token, $locker, $this->future(1, 10), $this->future(1, 12));

        $response = $this->postWebhook($this->event('payment_intent.payment_failed', 'pi_1', 'requires_payment_method', $id));

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        $reservation = $this->reservation($id);
        self::assertSame(ReservationStatus::PENDING, $reservation->getStatus());
        self::assertSame(PaymentStatus::REQUIRES_PAYMENT_METHOD, $reservation->getPaymentStatus());
    }

    public function testACancelledPaymentCancelsAndFreesLocker(): void
    {
        $customer = $this->createCustomer();
        $locker = $this->createLocker();
        $token = $this->tokenFor($customer);
        $id = $this->seedPendingReservation($token, $locker, $this->future(1, 10), $this->future(1, 12));

        $response = $this->postWebhook($this->event('payment_intent.canceled', 'pi_1', 'canceled', $id));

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
