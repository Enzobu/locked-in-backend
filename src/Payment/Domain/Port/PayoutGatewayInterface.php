<?php

namespace App\Payment\Domain\Port;

use App\Payment\Domain\Enum\PayoutAccountStatus;
use App\Payment\Domain\Exception\PaymentGatewayFailure;

/**
 * Port to the payment provider for paying the companies (#98): their
 * connected accounts (Stripe Connect Express) and the transfers of their
 * share. Implemented in Payment/Infrastructure.
 *
 * The platform charges the customers on its own account (it is the seller)
 * and transfers each company's share afterwards ("separate charges and
 * transfers"): the charges never depend on the companies' accounts.
 */
interface PayoutGatewayInterface
{
    /**
     * Creates the connected account of a company. A replayed request with
     * the same idempotency key returns the first account.
     *
     * @throws PaymentGatewayFailure
     */
    public function createAccount(string $companyName, string $country, string $idempotencyKey): string;

    /**
     * One-time link to the provider's hosted onboarding (identity, bank
     * account). $refreshUrl is opened when the link expired, $returnUrl when
     * the company leaves the onboarding (finished or not).
     *
     * @throws PaymentGatewayFailure
     */
    public function onboardingLink(string $accountId, string $refreshUrl, string $returnUrl): OnboardingLink;

    /**
     * @throws PaymentGatewayFailure
     */
    public function accountStatus(string $accountId): PayoutAccountStatus;

    /**
     * Transfers an amount from the platform's balance to the connected
     * account and returns the transfer id. The same idempotency key never
     * transfers twice.
     *
     * @param array<string, string> $metadata
     *
     * @throws PaymentGatewayFailure
     */
    public function transfer(string $accountId, int $amountCents, string $currency, string $idempotencyKey, array $metadata = []): string;
}
