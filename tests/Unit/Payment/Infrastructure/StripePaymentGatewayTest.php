<?php

namespace App\Tests\Unit\Payment\Infrastructure;

use App\Payment\Domain\Enum\PaymentStatus;
use App\Payment\Domain\Enum\RefundStatus;
use App\Payment\Domain\Exception\PaymentGatewayFailure;
use App\Payment\Domain\Port\PaymentRequest;
use App\Payment\Infrastructure\Stripe\StripeClient;
use App\Payment\Infrastructure\Stripe\StripePaymentGateway;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

#[CoversClass(StripePaymentGateway::class)]
final class StripePaymentGatewayTest extends TestCase
{
    /** @var list<array{method: string, url: string, options: array<string, mixed>}> */
    private array $requests = [];

    /**
     * @param list<array{int, array<string, mixed>}> $responses status and JSON body of each response
     */
    private function gateway(array $responses): StripePaymentGateway
    {
        $client = new MockHttpClient(function (string $method, string $url, array $options) use (&$responses): MockResponse {
            $this->requests[] = ['method' => $method, 'url' => $url, 'options' => $options];
            [$status, $body] = array_shift($responses) ?? [500, []];

            return new MockResponse(json_encode($body, JSON_THROW_ON_ERROR), ['http_code' => $status]);
        });

        return new StripePaymentGateway(new StripeClient($client, 'sk_test', 'whsec_test'));
    }

    private function body(int $index = 0): string
    {
        return (string) $this->requests[$index]['options']['body'];
    }

    public function testCreatePaymentSendsTheInitialPaymentPayload(): void
    {
        $intent = $this->gateway([[200, ['id' => 'pi_1', 'status' => 'requires_payment_method', 'client_secret' => 'pi_1_secret']]])
            ->createPayment(new PaymentRequest(2400, 'eur', 'cus_1', ['reservation_id' => '5', 'flow' => 'initial'], 'pi-resv-5'));

        self::assertSame('pi_1', $intent->id);
        self::assertSame(PaymentStatus::REQUIRES_PAYMENT_METHOD, $intent->status);
        self::assertSame('pi_1_secret', $intent->clientSecret);

        parse_str($this->body(), $payload);
        self::assertSame([
            'amount' => '2400',
            'currency' => 'eur',
            'customer' => 'cus_1',
            'automatic_payment_methods' => ['enabled' => 'true'],
            'setup_future_usage' => 'off_session',
            'metadata' => ['reservation_id' => '5', 'flow' => 'initial'],
        ], $payload);
        self::assertContains('Idempotency-Key: pi-resv-5', $this->requests[0]['options']['headers']);
    }

    public function testChargeOffSessionConfirmsImmediately(): void
    {
        $intent = $this->gateway([[200, ['id' => 'pi_2']]])
            ->chargeOffSession(new PaymentRequest(900, 'eur', 'cus_1', ['flow' => 'overtime']));

        parse_str($this->body(), $payload);
        self::assertSame('true', $payload['confirm']);
        self::assertSame('true', $payload['off_session']);
        // Status missing from the response: assumed processing.
        self::assertSame(PaymentStatus::PROCESSING, $intent->status);
    }

    public function testChargeOffSessionUsesTheGivenPaymentMethodAndIdempotencyKey(): void
    {
        $intent = $this->gateway([[200, ['id' => 'pi_2', 'status' => 'succeeded', 'payment_method' => 'pm_1']]])
            ->chargeOffSession(new PaymentRequest(900, 'eur', 'cus_1', ['flow' => 'overtime'], 'overtime-5', 'pm_1'));

        parse_str($this->body(), $payload);
        self::assertSame('pm_1', $payload['payment_method']);
        self::assertContains('Idempotency-Key: overtime-5', $this->requests[0]['options']['headers']);
        self::assertSame(PaymentStatus::SUCCEEDED, $intent->status);
        self::assertSame('pm_1', $intent->paymentMethodId);
    }

    public function testADeclinedOffSessionChargeIsAFailedPayment(): void
    {
        $intent = $this->gateway([[402, ['error' => [
            'code' => 'card_declined',
            'message' => 'Your card was declined.',
            'payment_intent' => ['id' => 'pi_declined', 'status' => 'requires_payment_method'],
        ]]]])->chargeOffSession(new PaymentRequest(900, 'eur', 'cus_1'));

        self::assertSame('pi_declined', $intent->id);
        self::assertSame(PaymentStatus::FAILED, $intent->status);
    }

