<?php

namespace App\Payment\Infrastructure\Stripe;

use App\Payment\Domain\Enum\PaymentStatus;
use App\Payment\Domain\Enum\RefundStatus;
use App\Payment\Domain\Exception\PaymentGatewayFailure;
use App\Payment\Domain\Port\PaymentGatewayInterface;
use App\Payment\Domain\Port\PaymentIntent;
use App\Payment\Domain\Port\PaymentRequest;
use App\Payment\Domain\Port\Refund;

/**
 * Stripe implementation of the payment port. Builds the Stripe payloads and
 * turns every client error into PaymentGatewayFailure.
 */
final class StripePaymentGateway implements PaymentGatewayInterface
{
    public function __construct(
        private readonly StripeClient $stripeClient,
    ) {
    }

    public function createCustomer(string $email, string $name): string
    {
        $customer = $this->call(fn (): array => $this->stripeClient->createCustomer($email, $name));

        $id = $customer['id'] ?? null;
        if (!is_string($id) || $id === '') {
            throw new PaymentGatewayFailure('Unable to create Stripe customer.');
        }

        return $id;
    }

    public function deleteCustomer(string $customerId): void
    {
        try {
            $this->stripeClient->deleteCustomer($customerId);
        } catch (StripeApiError $e) {
            // Already deleted (or never existed): nothing left to erase.
            if ($e->stripeCode === 'resource_missing') {
                return;
            }

            throw new PaymentGatewayFailure($e->getMessage(), 0, $e);
        } catch (\Throwable $e) {
            throw new PaymentGatewayFailure($e->getMessage(), 0, $e);
        }
    }

    public function createPayment(PaymentRequest $request): PaymentIntent
    {
        $payload = [
            'amount' => $request->amountCents,
            'currency' => $request->currency,
            'customer' => $request->customerId,
            'automatic_payment_methods[enabled]' => 'true',
            'setup_future_usage' => 'off_session',
        ] + $this->metadata($request);

        $intent = $this->call(fn (): array => $this->stripeClient->createPaymentIntent($payload, $request->idempotencyKey));

        return $this->toPaymentIntent($intent, PaymentStatus::REQUIRES_PAYMENT_METHOD);
    }

    public function retrievePayment(string $paymentId): PaymentIntent
    {
        $intent = $this->call(fn (): array => $this->stripeClient->retrievePaymentIntent($paymentId));

        return $this->toPaymentIntent($intent, PaymentStatus::UNKNOWN);
    }

    public function chargeOffSession(PaymentRequest $request): PaymentIntent
    {
        $payload = [
            'amount' => $request->amountCents,
            'currency' => $request->currency,
            'customer' => $request->customerId,
            'confirm' => 'true',
            'off_session' => 'true',
        ] + $this->metadata($request);
        if ($request->paymentMethodId !== null && $request->paymentMethodId !== '') {
            $payload['payment_method'] = $request->paymentMethodId;
        }

        try {
            $intent = $this->stripeClient->createPaymentIntent($payload, $request->idempotencyKey);
        } catch (StripeApiError $e) {
            // A declined card or a required authentication is an outcome of the
            // charge, reported with the payment intent Stripe created.
            if ($e->paymentIntent !== null) {
                $declined = $this->toPaymentIntent($e->paymentIntent, PaymentStatus::FAILED);

                return new PaymentIntent(
                    $declined->id,
                    $declined->status === PaymentStatus::REQUIRES_ACTION ? PaymentStatus::REQUIRES_ACTION : PaymentStatus::FAILED,
                    $declined->clientSecret,
                    $declined->paymentMethodId,
                );
            }

            throw new PaymentGatewayFailure($e->getMessage(), 0, $e);
        } catch (\Throwable $e) {
            throw new PaymentGatewayFailure($e->getMessage(), 0, $e);
        }

        return $this->toPaymentIntent($intent, PaymentStatus::PROCESSING);
    }

    public function cancelPayment(string $paymentId): PaymentIntent
    {
        $intent = $this->call(fn (): array => $this->stripeClient->cancelPaymentIntent($paymentId));

        return $this->toPaymentIntent($intent, PaymentStatus::CANCELED);
    }

    public function refund(string $paymentId, ?string $idempotencyKey = null): Refund
    {
        $refund = $this->call(fn (): array => $this->stripeClient->createRefund($paymentId, null, $idempotencyKey));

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
     * @return array<string, string>
     */
    private function metadata(PaymentRequest $request): array
    {
        $metadata = [];
        foreach ($request->metadata as $key => $value) {
            $metadata[sprintf('metadata[%s]', $key)] = $value;
        }

        return $metadata;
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
     * @param callable(): array<mixed> $request
     *
     * @return array<mixed>
     */
    private function call(callable $request): array
    {
        try {
            return $request();
        } catch (\Throwable $e) {
            throw new PaymentGatewayFailure($e->getMessage(), 0, $e);
        }
    }
}
