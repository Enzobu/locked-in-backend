<?php

namespace App\Tests\Functional;

use App\Shared\Infrastructure\Http\SecurityHeadersSubscriber;
use Symfony\Component\HttpFoundation\Response;

/**
 * #86: security headers on every response, CORS limited to /api and to the
 * configured browser origins (CORS_ALLOW_ORIGIN, localhost in dev and test).
 */
final class SecurityHardeningTest extends AbstractApiTestCase
{
    public function testJsonResponsesCarryTheSecurityHeaders(): void
    {
        $headers = $this->client->request('GET', '/health')->getHeaders();

        self::assertSame('nosniff', $headers['x-content-type-options'][0] ?? null);
        self::assertSame('DENY', $headers['x-frame-options'][0] ?? null);
        self::assertSame('no-referrer', $headers['referrer-policy'][0] ?? null);
        self::assertSame(SecurityHeadersSubscriber::CONTENT_SECURITY_POLICY, $headers['content-security-policy'][0] ?? null);
    }

    public function testErrorResponsesCarryTheSecurityHeadersToo(): void
    {
        $response = $this->client->request('GET', '/api/reservations');
        self::assertSame(Response::HTTP_UNAUTHORIZED, $response->getStatusCode());
        self::assertSame('nosniff', $response->getHeaders(false)['x-content-type-options'][0] ?? null);

        $notFound = $this->client->request('GET', '/does-not-exist');
        self::assertSame(Response::HTTP_NOT_FOUND, $notFound->getStatusCode());
        self::assertSame(SecurityHeadersSubscriber::CONTENT_SECURITY_POLICY, $notFound->getHeaders(false)['content-security-policy'][0] ?? null);
    }

    public function testHstsIsSentOnlyOverHttpsThroughTheTrustedProxy(): void
    {
        $plain = $this->client->request('GET', '/health')->getHeaders();
        self::assertArrayNotHasKey('strict-transport-security', $plain);

        // The test client's peer (127.0.0.1) is a trusted proxy in .env.test.
        $secure = $this->client->request('GET', '/health', ['headers' => ['X-Forwarded-Proto' => 'https']])->getHeaders();
        self::assertSame(SecurityHeadersSubscriber::STRICT_TRANSPORT_SECURITY, $secure['strict-transport-security'][0] ?? null);
    }

    public function testSwaggerUiIsNotBrokenByTheContentSecurityPolicy(): void
    {
        $response = $this->client->request('GET', '/api/docs', ['headers' => ['Accept' => 'text/html']]);

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertArrayNotHasKey('content-security-policy', $response->getHeaders());
        self::assertSame('DENY', $response->getHeaders()['x-frame-options'][0] ?? null);
    }

    public function testCorsAllowsTheConfiguredOriginsOnTheCustomerApi(): void
    {
        $allowed = $this->preflight('/api/reservations', 'http://localhost:8081');
        self::assertSame('http://localhost:8081', $allowed['access-control-allow-origin'][0] ?? null);
        self::assertArrayNotHasKey('access-control-allow-credentials', $allowed);
        self::assertStringContainsStringIgnoringCase('authorization', $allowed['access-control-allow-headers'][0] ?? '');
    }

    public function testCorsRefusesOtherOrigins(): void
    {
        $denied = $this->preflight('/api/reservations', 'https://evil.example');
        self::assertArrayNotHasKey('access-control-allow-origin', $denied);

        // A lookalike origin does not pass the anchored regex.
        $lookalike = $this->preflight('/api/reservations', 'http://localhost.evil.example');
        self::assertArrayNotHasKey('access-control-allow-origin', $lookalike);
    }

    public function testCorsIsNotEnabledOutsideTheApi(): void
    {
        $headers = $this->client->request('GET', '/health', ['headers' => ['Origin' => 'http://localhost:8081']])->getHeaders();

        self::assertArrayNotHasKey('access-control-allow-origin', $headers);
    }

    /**
     * @return array<string, list<string>>
     */
    private function preflight(string $url, string $origin): array
    {
        return $this->client->request('OPTIONS', $url, ['headers' => [
            'Origin' => $origin,
            'Access-Control-Request-Method' => 'POST',
            'Access-Control-Request-Headers' => 'authorization, content-type',
        ]])->getHeaders(false);
    }
}