    public function testAnOffSessionChargeThatNeedsAuthenticationRequiresAction(): void
    {
        $intent = $this->gateway([[402, ['error' => [
            'code' => 'authentication_required',
            'message' => 'This payment requires authentication.',
            'payment_intent' => ['id' => 'pi_3ds', 'status' => 'requires_action', 'client_secret' => 'pi_3ds_secret', 'payment_method' => ['id' => 'pm_1']],
        ]]]])->chargeOffSession(new PaymentRequest(900, 'eur', 'cus_1'));

        self::assertSame('pi_3ds', $intent->id);
        self::assertSame(PaymentStatus::REQUIRES_ACTION, $intent->status);
        self::assertSame('pi_3ds_secret', $intent->clientSecret);
        self::assertSame('pm_1', $intent->paymentMethodId);
    }

    public function testCancelPaymentCallsTheCancelEndpoint(): void
    {
        $intent = $this->gateway([[200, ['id' => 'pi_1', 'status' => 'canceled']]])->cancelPayment('pi_1');

        self::assertSame('POST', $this->requests[0]['method']);
        self::assertSame('https://api.stripe.com/v1/payment_intents/pi_1/cancel', $this->requests[0]['url']);
        self::assertSame(PaymentStatus::CANCELED, $intent->status);
    }

    public function testASucceededPaymentCannotBeCancelled(): void
    {
        $this->expectException(PaymentGatewayFailure::class);

        $this->gateway([[400, ['error' => ['code' => 'payment_intent_unexpected_state', 'message' => 'You cannot cancel this PaymentIntent because it has a status of succeeded.']]]])
            ->cancelPayment('pi_1');
    }

    public function testRefundsCarryTheirIdempotencyKeyAndAmount(): void
    {
        $refund = $this->gateway([[200, ['id' => 're_1', 'status' => 'pending', 'amount' => 2400]]])->refund('pi_1', 'refund-5');

        self::assertContains('Idempotency-Key: refund-5', $this->requests[0]['options']['headers']);
        self::assertSame(RefundStatus::PENDING, $refund->status);
        self::assertSame(2400, $refund->amountCents);
    }

    public function testUnknownStatusesAreMappedToUnknown(): void
    {
        $intent = $this->gateway([[200, ['id' => 'pi_3', 'status' => 'something_new']]])->retrievePayment('pi_3');

        self::assertSame(PaymentStatus::UNKNOWN, $intent->status);
        self::assertNull($intent->clientSecret);
    }

    public function testRefundAndCustomerCreation(): void
    {
        $gateway = $this->gateway([[200, ['id' => 're_1', 'status' => 'succeeded']], [200, ['id' => 'cus_9']]]);

        $refund = $gateway->refund('pi_1');
        self::assertSame('re_1', $refund->id);
        self::assertSame(RefundStatus::SUCCEEDED, $refund->status);
        self::assertSame('cus_9', $gateway->createCustomer('a@b.c', 'Ada Lovelace'));
    }

    public function testProviderErrorsBecomeGatewayFailures(): void
    {
        $this->expectException(PaymentGatewayFailure::class);
        $this->expectExceptionMessage('Your card was declined.');

        $this->gateway([[402, ['error' => ['message' => 'Your card was declined.']]]])
            ->chargeOffSession(new PaymentRequest(900, 'eur', 'cus_1'));
    }

    public function testACustomerWithoutIdIsAFailure(): void
    {
        $this->expectException(PaymentGatewayFailure::class);

        $this->gateway([[200, []]])->createCustomer('a@b.c', 'Ada');
    }

    public function testDeleteCustomerCallsTheCustomerEndpoint(): void
    {
        $this->gateway([[200, ['id' => 'cus_1', 'deleted' => true]]])->deleteCustomer('cus_1');

        self::assertSame('DELETE', $this->requests[0]['method']);
        self::assertSame('https://api.stripe.com/v1/customers/cus_1', $this->requests[0]['url']);
    }

    public function testDeletingAMissingCustomerIsASuccess(): void
    {
        $this->gateway([[404, ['error' => ['code' => 'resource_missing', 'message' => 'No such customer']]]])->deleteCustomer('cus_gone');

        self::assertCount(1, $this->requests);
    }

    public function testDeleteCustomerFailureIsAGatewayFailure(): void
    {
        $this->expectException(PaymentGatewayFailure::class);
        $this->expectExceptionMessage('Invalid API Key');

        $this->gateway([[401, ['error' => ['message' => 'Invalid API Key']]]])->deleteCustomer('cus_1');
    }
}
