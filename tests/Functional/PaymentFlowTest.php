<?php

namespace App\Tests\Functional;

use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Enum\ReservationStatus;
use App\Payment\Domain\Enum\PaymentStatus;
use App\Payment\Domain\Enum\RefundStatus;
use App\Payment\Domain\Port\PaymentGatewayInterface;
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
        $this->gateway = new InMemoryPaymentGateway();
        static::getContainer()->set(PaymentGatewayInterface::class, $this->gateway);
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

        // 40 minutes late: 3 steps of 15 minutes at 300 cents.
        $close = $this->client->request('POST', '/api/reservations/'.$intent['reservationId'].'/close', [
            'headers' => ['Authorization' => 'Bearer '.$token, 'Content-Type' => 'application/json'],
            'body' => json_encode(['actualEndsAt' => $this->iso($this->future(1, 12)->modify('+40 minutes'))], JSON_THROW_ON_ERROR),
        ]);

        self::assertSame(Response::HTTP_OK, $close->getStatusCode());
        $body = $close->toArray();
        self::assertSame('completed', $body['status']);
        self::assertSame(40, $body['overtimeMinutes']);
        self::assertSame(900, $body['overtimeAmountCents']);
        self::assertSame('succeeded', $body['overtimePaymentStatus']);
        self::assertNotNull($body['overtimePaymentIntentId']);

        /** @var PaymentRequest $charge */
        [$charge] = $this->gateway->callsTo('chargeOffSession');
        self::assertSame(900, $charge->amountCents);
        self::assertSame('cus_1', $charge->customerId);
    }

    public function testCancellingAPaidReservationRefundsIt(): void
    {
        $token = $this->tokenFor($this->createCustomer());
        $locker = $this->createLocker();
        $intent = $this->payFor($token, $locker->getId(), $this->future(2, 10), $this->future(2, 12));

        $response = $this->authedRequest('PATCH', '/api/reservations/'.$intent['reservationId'], $token, ['status' => 'cancelled'], 'application/merge-patch+json');

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertSame('succeeded', $response->toArray()['refundStatus']);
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
