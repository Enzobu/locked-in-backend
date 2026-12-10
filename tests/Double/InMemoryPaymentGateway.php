<?php

namespace App\Tests\Double;

use App\Payment\Domain\Enum\PaymentStatus;
use App\Payment\Domain\Enum\RefundStatus;
use App\Payment\Domain\Exception\PaymentGatewayFailure;
use App\Payment\Domain\Port\PaymentGatewayInterface;
use App\Payment\Domain\Port\PaymentIntent;
use App\Payment\Domain\Port\PaymentRequest;
use App\Payment\Domain\Port\Refund;

/**
 * Fake payment provider: records every call, answers with predictable ids,
 * and fails on demand.
 */
final class InMemoryPaymentGateway implements PaymentGatewayInterface
{
    /** @var list<array{string, mixed}> */
    public array $calls = [];

    /** @var array<string, PaymentIntent> */
    public array $payments = [];

    public bool $failing = false;

    // With $failing: the provider is unreachable instead of rejecting the request.
    public bool $unavailable = false;

    public PaymentStatus $offSessionStatus = PaymentStatus::SUCCEEDED;

    /**
     * Status reported by the provider when a payment cannot be cancelled (it
     * succeeded or is being processed); null lets every cancellation succeed.
     */
    public ?PaymentStatus $uncancellableStatus = null;

    // Amount reported by the provider for each refund.
    public int $refundAmountCents = 2400;

    /** @var list<array{paymentId: string, idempotencyKey: ?string, amountCents: ?int}> every refund request, replays included */
    public array $refundRequests = [];

    // Status of the next refunds.
    public RefundStatus $refundStatus = RefundStatus::SUCCEEDED;

    /** @var array<string, Refund> refunds by idempotency key */
    private array $refunds = [];

    private int $sequence = 0;

    /** @var array<string, string> customers by idempotency key */
    private array $customers = [];

    /** @var array<string, PaymentIntent> payments by idempotency key */
    private array $paymentsByKey = [];

    public function createCustomer(string $email, string $name, ?string $idempotencyKey = null): string
    {
        $this->record('createCustomer', [$email, $name, $idempotencyKey]);

        if ($idempotencyKey !== null && isset($this->customers[$idempotencyKey])) {
            return $this->customers[$idempotencyKey];
        }

        $id = 'cus_'.(++$this->sequence);
        if ($idempotencyKey !== null) {
            $this->customers[$idempotencyKey] = $id;
        }

        return $id;
    }

    public function updateCustomer(string $customerId, string $email, string $name, string $phone): void
    {
        $this->record('updateCustomer', [$customerId, $email, $name, $phone]);
    }

    public function deleteCustomer(string $customerId): void
    {
        $this->record('deleteCustomer', $customerId);
    }

    public function createPayment(PaymentRequest $request): PaymentIntent
    {
        $this->record('createPayment', $request);

        if ($request->idempotencyKey !== null && isset($this->paymentsByKey[$request->idempotencyKey])) {
            return $this->paymentsByKey[$request->idempotencyKey];
        }

        $id = 'pi_'.(++$this->sequence);
        $payment = $this->payments[$id] = new PaymentIntent($id, PaymentStatus::REQUIRES_PAYMENT_METHOD, $id.'_secret');
        if ($request->idempotencyKey !== null) {
            $this->paymentsByKey[$request->idempotencyKey] = $payment;
        }

        return $payment;
    }

    public function retrievePayment(string $paymentId): PaymentIntent
    {
        $this->record('retrievePayment', $paymentId);

        return $this->payments[$paymentId] ?? throw new PaymentGatewayFailure('No such payment intent.');
    }

    public function chargeOffSession(PaymentRequest $request): PaymentIntent
    {
        $this->record('chargeOffSession', $request);
        $id = 'pi_'.(++$this->sequence);

        return $this->payments[$id] = new PaymentIntent($id, $this->offSessionStatus, $id.'_secret', $request->paymentMethodId);
    }

    public function cancelPayment(string $paymentId): PaymentIntent
    {
        $this->record('cancelPayment', $paymentId);

        if ($this->uncancellableStatus !== null) {
            $this->payments[$paymentId] = new PaymentIntent($paymentId, $this->uncancellableStatus, $paymentId.'_secret', 'pm_card');

            throw new PaymentGatewayFailure('This PaymentIntent could not be canceled.');
        }

        return $this->payments[$paymentId] = new PaymentIntent($paymentId, PaymentStatus::CANCELED);
    }

    public function refund(string $paymentId, ?string $idempotencyKey = null, ?int $amountCents = null): Refund
    {
        $this->record('refund', $paymentId);
        $this->refundRequests[] = ['paymentId' => $paymentId, 'idempotencyKey' => $idempotencyKey, 'amountCents' => $amountCents];

        if ($idempotencyKey !== null && isset($this->refunds[$idempotencyKey])) {
            return $this->refunds[$idempotencyKey];
        }

        $refund = new Refund('re_'.(++$this->sequence), $this->refundStatus, $amountCents ?? $this->refundAmountCents);
        if ($idempotencyKey !== null) {
            $this->refunds[$idempotencyKey] = $refund;
        }

        return $refund;
    }

    /**
     * @return list<mixed> arguments of the calls to $method
     */
    public function callsTo(string $method): array
    {
        return array_values(array_map(
            static fn (array $call): mixed => $call[1],
            array_filter($this->calls, static fn (array $call): bool => $call[0] === $method),
        ));
    }

    private function record(string $method, mixed $arguments): void
    {
        $this->calls[] = [$method, $arguments];
        if ($this->failing) {
            throw $this->unavailable
                ? new PaymentGatewayFailure('Could not connect to Stripe.', providerUnavailable: true)
                : new PaymentGatewayFailure('Card declined.', providerCode: 'card_declined');
        }
    }
}
