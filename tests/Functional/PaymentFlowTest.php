<?php

namespace App\Tests\Functional;

use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Enum\ReservationStatus;
use App\Payment\Domain\Enum\PaymentStatus;
use App\Payment\Domain\Enum\RefundStatus;
use App\Payment\Domain\Port\PaymentRequest;
use App\Tests\Double\InMemoryPaymentGateway;
use Symfony\Component\HttpFoundation\Response;

/**
 * End-to-end payment flow over HTTP with the in-memory payment gateway in
 * place of Stripe: payment intent, webhook confirmation, overtime, refund.
 */
final class PaymentFlowTest extends AbstractApiTestCase
{
    private InMemoryPaymentGateway $gateway;

    protected function setUp(): void
    {
        parent::setUp();
        $this->gateway = $this->useInMemoryPaymentGateway();
    }

    /**
     * @param array<string, mixed> $object
     */
    private function webhook(string $type, array $object): int
    {
        $payload = json_encode(['type' => $type, 'data' => ['object' => $object]], JSON_THROW_ON_ERROR);
        $timestamp = time();
        $signature = hash_hmac('sha256', $timestamp.'.'.$payload, $_ENV['STRIPE_WEBHOOK_SECRET'] ?? 'whsec_dev_dummy_secret');

        return $this->client->request('POST', '/api/stripe/webhook', [
            'headers' => ['Content-Type' => 'application/json', 'Stripe-Signature' => sprintf('t=%d,v1=%s', $timestamp, $signature)],
            'body' => $payload,
        ])->getStatusCode();
    }

    /**
     * The fields of a JSON-LD body, without the @context, @type and @id keys.
     *
     * @param array<string, mixed> $body
     *
     * @return list<string>
     */
    private static function fields(array $body): array
    {
        return array_values(array_filter(array_keys($body), static fn (string $key): bool => !str_starts_with($key, '@')));
    }

    private function reservation(int $id): Reservation
    {
        $this->em->clear();

        return $this->em->find(Reservation::class, $id);
    }

    /**
     * @return array<string, mixed>
     */
    private function payFor(string $token, int $lockerId, \DateTimeImmutable $start, \DateTimeImmutable $end): array
    {
        $response = $this->client->request('POST', '/api/payments/intents', [
            'headers' => ['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json'],
            'json' => ['locker' => (string) $lockerId, 'startsAt' => $this->iso($start), 'endsAt' => $this->iso($end)],
        ]);
        self::assertSame(Response::HTTP_CREATED, $response->getStatusCode());
        self::assertStringStartsWith('application/json', $response->getHeaders()['content-type'][0]);

        $body = $response->toArray();
        self::assertSame(
            ['reservationId', 'amountCents', 'currency', 'paymentIntentId', 'clientSecret', 'status', 'idempotentReuse'],
            array_keys($body),
        );
        self::assertFalse($body['idempotentReuse']);

        self::assertSame(Response::HTTP_OK, $this->webhook('payment_intent.succeeded', [
            'id' => $body['paymentIntentId'],
            'status' => 'succeeded',
            'payment_method' => 'pm_card',
            'metadata' => ['flow' => 'initial', 'reservation_id' => (string) $body['reservationId']],
        ]));

        return $body;
    }

    public function testPayUseAndCloseWithOvertime(): void
    {
        $customer = $this->createCustomer();
        $token = $this->tokenFor($customer);
        $locker = $this->createLocker(priceCents: 1200);

        $intent = $this->payFor($token, $locker->getId(), $this->future(1, 10), $this->future(1, 12));
        self::assertSame(2400, $intent['amountCents']);
        self::assertSame('eur', $intent['currency']);
        self::assertSame('requires_payment_method', $intent['status']);
        self::assertSame($intent['paymentIntentId'].'_secret', $intent['clientSecret']);

        $reservation = $this->reservation($intent['reservationId']);
        self::assertSame(ReservationStatus::CONFIRMED, $reservation->getStatus());
        self::assertSame(PaymentStatus::SUCCEEDED, $reservation->getPaymentStatus());
        self::assertSame('cus_1', $reservation->getCustomer()?->getStripeCustomerId());

        self::assertSame('pm_card', $reservation->getPaymentMethodId());

        // The customer opened the locker; the slot ended about 40 minutes ago.
        $reservation->start();
        $reservation->setStartsAt(new \DateTimeImmutable('-160 minutes'));
        $reservation->setEndsAt(new \DateTimeImmutable('-40 minutes'));
        $this->em->flush();

        // A client end time is ignored: the server time is used (#75).
        $close = $this->client->request('POST', '/api/reservations/'.$intent['reservationId'].'/close', [
            'headers' => ['Authorization' => 'Bearer '.$token, 'Content-Type' => 'application/json'],
            'body' => json_encode(['actualEndsAt' => $this->iso(new \DateTimeImmutable('-40 minutes'))], JSON_THROW_ON_ERROR),
        ]);

        self::assertSame(Response::HTTP_OK, $close->getStatusCode());
        $body = $close->toArray();
        self::assertSame(
            ['reservationId', 'status', 'actualEndsAt', 'overtimeMinutes', 'overtimeAmountCents', 'overtimePaymentStatus', 'overtimeOutstanding'],
            self::fields($body),
        );
        self::assertSame('completed', $body['status']);
        self::assertContains($body['overtimeMinutes'], [40, 41]);
        // 35 billable minutes: 3 steps of 15 minutes at 300 cents.
        self::assertSame(900, $body['overtimeAmountCents']);
        self::assertSame('succeeded', $body['overtimePaymentStatus']);
        self::assertFalse($body['overtimeOutstanding']);

        /** @var PaymentRequest $charge */
        [$charge] = $this->gateway->callsTo('chargeOffSession');
        self::assertSame(900, $charge->amountCents);
        self::assertSame('cus_1', $charge->customerId);
        self::assertSame('pm_card', $charge->paymentMethodId);
        self::assertSame('overtime-'.$intent['reservationId'], $charge->idempotencyKey);

        // The locker is free again.
        self::assertSame('available', $this->reservation($intent['reservationId'])->getLocker()?->getStatus()->value);

        // A second close (double tap, network retry) changes nothing and charges nothing.
        $again = $this->authedRequest('POST', '/api/reservations/'.$intent['reservationId'].'/close', $token);
        self::assertSame(Response::HTTP_OK, $again->getStatusCode());
        self::assertSame(900, $again->toArray()['overtimeAmountCents']);
        self::assertCount(1, $this->gateway->callsTo('chargeOffSession'));
    }

