<?php

namespace App\Tests\Unit\Payment\Infrastructure;

use App\Payment\Domain\Enum\PaymentStatus;
use App\Payment\Domain\Enum\RefundStatus;
use App\Payment\Domain\Exception\PaymentGatewayFailure;
use App\Payment\Domain\Port\PaymentRequest;
use App\Payment\Infrastructure\Stripe\StripeClientProvider;
use App\Payment\Infrastructure\Stripe\StripePaymentGateway;
use App\Tests\Double\Payment\FakeStripeHttpClient;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Stripe\ApiRequestor;

/**
 * The adapter on the Stripe SDK (#83), with the SDK's HTTP layer replaced by
 * canned responses: payloads, idempotency keys, pinned API version, and the
 * mapping of Stripe errors.
 */
#[CoversClass(StripePaymentGateway::class)]
#[CoversClass(StripeClientProvider::class)]
final class StripePaymentGatewayTest extends TestCase
{
    private FakeStripeHttpClient $http;

    protected function tearDown(): void
    {
        ApiRequestor::setHttpClient(null);
    }

    /**
     * @param list<array{int, array<string, mixed>}> $responses status and JSON body of each response
     */
    private function gateway(array $responses): StripePaymentGateway
    {
        $this->http = new FakeStripeHttpClient($responses);

        return new StripePaymentGateway(new StripeClientProvider('sk_test_123', $this->http));
    }

    /**
     * @return array<mixed>
     */
    private function params(int $index = 0): array
    {
        return $this->http->requests[$index]['params'];
    }

    public function testCreatePaymentSendsTheInitialPaymentPayload(): void
    {
        $intent = $this->gateway([[200, ['id' => 'pi_1', 'object' => 'payment_intent', 'status' => 'requires_payment_method', 'client_secret' => 'pi_1_secret']]])
            ->createPayment(new PaymentRequest(2400, 'eur', 'cus_1', ['reservation_id' => '5', 'flow' => 'initial'], 'pi-resv-5', savePaymentMethod: true));

        self::assertSame('pi_1', $intent->id);
        self::assertSame(PaymentStatus::REQUIRES_PAYMENT_METHOD, $intent->status);
        self::assertSame('pi_1_secret', $intent->clientSecret);

        self::assertSame('POST', $this->http->requests[0]['method']);
        self::assertSame('https://api.stripe.com/v1/payment_intents', $this->http->requests[0]['url']);
        $params = $this->params();
        self::assertSame(2400, $params['amount']);
        self::assertSame('eur', $params['currency']);
        self::assertSame('cus_1', $params['customer']);
        // An explicit list of immediate methods, no automatic_payment_methods (#83).
        self::assertSame(['card'], $params['payment_method_types']);
        self::assertArrayNotHasKey('automatic_payment_methods', $params);
        self::assertSame('off_session', $params['setup_future_usage']);
        self::assertSame(['reservation_id' => '5', 'flow' => 'initial'], $params['metadata']);
        self::assertSame('pi-resv-5', $this->http->header('Idempotency-Key'));
        self::assertSame(StripeClientProvider::API_VERSION, $this->http->header('Stripe-Version'));
        self::assertSame('Bearer sk_test_123', $this->http->header('Authorization'));
    }

    public function testThePaymentMethodIsSavedOnlyWithTheCustomersConsent(): void
    {
        $this->gateway([[200, ['id' => 'pi_1', 'object' => 'payment_intent', 'status' => 'requires_payment_method']]])
            ->createPayment(new PaymentRequest(2400, 'eur', 'cus_1'));

        self::assertArrayNotHasKey('setup_future_usage', $this->params());
    }

    public function testCancellingAPaymentCarriesAnIdempotencyKey(): void
    {
        $this->gateway([[200, ['id' => 'pi_1', 'object' => 'payment_intent', 'status' => 'canceled']]])->cancelPayment('pi_1');

        self::assertSame('cancel-pi_1', $this->http->header('Idempotency-Key'));
    }

    public function testChargeOffSessionConfirmsImmediately(): void
    {
        $intent = $this->gateway([[200, ['id' => 'pi_2', 'object' => 'payment_intent']]])
            ->chargeOffSession(new PaymentRequest(900, 'eur', 'cus_1', ['flow' => 'overtime']));

        $params = $this->params();
        // Booleans are sent as strings by the SDK.
        self::assertSame('true', $params['confirm']);
        self::assertSame('true', $params['off_session']);
        self::assertSame(['card'], $params['payment_method_types']);
        // Status missing from the response: assumed processing.
        self::assertSame(PaymentStatus::PROCESSING, $intent->status);
    }

