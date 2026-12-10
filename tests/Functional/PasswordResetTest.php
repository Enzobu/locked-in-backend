<?php

namespace App\Tests\Functional;

use App\Identity\Domain\Entity\AccountToken;
use App\Identity\Domain\Entity\Customer;
use Symfony\Component\HttpFoundation\Response;

/**
 * Forgotten password and reset by email (#63), customers and back office.
 */
final class PasswordResetTest extends AbstractApiTestCase
{
    private const CUSTOMER_MESSAGE = ['message' => 'If this address has an account, an email has been sent to it with a link to choose a new password.'];

    private function forgot(string $email, string $prefix = '/api'): \Symfony\Contracts\HttpClient\ResponseInterface
    {
        return $this->client->request('POST', $prefix.'/password/forgot', ['headers' => ['Accept' => 'application/json'], 'json' => ['email' => $email]]);
    }

    private function reset(string $token, string $password = 'brand-new-password', string $prefix = '/api'): \Symfony\Contracts\HttpClient\ResponseInterface
    {
        return $this->client->request('POST', $prefix.'/password/reset', ['json' => ['token' => $token, 'password' => $password]]);
    }

    private function login(string $email, string $password, string $path = '/api/login'): int
    {
        return $this->client->request('POST', $path, ['json' => ['email' => $email, 'password' => $password]])->getStatusCode();
    }

    public function testTheAnswerIsTheSameWhetherTheAccountExistsOrNot(): void
    {
        $this->createCustomer('known@test.com');

        $known = $this->forgot('known@test.com');
        $unknown = $this->forgot('unknown@test.com');

        self::assertSame(Response::HTTP_ACCEPTED, $known->getStatusCode());
        self::assertSame(Response::HTTP_ACCEPTED, $unknown->getStatusCode());
        self::assertSame(self::CUSTOMER_MESSAGE, $known->toArray());
        self::assertSame(self::CUSTOMER_MESSAGE, $unknown->toArray());

        self::assertCount(1, $this->sentEmails());
        $email = $this->lastEmailTo('known@test.com');
        self::assertSame('password_reset', self::emailType($email));
        self::assertStringContainsString('lockedin://app/reset-password?token=', (string) $email->getHtmlBody());
    }

    public function testACustomerResetsItsPassword(): void
    {
        $customer = $this->createCustomer('known@test.com', 'old-password');
        $oldToken = $this->tokenFor($customer);

        $this->forgot('Known@test.com');
        $token = self::tokenInEmail($this->lastEmailTo('known@test.com'));

        // Only the hash is stored.
        $stored = $this->em->getRepository(AccountToken::class)->findAll();
        self::assertCount(1, $stored);
        self::assertSame(hash('sha256', $token), $stored[0]->getTokenHash());

        $response = $this->reset($token);
        self::assertSame(Response::HTTP_NO_CONTENT, $response->getStatusCode());

        self::assertSame(Response::HTTP_OK, $this->login('known@test.com', 'brand-new-password'));
        self::assertSame(Response::HTTP_UNAUTHORIZED, $this->login('known@test.com', 'old-password'));
        self::assertSame(Response::HTTP_UNAUTHORIZED, $this->authedRequest('GET', '/api/customers/me', $oldToken)->getStatusCode(), 'the sessions are revoked');
        self::assertSame('password_changed', self::emailType($this->lastEmailTo('known@test.com')));

        // Single use.
        self::assertSame(Response::HTTP_BAD_REQUEST, $this->reset($token, 'another-password')->getStatusCode());
        self::assertSame(0, $this->em->getRepository(AccountToken::class)->count([]));
    }

    /**
     * The reset link proves the address: an account that was never confirmed
     * can log in afterwards. This is also the way out for the owner of an
     * address someone else pre-registered.
     */
    public function testAResetVerifiesTheEmailAddress(): void
    {
        $this->createCustomer('pending@test.com', 'old-password', verified: false);

        $this->forgot('pending@test.com');
        $this->reset(self::tokenInEmail($this->lastEmailTo('pending@test.com')));

        self::assertSame(Response::HTTP_OK, $this->login('pending@test.com', 'brand-new-password'));
    }

    public function testAnExpiredLinkIsRefused(): void
    {
        $this->createCustomer('known@test.com', 'old-password');
        $this->forgot('known@test.com');
        $token = self::tokenInEmail($this->lastEmailTo('known@test.com'));

        $this->em->getConnection()->executeStatement('UPDATE account_token SET expires_at = ?', [(new \DateTimeImmutable('-1 second'))->format('Y-m-d H:i:s')]);

        $response = $this->reset($token);
        self::assertSame(Response::HTTP_BAD_REQUEST, $response->getStatusCode());
        self::assertSame('This link is invalid or has expired. Please request a new one.', $response->toArray(false)['detail']);
        self::assertSame(Response::HTTP_OK, $this->login('known@test.com', 'old-password'));
    }

