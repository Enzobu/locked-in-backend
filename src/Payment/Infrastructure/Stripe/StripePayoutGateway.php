<?php

namespace App\Payment\Infrastructure\Stripe;

use App\Payment\Domain\Enum\PayoutAccountStatus;
use App\Payment\Domain\Exception\PaymentGatewayFailure;
use App\Payment\Domain\Port\OnboardingLink;
use App\Payment\Domain\Port\PayoutGatewayInterface;
use Stripe\Exception\ExceptionInterface;
use Stripe\StripeObject;

/**
 * Stripe Connect implementation of the payout port (#98), on the same SDK
 * client as the payments (StripeClientProvider: pinned API version, timeouts,
 * retries).
 *
 * - Express accounts, created by the platform, onboarded on Stripe's hosted
 *   pages, with the "recipient" service agreement and only the "transfers"
 *   capability: the companies receive transfers, they never charge customers
 *   (the platform is the seller).
 * - Transfers from the platform's balance ("separate charges and transfers").
 */
final class StripePayoutGateway implements PayoutGatewayInterface
{
    public function __construct(
        private readonly StripeClientProvider $stripe,
    ) {
    }

    public function createAccount(string $companyName, string $country, string $idempotencyKey): string
    {
        $account = $this->call(fn (): StripeObject => $this->stripe->client()->accounts->create([
            'type' => 'express',
            'country' => $country,
            'business_type' => 'company',
            'business_profile' => ['name' => $companyName],
            'capabilities' => ['transfers' => ['requested' => true]],
            'tos_acceptance' => ['service_agreement' => 'recipient'],
        ], ['idempotency_key' => $idempotencyKey]));

        $id = $account['id'] ?? null;
        if (!is_string($id) || $id === '') {
            throw new PaymentGatewayFailure('Unable to create the Stripe connected account.');
        }

        return $id;
    }

    public function onboardingLink(string $accountId, string $refreshUrl, string $returnUrl): OnboardingLink
    {
        $link = $this->call(fn (): StripeObject => $this->stripe->client()->accountLinks->create([
            'account' => $accountId,
            'refresh_url' => $refreshUrl,
            'return_url' => $returnUrl,
            'type' => 'account_onboarding',
        ]));

        $url = $link['url'] ?? null;
        $expiresAt = $link['expires_at'] ?? null;
        if (!is_string($url) || $url === '') {
            throw new PaymentGatewayFailure('Unable to create the Stripe onboarding link.');
        }

        return new OnboardingLink($url, new \DateTimeImmutable('@'.(is_int($expiresAt) ? $expiresAt : time() + 300)));
    }

    public function accountStatus(string $accountId): PayoutAccountStatus
    {
        $account = $this->call(fn (): StripeObject => $this->stripe->client()->accounts->retrieve($accountId))->toArray();

        $transfers = $account['capabilities']['transfers'] ?? null;
        if ($transfers === 'active' && ($account['payouts_enabled'] ?? false) === true) {
            return PayoutAccountStatus::ACTIVE;
        }

        // Information submitted but transfers or payouts disabled: Stripe needs more, or refused.
        $disabledReason = $account['requirements']['disabled_reason'] ?? null;

        return ($account['details_submitted'] ?? false) === true && $disabledReason !== null
            ? PayoutAccountStatus::RESTRICTED
            : PayoutAccountStatus::ONBOARDING;
    }

    public function transfer(string $accountId, int $amountCents, string $currency, string $idempotencyKey, array $metadata = []): string
    {
        $transfer = $this->call(fn (): StripeObject => $this->stripe->client()->transfers->create([
            'amount' => $amountCents,
            'currency' => $currency,
            'destination' => $accountId,
            'metadata' => $metadata,
        ], ['idempotency_key' => $idempotencyKey]));

        $id = $transfer['id'] ?? null;
        if (!is_string($id) || $id === '') {
            throw new PaymentGatewayFailure('Unable to create the Stripe transfer.');
        }

        return $id;
    }

    /**
     * @param callable(): StripeObject $request
     */
    private function call(callable $request): StripeObject
    {
        try {
            return $request();
        } catch (ExceptionInterface $e) {
            throw StripeFailure::from($e);
        }
    }
}
