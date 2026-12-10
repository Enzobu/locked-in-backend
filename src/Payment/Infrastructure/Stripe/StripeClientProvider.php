<?php

namespace App\Payment\Infrastructure\Stripe;

use App\Payment\Domain\Exception\PaymentGatewayFailure;
use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;
use Stripe\HttpClient\CurlClient;
use Stripe\StripeClient;

/**
 * Builds the Stripe SDK client (stripe/stripe-php, #83) on first use, so the
 * application boots without a secret key (tests, CI).
 *
 * - API version pinned (API_VERSION): a Stripe or SDK upgrade never changes
 *   the payloads silently. StripeClientProviderTest fails when the SDK is
 *   upgraded to another version, so the pin is reviewed with the upgrade.
 * - Timeouts and network retries: the SDK retries connection errors, 409,
 *   429 and 5xx responses, with an idempotency key on every POST (its own
 *   when the caller gives none), so a retry never creates twice.
 */
final class StripeClientProvider
{
    // Version of the Stripe API the payloads are written for. The webhook endpoint
    // must use the same version (Stripe dashboard, see docs/architecture.md).
    public const API_VERSION = '2026-11-18.endive';

    private const MAX_NETWORK_RETRIES = 2;
    private const CONNECT_TIMEOUT_SECONDS = 5;
    private const TIMEOUT_SECONDS = 20;

    private ?StripeClient $client = null;

    public function __construct(
        private readonly string $secretKey,
        // HTTP layer of the SDK; a curl client with the timeouts above when null (tests inject a fake).
        private readonly ?ClientInterface $httpClient = null,
    ) {
    }

    /**
     * @throws PaymentGatewayFailure when no secret key is configured
     */
    public function client(): StripeClient
    {
        if ($this->client !== null) {
            return $this->client;
        }

        if (trim($this->secretKey) === '') {
            throw new PaymentGatewayFailure('Stripe secret key is not configured.', providerUnavailable: true);
        }

        // The SDK reads its HTTP client from a static: set it before every client is built.
        ApiRequestor::setHttpClient($this->httpClient ?? self::curlClient());

        return $this->client = new StripeClient([
            'api_key' => $this->secretKey,
            'stripe_version' => self::API_VERSION,
            'max_network_retries' => self::MAX_NETWORK_RETRIES,
        ]);
    }

    private static function curlClient(): CurlClient
    {
        $client = new CurlClient();
        $client->setConnectTimeout(self::CONNECT_TIMEOUT_SECONDS);
        $client->setTimeout(self::TIMEOUT_SECONDS);

        return $client;
    }
}
