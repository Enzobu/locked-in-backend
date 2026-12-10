<?php

namespace App\Tests\Functional;

use App\Identity\Infrastructure\Security\JwtAccountTypeListener;
use Lexik\Bundle\JWTAuthenticationBundle\Encoder\JWTEncoderInterface;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use Symfony\Component\HttpFoundation\Response;

/**
 * Admin API authentication (#107): JWT login for back-office users on the
 * dedicated api_admin firewalls, and isolation from the customer API.
 */
final class AdminAuthenticationTest extends AbstractApiTestCase
{
    public function testBackOfficeUserCanLogIn(): void
    {
        $this->createBackOfficeUser('operator@test.com', 'password');

        $response = $this->client->request('POST', '/api/admin/login', [
            'json' => ['email' => 'operator@test.com', 'password' => 'password'],
        ]);

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        $token = $response->toArray()['token'] ?? null;
        self::assertIsString($token);

        $payload = static::getContainer()->get(JWTTokenManagerInterface::class)->parse($token);
        self::assertSame('operator@test.com', $payload['username']);
        self::assertSame(JwtAccountTypeListener::BACK_OFFICE, $payload[JwtAccountTypeListener::CLAIM]);

        self::assertSame(Response::HTTP_OK, $this->authedRequest('GET', '/api/admin/me', $token)->getStatusCode());
    }

    public function testCustomerTokensCarryTheCustomerAccountType(): void
    {
        $this->createCustomer('customer@test.com', 'password');

        $token = $this->client->request('POST', '/api/login', [
            'json' => ['email' => 'customer@test.com', 'password' => 'password'],
        ])->toArray()['token'];

        $payload = static::getContainer()->get(JWTTokenManagerInterface::class)->parse($token);
        self::assertSame(JwtAccountTypeListener::CUSTOMER, $payload[JwtAccountTypeListener::CLAIM]);
    }

    public function testLoginWithWrongPasswordIsRejected(): void
    {
        $this->createBackOfficeUser('operator@test.com', 'password');

        $response = $this->client->request('POST', '/api/admin/login', [
            'json' => ['email' => 'operator@test.com', 'password' => 'wrong-password'],
        ]);

        self::assertSame(Response::HTTP_UNAUTHORIZED, $response->getStatusCode());
    }

    public function testDisabledBackOfficeUserCannotLogIn(): void
    {
        $this->createBackOfficeUser('disabled@test.com', 'password', deleted: true);

        $response = $this->client->request('POST', '/api/admin/login', [
            'json' => ['email' => 'disabled@test.com', 'password' => 'password'],
        ]);

        self::assertSame(Response::HTTP_UNAUTHORIZED, $response->getStatusCode());
    }

    public function testCustomerCredentialsAreRejectedByTheAdminLogin(): void
    {
        $this->createCustomer('customer@test.com', 'password');

        $response = $this->client->request('POST', '/api/admin/login', [
            'json' => ['email' => 'customer@test.com', 'password' => 'password'],
        ]);

        self::assertSame(Response::HTTP_UNAUTHORIZED, $response->getStatusCode());
    }

    public function testBackOfficeCredentialsAreRejectedByTheCustomerLogin(): void
    {
        $this->createBackOfficeUser('operator@test.com', 'password');

        $response = $this->client->request('POST', '/api/login', [
            'json' => ['email' => 'operator@test.com', 'password' => 'password'],
        ]);

        self::assertSame(Response::HTTP_UNAUTHORIZED, $response->getStatusCode());
    }

    public function testMeReturnsIdentityEffectiveRolesAndCompanyOfAnAdmin(): void
    {
        $admin = $this->createBackOfficeUser('admin@test.com', 'password', ['ROLE_ADMIN']);

        // Plain JSON is the default format, as for the customer API.
        $response = $this->client->request('GET', '/api/admin/me', [
            'headers' => ['Authorization' => 'Bearer '.$this->tokenFor($admin), 'Accept' => '*/*'],
        ]);

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertStringStartsWith('application/json', $response->getHeaders()['content-type'][0]);
        self::assertSame([
            'id' => $admin->getId(),
            'email' => 'admin@test.com',
            'firstname' => 'Test',
            'lastname' => 'Operator',
            'roles' => ['ROLE_ADMIN', 'ROLE_OPERATOR', 'ROLE_USER'],
            'company' => [
                'id' => $admin->getCompany()->getId(),
                'name' => $admin->getCompany()->getName(),
            ],
        ], $response->toArray());
    }

    public function testEveryBackOfficeUserIsAtLeastAnOperator(): void
    {
        // Accounts created before the role hierarchy carry ROLE_USER or no role.
        foreach ([[], ['ROLE_USER'], ['ROLE_OPERATOR']] as $i => $storedRoles) {
            $user = $this->createBackOfficeUser(sprintf('operator%d@test.com', $i), 'password', $storedRoles);

            $response = $this->authedRequest('GET', '/api/admin/me', $this->tokenFor($user));

            self::assertSame(Response::HTTP_OK, $response->getStatusCode());
            self::assertSame(['ROLE_OPERATOR', 'ROLE_USER'], $response->toArray()['roles']);
        }
    }

    public function testAdminApiRequiresAToken(): void
    {
        self::assertSame(Response::HTTP_UNAUTHORIZED, $this->client->request('GET', '/api/admin/me')->getStatusCode());
    }

