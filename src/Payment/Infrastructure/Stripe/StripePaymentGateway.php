<?php

namespace App\Payment\Infrastructure\Stripe;

use App\Payment\Domain\Enum\PaymentStatus;
use App\Payment\Domain\Enum\RefundStatus;
use App\Payment\Domain\Exception\PaymentGatewayFailure;
use App\Payment\Domain\Port\PaymentGatewayInterface;
use App\Payment\Domain\Port\PaymentIntent;
use App\Payment\Domain\Port\PaymentRequest;
use App\Payment\Domain\Port\Refund;
use Stripe\Exception\ApiConnectionException;
use Stripe\Exception\ApiErrorException;
use Stripe\Exception\AuthenticationException;
use Stripe\Exception\CardException;
use Stripe\Exception\ExceptionInterface;
use Stripe\Exception\PermissionException;
use Stripe\Exception\RateLimitException;
use Stripe\StripeObject;

/**
 * Stripe implementation of the payment port, on the official SDK
 * (stripe/stripe-php, #83). Builds the Stripe payloads and turns every SDK
 * error into PaymentGatewayFailure, telling an unavailable provider apart
 * from a rejected request.
 *
 * Idempotency keys: the caller's for the creations (customer, payment,
 * off-session charge, refund), "cancel-{payment}" for a cancellation. The
 * SDK's HTTP client adds a key of its own to any other POST it retries.
 */
final class StripePaymentGateway implements PaymentGatewayInterface
{
    // Only cards (Apple Pay and Google Pay are cards): a delayed method (SEPA
    // debit, bank transfer…) would leave the slot unpaid for days (#83).
    private const PAYMENT_METHOD_TYPES = ['card'];

    public function __construct(
        private readonly StripeClientProvider $stripe,
    ) {
    }

    public function createCustomer(string $email, string $name, ?string $idempotencyKey = null): string
    {
        $customer = $this->call(fn (): StripeObject => $this->stripe->client()->customers->create(
            ['email' => $email, 'name' => $name],
            self::options($idempotencyKey),
        ));

        $id = $customer['id'] ?? null;
        if (!is_string($id) || $id === '') {
            throw new PaymentGatewayFailure('Unable to create Stripe customer.');
        }

        return $id;
    }

    public function updateCustomer(string $customerId, string $email, string $name, string $phone): void
    {
        $this->call(fn (): StripeObject => $this->stripe->client()->customers->update($customerId, ['email' => $email, 'name' => $name, 'phone' => $phone]));
    }

    public function deleteCustomer(string $customerId): void
    {
        try {
            $this->call(fn (): StripeObject => $this->stripe->client()->customers->delete($customerId));
        } catch (PaymentGatewayFailure $e) {
            // Already deleted (or never existed): nothing left to erase.
            if ($e->providerCode === 'resource_missing') {
                return;
            }

            throw $e;
        }
    }

    public function createPayment(PaymentRequest $request): PaymentIntent
    {
        $payload = [
            'amount' => $request->amountCents,
            'currency' => $request->currency,
            'customer' => $request->customerId,
            'payment_method_types' => self::PAYMENT_METHOD_TYPES,
            'metadata' => $request->metadata,
        ];
        if ($request->savePaymentMethod) {
            $payload['setup_future_usage'] = 'off_session';
        }

        $intent = $this->call(fn (): StripeObject => $this->stripe->client()->paymentIntents->create($payload, self::options($request->idempotencyKey)));

        return $this->toPaymentIntent($intent->toArray(), PaymentStatus::REQUIRES_PAYMENT_METHOD);
    }

    public function retrievePayment(string $paymentId): PaymentIntent
    {
        $intent = $this->call(fn (): StripeObject => $this->stripe->client()->paymentIntents->retrieve($paymentId));

        return $this->toPaymentIntent($intent->toArray(), PaymentStatus::UNKNOWN);
    }

