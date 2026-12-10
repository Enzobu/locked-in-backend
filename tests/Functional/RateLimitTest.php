<?php

namespace App\Tests\Functional;

use App\Tests\Double\RateLimiterClock;
use Symfony\Component\HttpFoundation\Response;

/**
 * Auth and public endpoints are rate limited to slow down brute force and
 * abuse (#62). Counters are reset before each test; RateLimiterClock moves the
 * limiter's clock to check that a blocked client is let through again.
 */
final class RateLimitTest extends AbstractApiTestCase
{
    /**
     * @param array<string, mixed> $json
     */
    private function post(string $url, array $json): int
    {
        return $this->client->request('POST', $url, ['json' => $json])->getStatusCode();
    }

    /**
     * @return array<int, int> attempt number => status
     */
    private function attempts(int $count, string $url, array $json): array
    {
        $statuses = [];
        for ($i = 1; $i <= $count; ++$i) {
            $statuses[$i] = $this->post($url, $json);
        }

        return $statuses;
    }

    public function testRegistrationIsRateLimitedThenUnblocked(): void
    {
        // The limiter (5 / 15 min) is consumed before validation, so invalid
        // bodies still count. The 6th attempt from the same IP is blocked.
        $statuses = $this->attempts(6, '/api/register', ['noop' => 1]);

        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $statuses[1]);
        self::assertSame(Response::HTTP_TOO_MANY_REQUESTS, $statuses[6]);

        $response = $this->client->request('POST', '/api/register', ['json' => ['noop' => 1]]);
        self::assertSame(Response::HTTP_TOO_MANY_REQUESTS, $response->getStatusCode());
        self::assertGreaterThan(0, (int) $response->getHeaders(false)['retry-after'][0]);

