<?php

namespace App\Tests\Unit\Payment\Infrastructure;

use App\Payment\Domain\Enum\PayoutAccountStatus;
use App\Payment\Domain\Exception\PaymentGatewayFailure;
use App\Payment\Infrastructure\Stripe\StripeClientProvider;
use App\Payment\Infrastructure\Stripe\StripeFailure;
use App\Payment\Infrastructure\Stripe\StripePayoutGateway;
use App\Tests\Double\Payment\FakeStripeHttpClient;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Stripe\ApiRequestor;

/**
 * The Stripe Connect adapter (#98), with the SDK's HTTP layer replaced by
 * canned responses.
 */
#[CoversClass(StripePayoutGateway::class)]
#[CoversClass(StripeFailure::class)]
final class StripePayoutGatewayTest extends TestCase
{
    private FakeStripeHttpClient $http;

    protected function tearDown(): void
    {
        ApiRequestor::setHttpClient(null);
    }

    /**
     * @param list<array{int, array<string, mixed>}> $responses
     */
    private function gateway(array $responses): StripePayoutGateway
    {
        $this->http = new FakeStripeHttpClient($responses);

        return new StripePayoutGateway(new StripeClientProvider('sk_test_123', $this->http));
    }

    public function testAnExpressRecipientAccountIsCreatedWithItsIdempotencyKey(): void
    {
        $id = $this->gateway([[200, ['id' => 'acct_1', 'object' => 'account']]])->createAccount('Consignes du Nord', 'FR', 'payout-account-company-3');

        self::assertSame('acct_1', $id);
        self::assertSame('https://api.stripe.com/v1/accounts', $this->http->requests[0]['url']);
        $params = $this->http->requests[0]['params'];
        self::assertSame('express', $params['type']);
        self::assertSame('FR', $params['country']);
        self::assertSame(['name' => 'Consignes du Nord'], $params['business_profile']);
        // The SDK encodes booleans as strings in the form body.
        self::assertSame(['transfers' => ['requested' => 'true']], $params['capabilities']);
        self::assertSame(['service_agreement' => 'recipient'], $params['tos_acceptance']);
        self::assertSame('payout-account-company-3', $this->http->header('Idempotency-Key'));
        self::assertSame(StripeClientProvider::API_VERSION, $this->http->header('Stripe-Version'));
    }

    public function testTheOnboardingLinkTargetsTheHostedOnboarding(): void
    {
        $link = $this->gateway([[200, ['object' => 'account_link', 'url' => 'https://connect.stripe.com/setup/e/acct_1/abc', 'expires_at' => 1893456000]]])
            ->onboardingLink('acct_1', 'https://bo/refresh', 'https://bo/return');

        self::assertSame('https://connect.stripe.com/setup/e/acct_1/abc', $link->url);
        self::assertSame(1893456000, $link->expiresAt->getTimestamp());
        self::assertSame('https://api.stripe.com/v1/account_links', $this->http->requests[0]['url']);
        self::assertSame(['account' => 'acct_1', 'refresh_url' => 'https://bo/refresh', 'return_url' => 'https://bo/return', 'type' => 'account_onboarding'], $this->http->requests[0]['params']);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, PayoutAccountStatus}>
     */
    public static function accounts(): iterable
    {
        yield 'onboarding not finished' => [['details_submitted' => false, 'payouts_enabled' => false, 'capabilities' => ['transfers' => 'inactive'], 'requirements' => ['disabled_reason' => 'requirements.past_due']], PayoutAccountStatus::ONBOARDING];
        yield 'active' => [['details_submitted' => true, 'payouts_enabled' => true, 'capabilities' => ['transfers' => 'active'], 'requirements' => ['disabled_reason' => null]], PayoutAccountStatus::ACTIVE];
        yield 'submitted, then restricted' => [['details_submitted' => true, 'payouts_enabled' => false, 'capabilities' => ['transfers' => 'inactive'], 'requirements' => ['disabled_reason' => 'requirements.past_due']], PayoutAccountStatus::RESTRICTED];
        yield 'submitted, under review' => [['details_submitted' => true, 'payouts_enabled' => false, 'capabilities' => ['transfers' => 'pending'], 'requirements' => ['disabled_reason' => null]], PayoutAccountStatus::ONBOARDING];
    }

    /**
     * @param array<string, mixed> $account
     */
    #[DataProvider('accounts')]
    public function testTheAccountStatusIsDerivedFromItsCapabilities(array $account, PayoutAccountStatus $expected): void
    {
        $status = $this->gateway([[200, ['id' => 'acct_1', 'object' => 'account'] + $account]])->accountStatus('acct_1');

        self::assertSame($expected, $status);
        self::assertSame('GET', $this->http->requests[0]['method']);
        self::assertSame('https://api.stripe.com/v1/accounts/acct_1', $this->http->requests[0]['url']);
    }

    public function testATransferCarriesItsIdempotencyKey(): void
    {
        $id = $this->gateway([[200, ['id' => 'tr_1', 'object' => 'transfer']]])
            ->transfer('acct_1', 1190, 'eur', 'payout-4', ['payout_id' => '4']);

        self::assertSame('tr_1', $id);
        self::assertSame('https://api.stripe.com/v1/transfers', $this->http->requests[0]['url']);
        self::assertSame(['amount' => 1190, 'currency' => 'eur', 'destination' => 'acct_1', 'metadata' => ['payout_id' => '4']], $this->http->requests[0]['params']);
        self::assertSame('payout-4', $this->http->header('Idempotency-Key'));
    }

    public function testARefusedTransferIsARejectedRequest(): void
    {
        try {
            $this->gateway([[400, ['error' => ['type' => 'invalid_request_error', 'code' => 'balance_insufficient', 'message' => 'Insufficient funds.']]]])
                ->transfer('acct_1', 1190, 'eur', 'payout-4');
            self::fail('A refused transfer must fail.');
        } catch (PaymentGatewayFailure $e) {
            self::assertFalse($e->providerUnavailable);
            self::assertSame('balance_insufficient', $e->providerCode);
        }
    }

    public function testAnErrorOnStripesSideIsAnUnavailableProvider(): void
    {
        try {
            $this->gateway([])->accountStatus('acct_1');
            self::fail('A provider error must fail.');
        } catch (PaymentGatewayFailure $e) {
            self::assertTrue($e->providerUnavailable);
        }
    }
}
