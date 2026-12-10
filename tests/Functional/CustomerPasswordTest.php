<?php

namespace App\Tests\Functional;

use Symfony\Component\HttpFoundation\Response;

/**
 * POST /api/customers/me/password (#64): checks the current password and the
 * strength of the new one; then the new password is the one that works, the
 * previous tokens are revoked and the customer is notified by email.
 */
final class CustomerPasswordTest extends AbstractApiTestCase
{
    private const EMAIL = 'pwd@test.com';

    /**
     * @param array<string, mixed> $json
     */
    private function changePassword(string $token, array $json): \Symfony\Contracts\HttpClient\ResponseInterface
    {
        return $this->client->request('POST', '/api/customers/me/password', [
            'headers' => ['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json'],
            'json' => $json,
        ]);
    }

    private function loginStatus(string $password): int
    {
        return $this->client->request('POST', '/api/login', [
            'json' => ['email' => self::EMAIL, 'password' => $password],
        ])->getStatusCode();
    }

    public function testWrongCurrentPasswordIsRejected(): void
    {
        $token = $this->tokenFor($this->createCustomer(self::EMAIL, 'password'));

        $response = $this->changePassword($token, ['currentPassword' => 'nope', 'newPassword' => 'newStrongPass1']);

        self::assertSame(Response::HTTP_FORBIDDEN, $response->getStatusCode());
        self::assertSame('Current password is incorrect.', $response->toArray(false)['detail']);
        self::assertSame([], $this->sentEmails());
    }

    public function testWrongCurrentPasswordsAreThrottled(): void
    {
        $token = $this->tokenFor($this->createCustomer(self::EMAIL, 'password'));

        for ($i = 1; $i <= 5; ++$i) {
            self::assertSame(Response::HTTP_FORBIDDEN, $this->changePassword($token, ['currentPassword' => 'nope', 'newPassword' => 'newStrongPass1'])->getStatusCode());
        }

        // Even the right password, so a stolen token cannot be used to guess it.
        self::assertSame(Response::HTTP_TOO_MANY_REQUESTS, $this->changePassword($token, ['currentPassword' => 'password', 'newPassword' => 'newStrongPass1'])->getStatusCode());
    }

    public function testInvalidInputsAreRejected(): void
    {
        $token = $this->tokenFor($this->createCustomer(self::EMAIL, 'password'));

        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $this->changePassword($token, ['currentPassword' => 'password', 'newPassword' => 'short'])->getStatusCode());
        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $this->changePassword($token, ['newPassword' => 'newStrongPass1'])->getStatusCode());

        $same = $this->changePassword($token, ['currentPassword' => 'password', 'newPassword' => 'password']);
        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $same->getStatusCode());
        self::assertSame('New password must be different from the current one.', $same->toArray(false)['detail']);
    }

    public function testAnonymousCallerIsRejected(): void
    {
        $response = $this->client->request('POST', '/api/customers/me/password', ['json' => ['currentPassword' => 'password', 'newPassword' => 'newStrongPass1']]);

        self::assertSame(Response::HTTP_UNAUTHORIZED, $response->getStatusCode());
    }

    public function testSuccessfulChangeRevokesTheSessionsAndNotifies(): void
    {
        $customer = $this->createCustomer(self::EMAIL, 'password');
        $token = $this->tokenFor($customer);
        $otherDevice = $this->tokenFor($customer);

        $response = $this->changePassword($token, ['currentPassword' => 'password', 'newPassword' => 'newStrongPass1']);

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        $newToken = $response->toArray()['token'];

        // Every previous token is revoked, the caller's included; the new one works.
        self::assertSame(Response::HTTP_UNAUTHORIZED, $this->authedRequest('GET', '/api/customers/me', $token)->getStatusCode());
        self::assertSame(Response::HTTP_UNAUTHORIZED, $this->authedRequest('GET', '/api/customers/me', $otherDevice)->getStatusCode());
        self::assertSame(Response::HTTP_OK, $this->authedRequest('GET', '/api/customers/me', $newToken)->getStatusCode());

        self::assertSame(Response::HTTP_OK, $this->loginStatus('newStrongPass1'));
        self::assertSame(Response::HTTP_UNAUTHORIZED, $this->loginStatus('password'));

        $email = $this->lastEmailTo(self::EMAIL);
        self::assertSame('password_changed', self::emailType($email));
        self::assertSame('Votre mot de passe Locked In a été modifié', $email->getSubject());
    }
}