    public function chargeOffSession(PaymentRequest $request): PaymentIntent
    {
        $payload = [
            'amount' => $request->amountCents,
            'currency' => $request->currency,
            'customer' => $request->customerId,
            'payment_method_types' => self::PAYMENT_METHOD_TYPES,
            'confirm' => true,
            'off_session' => true,
            'metadata' => $request->metadata,
        ];
        if ($request->paymentMethodId !== null && $request->paymentMethodId !== '') {
            $payload['payment_method'] = $request->paymentMethodId;
        }

        try {
            $intent = $this->stripe->client()->paymentIntents->create($payload, self::options($request->idempotencyKey));
        } catch (CardException $e) {
            // A declined card or a required authentication is an outcome of the
            // charge, reported with the payment intent Stripe created.
            $declined = $e->getError()?->payment_intent;
            if ($declined instanceof StripeObject) {
                $payment = $this->toPaymentIntent($declined->toArray(), PaymentStatus::FAILED);

                return new PaymentIntent(
                    $payment->id,
                    $payment->status === PaymentStatus::REQUIRES_ACTION ? PaymentStatus::REQUIRES_ACTION : PaymentStatus::FAILED,
                    $payment->clientSecret,
                    $payment->paymentMethodId,
                );
            }

            throw self::failure($e);
        } catch (ExceptionInterface $e) {
            throw self::failure($e);
        }

        return $this->toPaymentIntent($intent->toArray(), PaymentStatus::PROCESSING);
    }

    public function cancelPayment(string $paymentId): PaymentIntent
    {
        $intent = $this->call(fn (): StripeObject => $this->stripe->client()->paymentIntents->cancel($paymentId, null, self::options('cancel-'.$paymentId)));

        return $this->toPaymentIntent($intent->toArray(), PaymentStatus::CANCELED);
    }

    public function refund(string $paymentId, ?string $idempotencyKey = null, ?int $amountCents = null): Refund
    {
        $params = ['payment_intent' => $paymentId];
        if ($amountCents !== null) {
            $params['amount'] = $amountCents;
        }

        $refund = $this->call(fn (): StripeObject => $this->stripe->client()->refunds->create(
            $params,
            self::options($idempotencyKey),
        ));

        $id = $refund['id'] ?? null;
        $status = $refund['status'] ?? null;
        $amount = $refund['amount'] ?? null;

        return new Refund(
            is_string($id) ? $id : null,
            is_string($status) ? RefundStatus::fromProvider($status) : RefundStatus::PENDING,
            is_int($amount) ? $amount : 0,
        );
    }

    /**
     * @return array{idempotency_key?: string}
     */
    private static function options(?string $idempotencyKey): array
    {
        return $idempotencyKey !== null && $idempotencyKey !== '' ? ['idempotency_key' => $idempotencyKey] : [];
    }

    /**
     * @param array<mixed> $intent
     */
    private function toPaymentIntent(array $intent, PaymentStatus $defaultStatus): PaymentIntent
    {
        $id = $intent['id'] ?? null;
        $status = $intent['status'] ?? null;
        $clientSecret = $intent['client_secret'] ?? null;
        $paymentMethod = $intent['payment_method'] ?? null;
        if (is_array($paymentMethod)) {
            $paymentMethod = $paymentMethod['id'] ?? null;
        }

        return new PaymentIntent(
            is_string($id) ? $id : null,
            is_string($status) ? PaymentStatus::fromProvider($status) : $defaultStatus,
            is_string($clientSecret) ? $clientSecret : null,
            is_string($paymentMethod) && $paymentMethod !== '' ? $paymentMethod : null,
        );
    }

    /**
     * @param callable(): StripeObject $request
     */
    private function call(callable $request): StripeObject
    {
        try {
            return $request();
        } catch (ExceptionInterface $e) {
            throw self::failure($e);
        }
    }

    /**
     * Unavailable: network error, rate limit, error on Stripe's side, or a
     * key Stripe refuses (configuration). Otherwise the request was rejected.
     */
    private static function failure(ExceptionInterface $e): PaymentGatewayFailure
    {
        $unavailable = $e instanceof ApiConnectionException
            || $e instanceof RateLimitException
            || $e instanceof AuthenticationException
            || $e instanceof PermissionException
            || ($e instanceof ApiErrorException && ($e->getHttpStatus() === null || $e->getHttpStatus() >= 500));
        $code = $e instanceof ApiErrorException ? $e->getStripeCode() : null;

        return new PaymentGatewayFailure(
            $e->getMessage(),
            providerUnavailable: $unavailable,
            previous: $e,
            providerCode: is_string($code) ? $code : null,
        );
    }
}