        // A sliding window: free again once a full window has passed.
        RateLimiterClock::travel(14 * 60);
        self::assertSame(Response::HTTP_TOO_MANY_REQUESTS, $this->post('/api/register', ['noop' => 1]));
        RateLimiterClock::travel(16 * 60);
        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $this->post('/api/register', ['noop' => 1]));
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>, int, int}>
     */
    public static function publicEndpoints(): iterable
    {
        yield 'new confirmation link' => ['/api/register/resend-verification', ['email' => 'a@test.com'], 5, Response::HTTP_ACCEPTED];
        yield 'forgotten password' => ['/api/password/forgot', ['email' => 'a@test.com'], 5, Response::HTTP_ACCEPTED];
        yield 'forgotten back-office password' => ['/api/admin/password/forgot', ['email' => 'a@test.com'], 5, Response::HTTP_ACCEPTED];
        yield 'email confirmation' => ['/api/register/verify', ['token' => 'guess'], 10, Response::HTTP_BAD_REQUEST];
        yield 'password reset' => ['/api/password/reset', ['token' => 'guess', 'password' => 'password123'], 10, Response::HTTP_BAD_REQUEST];
        yield 'back-office password reset' => ['/api/admin/password/reset', ['token' => 'guess', 'password' => 'password123'], 10, Response::HTTP_BAD_REQUEST];
    }

    /**
     * @param array<string, mixed> $json
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('publicEndpoints')]
    public function testPublicAccountEndpointsAreRateLimitedPerIp(string $url, array $json, int $limit, int $allowedStatus): void
    {
        $statuses = $this->attempts($limit + 1, $url, $json);

        self::assertSame($allowedStatus, $statuses[1]);
        self::assertSame($allowedStatus, $statuses[$limit]);
        self::assertSame(Response::HTTP_TOO_MANY_REQUESTS, $statuses[$limit + 1]);

        RateLimiterClock::travel(30 * 60);
        self::assertSame($allowedStatus, $this->post($url, $json));
    }

    public function testEmailAndTokenEndpointsShareTheirLimiter(): void
    {
        $this->attempts(5, '/api/password/forgot', ['email' => 'a@test.com']);

        self::assertSame(Response::HTTP_TOO_MANY_REQUESTS, $this->post('/api/admin/password/forgot', ['email' => 'a@test.com']));
        self::assertSame(Response::HTTP_TOO_MANY_REQUESTS, $this->post('/api/register/resend-verification', ['email' => 'a@test.com']));
        // Other limiters are not affected.
        self::assertSame(Response::HTTP_BAD_REQUEST, $this->post('/api/password/reset', ['token' => 'guess', 'password' => 'password123']));
    }

    public function testLoginIsRateLimitedThenUnblocked(): void
    {
        $this->createCustomer('throttle@test.com', 'password');

        $statuses = $this->attempts(6, '/api/login', ['email' => 'throttle@test.com', 'password' => 'wrong-password']);

        self::assertSame(Response::HTTP_UNAUTHORIZED, $statuses[1]);
        self::assertSame(Response::HTTP_TOO_MANY_REQUESTS, $statuses[6]);
        self::assertSame(Response::HTTP_TOO_MANY_REQUESTS, $this->post('/api/login', ['email' => 'throttle@test.com', 'password' => 'password']));

        RateLimiterClock::travel(2 * 60);
        self::assertSame(Response::HTTP_OK, $this->post('/api/login', ['email' => 'throttle@test.com', 'password' => 'password']));
    }

    public function testAdminLoginIsRateLimitedThenUnblocked(): void
    {
        $this->createBackOfficeUser('throttle@test.com', 'password');

        $statuses = $this->attempts(6, '/api/admin/login', ['email' => 'throttle@test.com', 'password' => 'wrong-password']);

        self::assertSame(Response::HTTP_UNAUTHORIZED, $statuses[1]);
        self::assertSame(Response::HTTP_TOO_MANY_REQUESTS, $statuses[6]);

        // Throttled even with the right password.
        self::assertSame(Response::HTTP_TOO_MANY_REQUESTS, $this->post('/api/admin/login', ['email' => 'throttle@test.com', 'password' => 'password']));

        RateLimiterClock::travel(2 * 60);
        self::assertSame(Response::HTTP_OK, $this->post('/api/admin/login', ['email' => 'throttle@test.com', 'password' => 'password']));
    }

    public function testAdminAndCustomerLoginsAreThrottledSeparately(): void
    {
        $this->createCustomer('shared@test.com', 'password');
        $this->createBackOfficeUser('shared@test.com', 'password');

        $this->attempts(5, '/api/login', ['email' => 'shared@test.com', 'password' => 'wrong-password']);

        self::assertSame(Response::HTTP_OK, $this->post('/api/admin/login', ['email' => 'shared@test.com', 'password' => 'password']));
    }

    public function testPaymentCreationIsRateLimitedPerCustomer(): void
    {
        $token = $this->tokenFor($this->createCustomer('pay@test.com'));
        $other = $this->tokenFor($this->createCustomer('other@test.com'));

        // Invalid bodies count too: the limit applies before validation.
        for ($i = 1; $i <= 10; ++$i) {
            self::assertNotSame(Response::HTTP_TOO_MANY_REQUESTS, $this->authedRequest('POST', '/api/payments/intents', $token, ['noop' => $i])->getStatusCode());
        }
        self::assertSame(Response::HTTP_TOO_MANY_REQUESTS, $this->authedRequest('POST', '/api/payments/intents', $token, ['noop' => 11])->getStatusCode());
        self::assertNotSame(Response::HTTP_TOO_MANY_REQUESTS, $this->authedRequest('POST', '/api/payments/intents', $other, ['noop' => 1])->getStatusCode());

        RateLimiterClock::travel(20 * 60);
        self::assertNotSame(Response::HTTP_TOO_MANY_REQUESTS, $this->authedRequest('POST', '/api/payments/intents', $token, ['noop' => 12])->getStatusCode());

        // Anonymous calls are refused by the firewall, not counted.
        self::assertSame(Response::HTTP_UNAUTHORIZED, $this->client->request('POST', '/api/payments/intents', ['json' => []])->getStatusCode());
    }
}
