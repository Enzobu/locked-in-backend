<?php

namespace App\Tests\Functional;

use App\Identity\Application\Legal\LegalTerms;
use App\Identity\Domain\Entity\Address;
use App\Identity\Infrastructure\Doctrine\Repository\CustomerRepository;
use Symfony\Component\HttpFoundation\Response;

/**
 * POST /api/register (RegisterCustomerInput -> RegisterCustomer use case),
 * then POST /api/register/verify with the emailed link (#62).
 */
final class RegistrationTest extends AbstractApiTestCase
{
    private const VALID = [
        'email' => 'new.customer@test.com',
        'password' => 'password123',
        'firstname' => 'New',
        'lastname' => 'Customer',
    ];

    private const ACCEPTED = ['message' => 'Check your mailbox: an email has been sent to confirm your address.'];

    /**
     * @param array<string, mixed>  $json
     * @param array<string, string> $headers
     */
    private function register(array $json, array $headers = []): \Symfony\Contracts\HttpClient\ResponseInterface
    {
        static::getContainer()->get('cache.rate_limiter')->clear();
        // The app sends the versions of the legal documents it displayed (#92).
        if (!array_key_exists('acceptedLegalVersions', $json)) {
            $json['acceptedLegalVersions'] = $this->currentLegalVersions();
        }

        return $this->client->request('POST', '/api/register', [
            'headers' => ['Accept' => 'application/json'] + $headers,
            'json' => $json,
        ]);
    }

    private function verify(string $token): \Symfony\Contracts\HttpClient\ResponseInterface
    {
        return $this->client->request('POST', '/api/register/verify', ['headers' => ['Accept' => 'application/json'], 'json' => ['token' => $token]]);
    }

    private function login(string $email, string $password): \Symfony\Contracts\HttpClient\ResponseInterface
    {
        return $this->client->request('POST', '/api/login', ['json' => ['email' => $email, 'password' => $password]]);
    }

    private function customer(string $email = 'new.customer@test.com'): ?\App\Identity\Domain\Entity\Customer
    {
        $this->em->clear();

        return static::getContainer()->get(CustomerRepository::class)->findOneBy(['email' => $email]);
    }

    public function testRegistrationCreatesAnUnverifiedAccountAndEmailsAConfirmationLink(): void
    {
        $response = $this->register(self::VALID);

        self::assertSame(Response::HTTP_ACCEPTED, $response->getStatusCode());
        self::assertSame(self::ACCEPTED, $response->toArray());

        $customer = $this->customer();
        self::assertNotNull($customer);
        self::assertSame(['ROLE_CUSTOMER'], $customer->getRoles());
        self::assertNotSame('password123', $customer->getPassword());
        self::assertCount(0, $customer->getAddresses());
        self::assertNull($customer->getBirthDate(), 'birthDate is optional (#60)');
        self::assertFalse($customer->isEmailVerified());

        $email = $this->lastEmailTo('new.customer@test.com');
        self::assertSame('verify_email', self::emailType($email));
        self::assertStringContainsString('lockedin://app/verify-email?token=', (string) $email->getHtmlBody());

        // Not usable before the address is confirmed: same answer as a wrong password.
        $login = $this->login('new.customer@test.com', 'password123');
        self::assertSame(Response::HTTP_UNAUTHORIZED, $login->getStatusCode());
        self::assertSame(['code' => 401, 'message' => 'Invalid credentials.'], $login->toArray(false));
    }

    public function testTheConfirmationLinkVerifiesTheAccountAndLogsIn(): void
    {
        $this->register(self::VALID);
        $token = self::tokenInEmail($this->lastEmailTo('new.customer@test.com'));

        $response = $this->verify($token);
        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        $body = $response->toArray();
        self::assertSame(['token', 'refreshToken'], array_keys($body));

        $me = $this->authedRequest('GET', '/api/customers/me', $body['token']);
        self::assertSame(Response::HTTP_OK, $me->getStatusCode());
        self::assertSame('new.customer@test.com', $me->toArray()['email']);

        self::assertTrue($this->customer()->isEmailVerified());
        self::assertSame(Response::HTTP_OK, $this->login('new.customer@test.com', 'password123')->getStatusCode());

        // Single use.
        self::assertSame(Response::HTTP_BAD_REQUEST, $this->verify($token)->getStatusCode());
    }