    public function testOnlyTheLastLinkWorks(): void
    {
        $this->createCustomer('known@test.com', 'old-password');
        $this->forgot('known@test.com');
        $first = self::tokenInEmail($this->lastEmailTo('known@test.com'));
        $this->forgot('known@test.com');
        $second = self::tokenInEmail($this->lastEmailTo('known@test.com'));

        self::assertSame(Response::HTTP_BAD_REQUEST, $this->reset($first)->getStatusCode());
        self::assertSame(Response::HTTP_NO_CONTENT, $this->reset($second)->getStatusCode());
    }

    public function testTheNewPasswordIsValidated(): void
    {
        $this->createCustomer('known@test.com', 'old-password');
        $this->forgot('known@test.com');
        $token = self::tokenInEmail($this->lastEmailTo('known@test.com'));

        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $this->reset($token, 'short')->getStatusCode());
        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $this->client->request('POST', '/api/password/reset', ['json' => ['password' => 'brand-new-password']])->getStatusCode());
        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $this->forgot('not-an-email')->getStatusCode());

        // The token was not used by the invalid attempt.
        self::assertSame(Response::HTTP_NO_CONTENT, $this->reset($token)->getStatusCode());
    }

    public function testADeactivatedAccountReceivesNothing(): void
    {
        $customer = $this->createCustomer('off@test.com');
        $customer->softDelete();
        $this->em->flush();

        self::assertSame(Response::HTTP_ACCEPTED, $this->forgot('off@test.com')->getStatusCode());
        self::assertSame([], $this->sentEmails());
    }

    public function testEmailsToOneAddressAreCapped(): void
    {
        $this->createCustomer('known@test.com');

        for ($i = 1; $i <= 4; ++$i) {
            self::assertSame(Response::HTTP_ACCEPTED, $this->forgot('known@test.com')->getStatusCode());
        }

        // 3 per hour and per address; the answer does not change.
        self::assertCount(3, $this->sentEmails('known@test.com'));
    }

    public function testABackOfficeUserResetsItsPassword(): void
    {
        $user = $this->createBackOfficeUser('operator@test.com', 'old-password');
        $oldToken = $this->tokenFor($user);
        $this->createCustomer('operator@test.com', 'customer-password');

        $response = $this->forgot('operator@test.com', '/api/admin');
        self::assertSame(Response::HTTP_ACCEPTED, $response->getStatusCode());

        $email = $this->lastEmailTo('operator@test.com');
        self::assertSame('password_reset', self::emailType($email));
        self::assertStringContainsString('http://localhost:5173/reset-password?token=', (string) $email->getHtmlBody());
        $token = self::tokenInEmail($email);

        // A back-office token does not work on the customer endpoint.
        self::assertSame(Response::HTTP_BAD_REQUEST, $this->reset($token)->getStatusCode());

        $this->client->request('POST', '/api/admin/password/forgot', ['json' => ['email' => 'operator@test.com']]);
        $token = self::tokenInEmail($this->lastEmailTo('operator@test.com'));
        self::assertSame(Response::HTTP_NO_CONTENT, $this->reset($token, prefix: '/api/admin')->getStatusCode());

        self::assertSame(Response::HTTP_OK, $this->login('operator@test.com', 'brand-new-password', '/api/admin/login'));
        self::assertSame(Response::HTTP_UNAUTHORIZED, $this->authedRequest('GET', '/api/admin/me', $oldToken)->getStatusCode());
        // The customer account with the same address is untouched.
        self::assertSame(Response::HTTP_OK, $this->login('operator@test.com', 'customer-password'));
    }

    public function testTheEmailIsInTheLanguageOfTheCustomer(): void
    {
        $customer = $this->createCustomer('known@test.com');
        $customer->setLocale('en');
        $this->em->flush();

        $this->forgot('known@test.com');

        $email = $this->lastEmailTo('known@test.com');
        self::assertSame('Reset your Locked In password', $email->getSubject());
        self::assertStringContainsString('Hello Test,', (string) $email->getHtmlBody());
        self::assertStringContainsString('lang="en"', (string) $email->getHtmlBody());
        self::assertStringContainsString('This link is valid for 1 hour', (string) $email->getTextBody());
        self::assertNotNull($email->getFrom()[0] ?? null);
        self::assertSame('no-reply@locked-in.local', $email->getFrom()[0]->getAddress());
    }

    public function testEveryLanguageHasEveryText(): void
    {
        $translator = static::getContainer()->get('translator');
        $catalogue = static fn (string $locale): array => $translator->getCatalogue($locale)->all('emails');

        $reference = array_keys($catalogue('fr'));
        self::assertNotEmpty($reference);
        foreach (Customer::LOCALES as $locale) {
            $keys = array_keys($catalogue($locale));
            sort($keys);
            $expected = $reference;
            sort($expected);
            self::assertSame($expected, $keys, $locale);
        }
    }
}