    public function testChargeOffSessionUsesTheGivenPaymentMethodAndIdempotencyKey(): void
    {
        $intent = $this->gateway([[200, ['id' => 'pi_2', 'object' => 'payment_intent', 'status' => 'succeeded', 'payment_method' => 'pm_1']]])
            ->chargeOffSession(new PaymentRequest(900, 'eur', 'cus_1', ['flow' => 'overtime'], 'overtime-5', 'pm_1'));

        self::assertSame('pm_1', $this->params()['payment_method']);
        self::assertSame('overtime-5', $this->http->header('Idempotency-Key'));
        self::assertSame(PaymentStatus::SUCCEEDED, $intent->status);
        self::assertSame('pm_1', $intent->paymentMethodId);
    }

    public function testADeclinedOffSessionChargeIsAFailedPayment(): void
    {
        $intent = $this->gateway([[402, ['error' => [
            'type' => 'card_error',
            'code' => 'card_declined',
            'message' => 'Your card was declined.',
            'payment_intent' => ['id' => 'pi_declined', 'object' => 'payment_intent', 'status' => 'requires_payment_method'],
        ]]]])->chargeOffSession(new PaymentRequest(900, 'eur', 'cus_1'));

        self::assertSame('pi_declined', $intent->id);
        self::assertSame(PaymentStatus::FAILED, $intent->status);
    }

    public function testAnOffSessionChargeThatNeedsAuthenticationRequiresAction(): void
    {
        $intent = $this->gateway([[402, ['error' => [
            'type' => 'card_error',
            'code' => 'authentication_required',
            'message' => 'This payment requires authentication.',
            'payment_intent' => ['id' => 'pi_3ds', 'object' => 'payment_intent', 'status' => 'requires_action', 'client_secret' => 'pi_3ds_secret', 'payment_method' => ['id' => 'pm_1', 'object' => 'payment_method']],
        ]]]])->chargeOffSession(new PaymentRequest(900, 'eur', 'cus_1'));

        self::assertSame('pi_3ds', $intent->id);
        self::assertSame(PaymentStatus::REQUIRES_ACTION, $intent->status);
        self::assertSame('pi_3ds_secret', $intent->clientSecret);
        self::assertSame('pm_1', $intent->paymentMethodId);
    }

    public function testCancelPaymentCallsTheCancelEndpoint(): void
    {
        $intent = $this->gateway([[200, ['id' => 'pi_1', 'object' => 'payment_intent', 'status' => 'canceled']]])->cancelPayment('pi_1');

        self::assertSame('POST', $this->http->requests[0]['method']);
        self::assertSame('https://api.stripe.com/v1/payment_intents/pi_1/cancel', $this->http->requests[0]['url']);
        self::assertSame(PaymentStatus::CANCELED, $intent->status);
    }

    public function testASucceededPaymentCannotBeCancelled(): void
    {
        try {
            $this->gateway([[400, ['error' => ['type' => 'invalid_request_error', 'code' => 'payment_intent_unexpected_state', 'message' => 'You cannot cancel this PaymentIntent because it has a status of succeeded.']]]])
                ->cancelPayment('pi_1');
            self::fail('A rejected request must fail.');
        } catch (PaymentGatewayFailure $e) {
            self::assertFalse($e->providerUnavailable);
            self::assertSame('payment_intent_unexpected_state', $e->providerCode);
        }
    }

    public function testRefundsCarryTheirIdempotencyKeyAndAmount(): void
    {
        $refund = $this->gateway([[200, ['id' => 're_1', 'object' => 'refund', 'status' => 'pending', 'amount' => 2400]]])->refund('pi_1', 'refund-5');

        self::assertSame('https://api.stripe.com/v1/refunds', $this->http->requests[0]['url']);
        self::assertSame(['payment_intent' => 'pi_1'], $this->params());
        self::assertSame('refund-5', $this->http->header('Idempotency-Key'));
        self::assertSame('re_1', $refund->id);
        self::assertSame(RefundStatus::PENDING, $refund->status);
        self::assertSame(2400, $refund->amountCents);
    }

    public function testUnknownStatusesAreMappedToUnknown(): void
    {
        $intent = $this->gateway([[200, ['id' => 'pi_3', 'object' => 'payment_intent', 'status' => 'something_new']]])->retrievePayment('pi_3');

        self::assertSame('GET', $this->http->requests[0]['method']);
        self::assertStringStartsWith('https://api.stripe.com/v1/payment_intents/pi_3', $this->http->requests[0]['url']);
        self::assertSame(PaymentStatus::UNKNOWN, $intent->status);
        self::assertNull($intent->clientSecret);
    }

