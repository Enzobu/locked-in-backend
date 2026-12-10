<?php

namespace App\Tests\Functional;

use App\Identity\Domain\Entity\RefreshToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * Short-lived JWT and refresh tokens (#67).
 */
final class SessionTest extends AbstractApiTestCase
{
    /**
     * @return array<string, mixed>
     */
    private function login(string $email, string $password = 'password', string $prefix = '/api'): array
    {
        $response = $this->client->request('POST', $prefix.'/login', ['json' => ['email' => $email, 'password' => $password]]);
        self::assertSame(Response::HTTP_OK, $response->getStatusCode());

        return $response->toArray();
    }

    private function refresh(string $refreshToken, string $prefix = '/api'): \Symfony\Contracts\HttpClient\ResponseInterface
    {
        return $this->client->request('POST', $prefix.'/token/refresh', [
            'headers' => ['Accept' => 'application/json'],
            'json' => ['refreshToken' => $refreshToken],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private static function claims(string $jwt): array
    {
        return json_decode(base64_decode(strtr(explode('.', $jwt)[1], '-_', '+/')), true, flags: \JSON_THROW_ON_ERROR);
    }

    public function testLoginReturnsAShortLivedTokenAndARefreshToken(): void
    {
        $this->createCustomer('c@test.com');

        $body = $this->login('c@test.com');

        self::assertSame(['token', 'refreshToken'], array_keys($body));
        $claims = self::claims($body['token']);
        self::assertSame(900, $claims['exp'] - $claims['iat'], '15 minutes');
        $header = json_decode(base64_decode(explode('.', $body['token'])[0]), true);
        self::assertSame('RS256', $header['alg']);

        $stored = $this->em->getRepository(RefreshToken::class)->findAll();
        self::assertCount(1, $stored);
        self::assertSame(hash('sha256', $body['refreshToken']), $stored[0]->getTokenHash());
    }

    public function testTheRefreshTokenIsRotated(): void
    {
        $this->createCustomer('c@test.com');
        $session = $this->login('c@test.com');

        $response = $this->refresh($session['refreshToken']);
        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        $renewed = $response->toArray();
        self::assertSame(['token', 'refreshToken'], array_keys($renewed));
        self::assertSame(Response::HTTP_OK, $this->authedRequest('GET', '/api/customers/me', $renewed['token'])->getStatusCode());

        $reused = $this->refresh($session['refreshToken']);
        self::assertSame(Response::HTTP_UNAUTHORIZED, $reused->getStatusCode());
        self::assertSame('Invalid refresh token. Please log in again.', $reused->toArray(false)['detail']);
        self::assertSame(Response::HTTP_OK, $this->refresh($renewed['refreshToken'])->getStatusCode());
    }

    public function testEachDeviceHasItsOwnSession(): void
    {
        $this->createCustomer('c@test.com');
        $phone = $this->login('c@test.com');
        $tablet = $this->login('c@test.com');

        $this->client->request('POST', '/api/logout', ['json' => ['refreshToken' => $phone['refreshToken']]]);
        self::assertSame(Response::HTTP_UNAUTHORIZED, $this->refresh($phone['refreshToken'])->getStatusCode());
        self::assertSame(Response::HTTP_OK, $this->refresh($tablet['refreshToken'])->getStatusCode());
    }

    public function testLogoutAlwaysAnswers204(): void
    {
        $response = $this->client->request('POST', '/api/logout', ['json' => ['refreshToken' => 'unknown']]);

        self::assertSame(Response::HTTP_NO_CONTENT, $response->getStatusCode());
        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $this->client->request('POST', '/api/logout', ['json' => []])->getStatusCode());
    }

    public function testAPasswordChangeRevokesTheOtherDevices(): void
    {
        $this->createCustomer('c@test.com');
        $other = $this->login('c@test.com');
        $current = $this->login('c@test.com');

        $response = $this->client->request('POST', '/api/customers/me/password', [
            'headers' => ['Authorization' => 'Bearer '.$current['token'], 'Accept' => 'application/json'],
            'json' => ['currentPassword' => 'password', 'newPassword' => 'newStrongPass1'],
        ]);
        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        $new = $response->toArray();
        self::assertSame(['token', 'refreshToken'], array_keys($new));

        self::assertSame(Response::HTTP_UNAUTHORIZED, $this->refresh($other['refreshToken'])->getStatusCode());
        self::assertSame(Response::HTTP_UNAUTHORIZED, $this->refresh($current['refreshToken'])->getStatusCode());
        self::assertSame(Response::HTTP_OK, $this->refresh($new['refreshToken'])->getStatusCode());
    }

    public function testADeactivatedAccountCannotRefresh(): void
    {
        $customer = $this->createCustomer('c@test.com');
        $session = $this->login('c@test.com');
        $customer->softDelete();
        $this->em->flush();

        self::assertSame(Response::HTTP_UNAUTHORIZED, $this->refresh($session['refreshToken'])->getStatusCode());
    }

    public function testAnExpiredRefreshTokenIsRefused(): void
    {
        $this->createCustomer('c@test.com');
        $session = $this->login('c@test.com');
        $this->em->getConnection()->executeStatement('UPDATE refresh_token SET expires_at = ?', [(new \DateTimeImmutable('-1 second'))->format('Y-m-d H:i:s')]);

        self::assertSame(Response::HTTP_UNAUTHORIZED, $this->refresh($session['refreshToken'])->getStatusCode());
    }

    public function testBackOfficeSessionsAreSeparate(): void
    {
        $this->createBackOfficeUser('op@test.com');
        $this->createCustomer('c@test.com');
        $admin = $this->login('op@test.com', prefix: '/api/admin');
        $customer = $this->login('c@test.com');

        self::assertSame(Response::HTTP_UNAUTHORIZED, $this->refresh($admin['refreshToken'])->getStatusCode());
        self::assertSame(Response::HTTP_UNAUTHORIZED, $this->refresh($customer['refreshToken'], '/api/admin')->getStatusCode());

        $renewed = $this->refresh($admin['refreshToken'], '/api/admin');
        self::assertSame(Response::HTTP_OK, $renewed->getStatusCode());
        self::assertSame(Response::HTTP_OK, $this->authedRequest('GET', '/api/admin/me', $renewed->toArray()['token'])->getStatusCode());

        $this->client->request('POST', '/api/admin/logout', ['json' => ['refreshToken' => $renewed->toArray()['refreshToken']]]);
        self::assertSame(Response::HTTP_UNAUTHORIZED, $this->refresh($renewed->toArray()['refreshToken'], '/api/admin')->getStatusCode());
    }

    public function testTheEmailVerificationOpensASession(): void
    {
        $this->client->request('POST', '/api/register', ['json' => ['email' => 'new@test.com', 'password' => 'password123', 'firstname' => 'N', 'lastname' => 'C', 'acceptedLegalVersions' => $this->currentLegalVersions()]]);
        $response = $this->client->request('POST', '/api/register/verify', [
            'headers' => ['Accept' => 'application/json'],
            'json' => ['token' => self::tokenInEmail($this->lastEmailTo('new@test.com'))],
        ]);

        self::assertSame(Response::HTTP_OK, $this->refresh($response->toArray()['refreshToken'])->getStatusCode());
    }
}
