<?php

namespace App\Tests\Functional;

use Symfony\Component\HttpFoundation\Response;

/**
 * #62: the status of an account is only revealed to whoever knows its password.
 */
final class LoginAccountStatusTest extends AbstractApiTestCase
{
    private function login(string $email, string $password, string $path = '/api/login'): \Symfony\Contracts\HttpClient\ResponseInterface
    {
        return $this->client->request('POST', $path, ['json' => ['email' => $email, 'password' => $password]]);
    }

    public function testADeactivatedAccountLooksLikeAnyOtherWithAWrongPassword(): void
    {
        $customer = $this->createCustomer('off@test.com', 'password');
        $customer->softDelete();
        $this->em->flush();

        $wrong = $this->login('off@test.com', 'wrong-password');
        $unknown = $this->login('nobody@test.com', 'wrong-password');

        self::assertSame(Response::HTTP_UNAUTHORIZED, $wrong->getStatusCode());
        self::assertSame($unknown->toArray(false), $wrong->toArray(false));
        self::assertSame(['code' => 401, 'message' => 'Invalid credentials.'], $wrong->toArray(false));
    }

    public function testADeactivatedAccountIsToldWithTheRightPassword(): void
    {
        $customer = $this->createCustomer('off@test.com', 'password');
        $customer->softDelete();
        $this->em->flush();

        $response = $this->login('off@test.com', 'password');

        self::assertSame(Response::HTTP_UNAUTHORIZED, $response->getStatusCode());
        self::assertSame('Compte desactive. Contactez un administrateur.', $response->toArray(false)['message']);
    }

    public function testADeactivatedBackOfficeUserIsToldWithTheRightPasswordOnly(): void
    {
        $this->createBackOfficeUser('off@test.com', 'password', deleted: true);

        self::assertSame('Invalid credentials.', $this->login('off@test.com', 'wrong-password', '/api/admin/login')->toArray(false)['message']);
        self::assertSame('Compte desactive. Contactez un administrateur.', $this->login('off@test.com', 'password', '/api/admin/login')->toArray(false)['message']);
    }

    public function testATokenOfADeactivatedAccountIsRefused(): void
    {
        $customer = $this->createCustomer('off@test.com', 'password');
        $token = $this->tokenFor($customer);
        $customer->softDelete();
        $this->em->flush();

        self::assertSame(Response::HTTP_UNAUTHORIZED, $this->authedRequest('GET', '/api/customers/me', $token)->getStatusCode());
    }

    /**
     * Otherwise registering an address and logging in with the chosen
     * password would tell whether the address already had an account.
     */
    public function testAnUnverifiedAccountLooksLikeAWrongPassword(): void
    {
        $this->createCustomer('pending@test.com', 'password', verified: false);

        $response = $this->login('pending@test.com', 'password');

        self::assertSame(Response::HTTP_UNAUTHORIZED, $response->getStatusCode());
        self::assertSame(['code' => 401, 'message' => 'Invalid credentials.'], $response->toArray(false));
    }

    public function testATokenOfAnOlderSessionVersionIsRefused(): void
    {
        $customer = $this->createCustomer('c@test.com', 'password');
        $token = $this->tokenFor($customer);
        self::assertSame(Response::HTTP_OK, $this->authedRequest('GET', '/api/customers/me', $token)->getStatusCode());

        $customer->revokeSessions();
        $this->em->flush();

        self::assertSame(Response::HTTP_UNAUTHORIZED, $this->authedRequest('GET', '/api/customers/me', $token)->getStatusCode());
        self::assertSame(Response::HTTP_OK, $this->authedRequest('GET', '/api/customers/me', $this->tokenFor($customer))->getStatusCode());
    }
}
