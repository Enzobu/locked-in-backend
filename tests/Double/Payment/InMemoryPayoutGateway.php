<?php

namespace App\Tests\Double\Payment;

use App\Payment\Domain\Enum\PayoutAccountStatus;
use App\Payment\Domain\Exception\PaymentGatewayFailure;
use App\Payment\Domain\Port\OnboardingLink;
use App\Payment\Domain\Port\PayoutGatewayInterface;

/**
 * Fake Stripe Connect: records every call, answers predictable ids, and
 * fails on demand.
 */
final class InMemoryPayoutGateway implements PayoutGatewayInterface
{
    /** @var list<array{string, mixed}> */
    public array $calls = [];

    /** @var array<string, PayoutAccountStatus> status reported for each account */
    public array $statuses = [];

    /** @var array<string, array{string, int, string}> transfers by idempotency key: account, amount, currency */
    public array $transfers = [];

    public bool $failing = false;

    public bool $unavailable = false;

    /** @var array<string, string> accounts by idempotency key */
    private array $accounts = [];

    private int $sequence = 0;

    public function createAccount(string $companyName, string $country, string $idempotencyKey): string
    {
        $this->record('createAccount', [$companyName, $country, $idempotencyKey]);

        return $this->accounts[$idempotencyKey] ??= 'acct_'.(++$this->sequence);
    }

    public function onboardingLink(string $accountId, string $refreshUrl, string $returnUrl): OnboardingLink
    {
        $this->record('onboardingLink', [$accountId, $refreshUrl, $returnUrl]);

        return new OnboardingLink('https://connect.stripe.test/setup/'.$accountId, new \DateTimeImmutable('2030-01-01 00:00:00 UTC'));
    }

    public function accountStatus(string $accountId): PayoutAccountStatus
    {
        $this->record('accountStatus', $accountId);

        return $this->statuses[$accountId] ?? PayoutAccountStatus::ONBOARDING;
    }

    public function transfer(string $accountId, int $amountCents, string $currency, string $idempotencyKey, array $metadata = []): string
    {
        $this->record('transfer', [$accountId, $amountCents, $currency, $idempotencyKey, $metadata]);
        $this->transfers[$idempotencyKey] ??= [$accountId, $amountCents, $currency];

        return 'tr_'.$idempotencyKey;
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
                : new PaymentGatewayFailure('Insufficient funds in the platform balance.', providerCode: 'balance_insufficient');
        }
    }
}