    public function testAnInvalidConfirmationLinkIsRefused(): void
    {
        $response = $this->verify('not-a-token');

        self::assertSame(Response::HTTP_BAD_REQUEST, $response->getStatusCode());
        self::assertSame('This link is invalid or has expired. Please request a new one.', $response->toArray(false)['detail']);
        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $this->client->request('POST', '/api/register/verify', ['json' => []])->getStatusCode());
    }

    /**
     * #62: the answer does not reveal that the address already has an account.
     * The owner is told by email, and the account is left untouched.
     */
    public function testAnExistingAddressGetsTheSameAnswer(): void
    {
        $this->createCustomer('existing@test.com', 'password123');

        foreach (['existing@test.com', ' EXISTING@test.com'] as $email) {
            $response = $this->register(['email' => $email, 'password' => 'other-password'] + self::VALID);
            self::assertSame(Response::HTTP_ACCEPTED, $response->getStatusCode());
            self::assertSame(self::ACCEPTED, $response->toArray());
        }

        $owner = $this->customer('existing@test.com');
        self::assertSame('Test', $owner->getFirstname());
        self::assertSame(Response::HTTP_OK, $this->login('existing@test.com', 'password123')->getStatusCode());
        self::assertSame(Response::HTTP_UNAUTHORIZED, $this->login('existing@test.com', 'other-password')->getStatusCode());

        $email = $this->lastEmailTo('existing@test.com');
        self::assertSame('account_exists', self::emailType($email));
        self::assertStringContainsString('lockedin://app/reset-password?token=', (string) $email->getHtmlBody());
    }

    public function testANewConfirmationLinkCanBeRequested(): void
    {
        $this->register(self::VALID);
        $first = self::tokenInEmail($this->lastEmailTo('new.customer@test.com'));

        $resend = fn (string $email) => $this->client->request('POST', '/api/register/resend-verification', ['headers' => ['Accept' => 'application/json'], 'json' => ['email' => $email]]);
        $expected = ['message' => 'If this address has an account waiting for confirmation, a new link has been sent to it.'];

        $response = $resend('new.customer@test.com');
        self::assertSame(Response::HTTP_ACCEPTED, $response->getStatusCode());
        self::assertSame($expected, $response->toArray());
        self::assertSame($expected, $resend('nobody@test.com')->toArray());
        self::assertCount(2, $this->sentEmails('new.customer@test.com'));
        self::assertCount(0, $this->sentEmails('nobody@test.com'));

        $second = self::tokenInEmail($this->lastEmailTo('new.customer@test.com'));
        self::assertSame(Response::HTTP_BAD_REQUEST, $this->verify($first)->getStatusCode(), 'the previous link stops working');
        self::assertSame(Response::HTTP_OK, $this->verify($second)->getStatusCode());
    }

    public function testEmailIsNormalized(): void
    {
        self::assertSame(Response::HTTP_ACCEPTED, $this->register(['email' => '  Mixed.Case@Test.COM '] + self::VALID)->getStatusCode());
        self::assertNotNull($this->customer('mixed.case@test.com'));
    }

    public function testCustomerCanRegisterWithEmbeddedAddressAndBirthDate(): void
    {
        $response = $this->register(self::VALID + [
            'birthDate' => '1990-01-01',
            'address' => ['number' => '12', 'street' => 'Rue de la Paix', 'city' => 'Paris', 'country' => 'FR', 'complement' => 'Bat A'],
        ]);

        self::assertSame(Response::HTTP_ACCEPTED, $response->getStatusCode());

        $customer = $this->customer();
        self::assertEquals(new \DateTimeImmutable('1990-01-01'), $customer->getBirthDate());
        self::assertCount(1, $customer->getAddresses());

        $address = $customer->getPrimaryAddress();
        self::assertSame('12', $address->getNumber());
        self::assertSame('Rue de la Paix', $address->getStreet());
        self::assertSame('Paris', $address->getCity());
        self::assertSame('FR', $address->getCountry());
        self::assertSame('Bat A', $address->getComplement());
    }

    public function testTheLanguageOfTheEmailsIsStored(): void
    {
        $this->register(self::VALID + ['locale' => 'it']);
        self::assertSame('it', $this->customer()->getLocale());
        self::assertSame('Benvenuto su Locked In: conferma il tuo indirizzo email', $this->lastEmailTo('new.customer@test.com')->getSubject());

        $this->register(['email' => 'de@test.com'] + self::VALID, ['Accept-Language' => 'de-CH, de;q=0.9, en;q=0.5']);
        self::assertSame('de', $this->customer('de@test.com')->getLocale(), 'defaults to Accept-Language');

        $this->register(['email' => 'es@test.com'] + self::VALID, ['Accept-Language' => 'es']);
        self::assertSame('fr', $this->customer('es@test.com')->getLocale(), 'then French');
    }

    /**
     * #60: an existing address can no longer be attached (and stolen) by reference.
     */
    public function testExistingAddressCannotBeReferenced(): void
    {
        $owner = $this->createCustomer('owner@test.com');
        $address = (new Address())->setNumber('1')->setStreet('Main')->setCity('Paris')->setCountry('FR');
        $owner->addAddress($address);
        $this->em->flush();
        $addressId = $address->getId();

        foreach (['/api/addresses/'.$addressId, $addressId] as $reference) {
            $status = $this->register(self::VALID + ['address' => $reference])->getStatusCode();
            self::assertContains($status, [Response::HTTP_BAD_REQUEST, Response::HTTP_UNPROCESSABLE_ENTITY], 'reference '.var_export($reference, true));
        }

        self::assertNull($this->customer());
        self::assertSame('owner@test.com', $this->em->find(Address::class, $addressId)->getCustomer()->getEmail());
    }

    public function testValidationErrorsAreReportedPerField(): void
    {
        $response = $this->register(['password' => 'short', 'email' => 'bad-email']);

        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $response->getStatusCode());
        $fields = array_column($response->toArray(false)['violations'], 'propertyPath');
        sort($fields);
        self::assertSame(['email', 'firstname', 'lastname', 'password'], $fields);
    }

    /**
     * #92: the current version of every legal document must be accepted.
     */
    public function testTheLegalDocumentsInForceMustBeAccepted(): void
    {
        $missing = $this->register(self::VALID + ['acceptedLegalVersions' => null]);
        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $missing->getStatusCode());
        self::assertSame(['acceptedLegalVersions'], array_column($missing->toArray(false)['violations'], 'propertyPath'));

        $outdated = $this->register(self::VALID + ['acceptedLegalVersions' => ['terms_of_service' => '2000-01-01'] + $this->currentLegalVersions()]);
        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $outdated->getStatusCode());
        self::assertStringContainsString('terms_of_service', $outdated->toArray(false)['detail']);

        self::assertNull($this->customer());
    }

    public function testTheAcceptancesAreRecordedWithTheAccount(): void
    {
        self::assertSame(Response::HTTP_ACCEPTED, $this->register(self::VALID)->getStatusCode());

        $acceptances = static::getContainer()->get(LegalTerms::class)->status($this->customer() ?? self::fail("The account must be created."));
        self::assertCount(3, $acceptances);
        foreach ($acceptances as $status) {
            self::assertTrue($status->isUpToDate());
        }
    }

    public function testEmbeddedAddressIsValidated(): void
    {
        $response = $this->register(self::VALID + ['address' => ['city' => 'Paris']]);

        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $response->getStatusCode());
        $fields = array_column($response->toArray(false)['violations'], 'propertyPath');
        sort($fields);
        self::assertSame(['address.country', 'address.street'], $fields);
    }

    public function testRegistrationErrors(): void
    {
        $cases = [
            'missing fields' => [['password' => 'password123'], Response::HTTP_UNPROCESSABLE_ENTITY],
            'bad email' => [['email' => 'bad-email'] + self::VALID, Response::HTTP_UNPROCESSABLE_ENTITY],
            'short password' => [['password' => 'short'] + self::VALID, Response::HTTP_UNPROCESSABLE_ENTITY],
            'too long password' => [['password' => str_repeat('a', 4097)] + self::VALID, Response::HTTP_UNPROCESSABLE_ENTITY],
            'whitespace name' => [['firstname' => '   '] + self::VALID, Response::HTTP_UNPROCESSABLE_ENTITY],
            'too long name' => [['firstname' => str_repeat('a', 256)] + self::VALID, Response::HTTP_UNPROCESSABLE_ENTITY],
            'bad date' => [['birthDate' => 'bad-date'] + self::VALID, Response::HTTP_UNPROCESSABLE_ENTITY],
            'future birth date' => [['birthDate' => (new \DateTimeImmutable('+1 day'))->format('Y-m-d')] + self::VALID, Response::HTTP_UNPROCESSABLE_ENTITY],
            'implausible birth date' => [['birthDate' => '1899-12-31'] + self::VALID, Response::HTTP_UNPROCESSABLE_ENTITY],
            'unsupported locale' => [['locale' => 'es'] + self::VALID, Response::HTTP_UNPROCESSABLE_ENTITY],
        ];

        foreach ($cases as $label => [$json, $expectedStatus]) {
            self::assertSame($expectedStatus, $this->register($json)->getStatusCode(), $label);
        }

        self::assertNull($this->customer());
    }
}