    public function testCustomerCreationCarriesItsIdempotencyKey(): void
    {
        $id = $this->gateway([[200, ['id' => 'cus_9', 'object' => 'customer']]])->createCustomer('a@b.c', 'Ada Lovelace', 'customer-1-abc');

        self::assertSame('cus_9', $id);
        self::assertSame(['email' => 'a@b.c', 'name' => 'Ada Lovelace'], $this->params());
        self::assertSame('customer-1-abc', $this->http->header('Idempotency-Key'));
    }

    public function testUpdateCustomerSendsTheEmailNameAndPhone(): void
    {
        $this->gateway([[200, ['id' => 'cus_9', 'object' => 'customer']]])->updateCustomer('cus_9', 'new@b.c', 'Ada King', '+33612345678');

        self::assertSame('POST', $this->http->requests[0]['method']);
        self::assertSame('https://api.stripe.com/v1/customers/cus_9', $this->http->requests[0]['url']);
        self::assertSame(['email' => 'new@b.c', 'name' => 'Ada King', 'phone' => '+33612345678'], $this->params());
    }

    public function testARejectedRequestIsNotAnUnavailableProvider(): void
    {
        try {
            $this->gateway([[400, ['error' => ['type' => 'invalid_request_error', 'code' => 'amount_too_small', 'message' => 'Amount must be at least €0.50 eur']]]])
                ->createPayment(new PaymentRequest(10, 'eur', 'cus_1'));
            self::fail('A rejected request must fail.');
        } catch (PaymentGatewayFailure $e) {
            self::assertFalse($e->providerUnavailable);
            self::assertSame('amount_too_small', $e->providerCode);
            self::assertStringContainsString('Amount must be at least', $e->getMessage());
        }
    }

    public function testAnErrorOnStripesSideIsAnUnavailableProvider(): void
    {
        try {
            $this->gateway([[500, ['error' => ['type' => 'api_error', 'message' => 'Something went wrong on our end.']]]])
                ->createPayment(new PaymentRequest(2400, 'eur', 'cus_1'));
            self::fail('A provider error must fail.');
        } catch (PaymentGatewayFailure $e) {
            self::assertTrue($e->providerUnavailable);
        }
    }

    public function testARefusedApiKeyIsAnUnavailableProvider(): void
    {
        try {
            $this->gateway([[401, ['error' => ['type' => 'invalid_request_error', 'message' => 'Invalid API Key provided']]]])->deleteCustomer('cus_1');
            self::fail('A refused key must fail.');
        } catch (PaymentGatewayFailure $e) {
            self::assertTrue($e->providerUnavailable);
            self::assertStringContainsString('Invalid API Key', $e->getMessage());
        }
    }

    public function testWithoutSecretKeyTheProviderIsUnavailable(): void
    {
        $gateway = new StripePaymentGateway(new StripeClientProvider('', new FakeStripeHttpClient()));

        try {
            $gateway->retrievePayment('pi_1');
            self::fail('A missing key must fail.');
        } catch (PaymentGatewayFailure $e) {
            self::assertTrue($e->providerUnavailable);
        }
    }

    public function testACustomerWithoutIdIsAFailure(): void
    {
        $this->expectException(PaymentGatewayFailure::class);

        $this->gateway([[200, ['object' => 'customer']]])->createCustomer('a@b.c', 'Ada');
    }

    public function testDeleteCustomerCallsTheCustomerEndpoint(): void
    {
        $this->gateway([[200, ['id' => 'cus_1', 'object' => 'customer', 'deleted' => true]]])->deleteCustomer('cus_1');

        self::assertSame('DELETE', $this->http->requests[0]['method']);
        self::assertSame('https://api.stripe.com/v1/customers/cus_1', $this->http->requests[0]['url']);
    }

    public function testDeletingAMissingCustomerIsASuccess(): void
    {
        $this->gateway([[404, ['error' => ['type' => 'invalid_request_error', 'code' => 'resource_missing', 'message' => 'No such customer']]]])->deleteCustomer('cus_gone');

        self::assertCount(1, $this->http->requests);
    }

    public function testThePinnedApiVersionIsTheOneOfTheSdk(): void
    {
        // Fails when stripe/stripe-php is upgraded to another API version: review
        // the payloads and the webhook endpoint version, then move the pin.
        self::assertSame(\Stripe\Util\ApiVersion::CURRENT, StripeClientProvider::API_VERSION);
    }
}
