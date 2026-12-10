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

    public PaymentStatus $offSessionStatus = PaymentStatus::SUCCEEDED;

    private int $sequence = 0;

    public function createCustomer(string $email, string $name): string
    {
        $this->record('createCustomer', [$email, $name]);

        return 'cus_'.(++$this->sequence);
    }

    public function deleteCustomer(string $customerId): void
    {
        $this->record('deleteCustomer', $customerId);
    }

    public function createPayment(PaymentRequest $request): PaymentIntent
    {
        $this->record('createPayment', $request);
        $id = 'pi_'.(++$this->sequence);

        return $this->payments[$id] = new PaymentIntent($id, PaymentStatus::REQUIRES_PAYMENT_METHOD, $id.'_secret');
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

        return $this->payments[$id] = new PaymentIntent($id, $this->offSessionStatus);
    }

    public function refund(string $paymentId): Refund
    {
        $this->record('refund', $paymentId);

        return new Refund('re_'.(++$this->sequence), RefundStatus::SUCCEEDED);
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
            throw new PaymentGatewayFailure('Card declined.');
        }
    }
}