    public function testADeclinedOvertimeBlocksNewBookingsUntilItIsPaidInTheApp(): void
    {
        $token = $this->tokenFor($this->createCustomer());
        $locker = $this->createLocker(priceCents: 1200);
        $intent = $this->payFor($token, $locker->getId(), $this->future(1, 10), $this->future(1, 12));

        $reservation = $this->reservation($intent['reservationId']);
        $reservation->start();
        $reservation->setStartsAt(new \DateTimeImmutable('-160 minutes'));
        $reservation->setEndsAt(new \DateTimeImmutable('-40 minutes'));
        $this->em->flush();

        $this->gateway->failing = true;
        $close = $this->authedRequest('POST', '/api/reservations/'.$intent['reservationId'].'/close', $token);
        $this->gateway->failing = false;

        // The close succeeded: 200, the overtime is reported unpaid.
        self::assertSame(Response::HTTP_OK, $close->getStatusCode());
        self::assertSame('failed', $close->toArray()['overtimePaymentStatus']);
        self::assertTrue($close->toArray()['overtimeOutstanding']);

        $blocked = $this->holdSlot($token, $locker->getId(), $this->future(2, 10), $this->future(2, 12));
        self::assertSame(Response::HTTP_PAYMENT_REQUIRED, $blocked->getStatusCode());
        self::assertStringContainsString('overtime-payment', $blocked->toArray(false)['detail']);

        $settle = $this->authedRequest('POST', '/api/reservations/'.$intent['reservationId'].'/overtime-payment', $token);
        self::assertSame(Response::HTTP_OK, $settle->getStatusCode());
        $payment = $settle->toArray();
        self::assertSame(['reservationId', 'amountCents', 'currency', 'clientSecret', 'overtimePaymentStatus'], self::fields($payment));
        self::assertSame(900, $payment['amountCents']);
        self::assertNotNull($payment['clientSecret']);

        // The app confirms the payment, Stripe reports it.
        $overtimePaymentId = $this->reservation($intent['reservationId'])->getOvertimePaymentIntentId();
        self::assertSame(Response::HTTP_OK, $this->webhook('payment_intent.succeeded', [
            'id' => $overtimePaymentId,
            'status' => 'succeeded',
            'metadata' => ['flow' => 'overtime', 'reservation_id' => (string) $intent['reservationId']],
        ]));

        $after = $this->authedRequest('GET', '/api/reservations/'.$intent['reservationId'], $token)->toArray();
        self::assertSame('succeeded', $after['overtimePaymentStatus']);
        self::assertFalse($after['overtimeOutstanding']);
        self::assertSame(Response::HTTP_CREATED, $this->holdSlot($token, $locker->getId(), $this->future(2, 10), $this->future(2, 12))->getStatusCode());
        self::assertSame(Response::HTTP_CONFLICT, $this->authedRequest('POST', '/api/reservations/'.$intent['reservationId'].'/overtime-payment', $token)->getStatusCode());
    }

    public function testCancellingAPaidReservationRefundsIt(): void
    {
        $token = $this->tokenFor($this->createCustomer());
        $locker = $this->createLocker();
        $intent = $this->payFor($token, $locker->getId(), $this->future(2, 10), $this->future(2, 12));

        $response = $this->authedRequest('POST', '/api/reservations/'.$intent['reservationId'].'/cancel', $token);

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertSame('succeeded', $response->toArray()['refundStatus']);
        self::assertSame(2400, $response->toArray()['refundAmountCents']);
        self::assertSame([$intent['paymentIntentId']], $this->gateway->callsTo('refund'));
        self::assertSame(RefundStatus::SUCCEEDED, $this->reservation($intent['reservationId'])->getRefundStatus());
        self::assertSame('available', $this->em->find($locker::class, $locker->getId())->getStatus()->value);
    }

    public function testAReusedIntentAnswers200WithTheSameClientSecret(): void
    {
        $token = $this->tokenFor($this->createCustomer());
        $locker = $this->createLocker();
        $payload = ['locker' => '/api/lockers/'.$locker->getId(), 'startsAt' => $this->iso($this->future(3, 10)), 'endsAt' => $this->iso($this->future(3, 12))];

        $first = $this->authedRequest('POST', '/api/payments/intents', $token, $payload);
        $second = $this->authedRequest('POST', '/api/payments/intents', $token, $payload);

        self::assertSame(Response::HTTP_CREATED, $first->getStatusCode());
        self::assertSame(Response::HTTP_OK, $second->getStatusCode());
        self::assertTrue($second->toArray()['idempotentReuse']);
        self::assertSame($first->toArray()['clientSecret'], $second->toArray()['clientSecret']);
        self::assertCount(1, $this->gateway->callsTo('createPayment'));
    }
}