    public function testCustomerTokenIsRejectedOnTheAdminApi(): void
    {
        $customer = $this->createCustomer('customer@test.com', 'password');

        $response = $this->authedRequest('GET', '/api/admin/me', $this->tokenFor($customer));

        self::assertSame(Response::HTTP_UNAUTHORIZED, $response->getStatusCode());
    }

    public function testCustomerTokenIsRejectedOnTheAdminApiEvenWhenTheEmailIsAlsoABackOfficeUser(): void
    {
        // Same signing key, same identifier claim: only the account type claim
        // tells the two tokens apart.
        $customer = $this->createCustomer('shared@test.com', 'password');
        $this->createBackOfficeUser('shared@test.com', 'password', ['ROLE_ADMIN']);

        $response = $this->authedRequest('GET', '/api/admin/me', $this->tokenFor($customer));

        self::assertSame(Response::HTTP_UNAUTHORIZED, $response->getStatusCode());
    }

    public function testBackOfficeTokenIsRejectedOnTheCustomerApi(): void
    {
        $admin = $this->createBackOfficeUser('admin@test.com', 'password', ['ROLE_ADMIN']);
        $token = $this->tokenFor($admin);

        foreach (['/api/customers/me', '/api/reservations'] as $url) {
            self::assertSame(Response::HTTP_UNAUTHORIZED, $this->authedRequest('GET', $url, $token)->getStatusCode(), $url);
        }
    }

    public function testBackOfficeTokenIsRejectedOnTheCustomerApiEvenWhenTheEmailIsAlsoACustomer(): void
    {
        $this->createCustomer('shared@test.com', 'password');
        $admin = $this->createBackOfficeUser('shared@test.com', 'password', ['ROLE_ADMIN']);

        $response = $this->authedRequest('GET', '/api/customers/me', $this->tokenFor($admin));

        self::assertSame(Response::HTTP_UNAUTHORIZED, $response->getStatusCode());
    }

    public function testTokenWithoutAccountTypeIsRejectedOnTheAdminApi(): void
    {
        // Tokens issued before the claim existed were all customer tokens.
        $this->createBackOfficeUser('shared@test.com', 'password', ['ROLE_ADMIN']);
        $this->createCustomer('shared@test.com', 'password');

        $response = $this->authedRequest('GET', '/api/admin/me', $this->legacyTokenFor('shared@test.com'));

        self::assertSame(Response::HTTP_UNAUTHORIZED, $response->getStatusCode());
    }

    public function testLegacyCustomerTokenWithoutAccountTypeIsStillAccepted(): void
    {
        $this->createCustomer('customer@test.com', 'password');

        $response = $this->authedRequest('GET', '/api/customers/me', $this->legacyTokenFor('customer@test.com'));

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
    }

    public function testDisabledBackOfficeUserTokenIsRejected(): void
    {
        $user = $this->createBackOfficeUser('operator@test.com', 'password');
        $token = $this->tokenFor($user);

        $user->setIsDeleted(true);
        $this->em->flush();
        $this->em->clear();

        self::assertSame(Response::HTTP_UNAUTHORIZED, $this->authedRequest('GET', '/api/admin/me', $token)->getStatusCode());
    }

    public function testBackOfficeTokenDoesNotOpenTheTwigBackOffice(): void
    {
        // The Twig back office keeps its session-based form login (firewall main).
        $admin = $this->createBackOfficeUser('admin@test.com', 'password', ['ROLE_ADMIN']);

        $response = $this->authedRequest('GET', '/admin', $this->tokenFor($admin));

        self::assertSame(Response::HTTP_FOUND, $response->getStatusCode());
        self::assertStringEndsWith('/admin/login', $response->getHeaders(false)['location'][0]);
    }

    public function testTwigBackOfficeFormLoginStillWorks(): void
    {
        $this->createBackOfficeUser('admin@test.com', 'password', ['ROLE_ADMIN']);
        $kernelBrowser = $this->client->getKernelBrowser();
        $kernelBrowser->followRedirects(false);

        $crawler = $kernelBrowser->request('GET', '/admin/login');
        self::assertSame(Response::HTTP_OK, $kernelBrowser->getResponse()->getStatusCode());

        $form = $crawler->filter('form')->form([
            '_username' => 'admin@test.com',
            '_password' => 'password',
        ]);
        $kernelBrowser->submit($form);

        self::assertSame(Response::HTTP_FOUND, $kernelBrowser->getResponse()->getStatusCode());
        self::assertStringEndsWith('/admin', (string) $kernelBrowser->getResponse()->headers->get('Location'));

        $kernelBrowser->request('GET', '/admin');
        self::assertSame(Response::HTTP_OK, $kernelBrowser->getResponse()->getStatusCode());
    }

    public function testCorsAllowsTheConfiguredBackOfficeOriginOnly(): void
    {
        $preflight = fn (string $origin) => $this->client->request('OPTIONS', '/api/admin/me', ['headers' => [
            'Origin' => $origin,
            'Access-Control-Request-Method' => 'GET',
            'Access-Control-Request-Headers' => 'authorization',
        ]])->getHeaders(false);

        $allowed = $preflight('http://localhost:3000');
        self::assertSame('http://localhost:3000', $allowed['access-control-allow-origin'][0] ?? null);

        $denied = $preflight('https://evil.example');
        self::assertArrayNotHasKey('access-control-allow-origin', $denied);
    }

    private function legacyTokenFor(string $email): string
    {
        return static::getContainer()->get(JWTEncoderInterface::class)->encode([
            'username' => $email,
            'roles' => ['ROLE_CUSTOMER'],
            'iat' => time(),
            'exp' => time() + 3600,
        ]);
    }
}
