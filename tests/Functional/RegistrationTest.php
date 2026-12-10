<?php

namespace App\Tests\Functional;

use App\Identity\Domain\Entity\Address;
use App\Identity\Infrastructure\Doctrine\Repository\CustomerRepository;
use Symfony\Component\HttpFoundation\Response;

/**
 * POST /api/register (RegisterCustomerInput -> RegisterCustomer use case).
 */
final class RegistrationTest extends AbstractApiTestCase
{
    private const VALID = [
        'email' => 'new.customer@test.com',
        'password' => 'password123',
        'firstname' => 'New',
        'lastname' => 'Customer',
        'birthDate' => '1990-01-01',
    ];

    /**
     * @param array<string, mixed> $json
     */
    private function register(array $json): \Symfony\Contracts\HttpClient\ResponseInterface
    {
        static::getContainer()->get('cache.rate_limiter')->clear();

        return $this->client->request('POST', '/api/register', [
            'headers' => ['Accept' => 'application/json'],
            'json' => $json,
        ]);
    }

    public function testCustomerCanRegisterWithoutAddress(): void
    {
        $response = $this->register(self::VALID);

        self::assertSame(Response::HTTP_CREATED, $response->getStatusCode());

        $body = $response->toArray();
        self::assertSame(['id', 'email', 'token'], array_keys($body));
        self::assertSame('new.customer@test.com', $body['email']);
        self::assertIsString($body['token']);

        $this->em->clear();
        $customer = static::getContainer()->get(CustomerRepository::class)->findOneBy(['email' => 'new.customer@test.com']);

        self::assertNotNull($customer);
        self::assertSame($body['id'], $customer->getId());
        self::assertSame(['ROLE_CUSTOMER'], $customer->getRoles());
        self::assertNotSame('password123', $customer->getPassword());
        self::assertCount(0, $customer->getAddresses());

        // The returned token authenticates the new customer.
        $me = $this->authedRequest('GET', '/api/customers/me', $body['token']);
        self::assertSame(Response::HTTP_OK, $me->getStatusCode());
        self::assertSame('new.customer@test.com', $me->toArray()['email']);
    }

    public function testEmailIsNormalized(): void
    {
        $response = $this->register(['email' => '  Mixed.Case@Test.COM '] + self::VALID);

        self::assertSame(Response::HTTP_CREATED, $response->getStatusCode());
        self::assertSame('mixed.case@test.com', $response->toArray()['email']);
    }

    public function testCustomerCanRegisterWithEmbeddedAddress(): void
    {
        $response = $this->register(self::VALID + [
            'address' => ['number' => '12', 'street' => 'Rue de la Paix', 'city' => 'Paris', 'country' => 'FR', 'complement' => 'Bat A'],
        ]);

        self::assertSame(Response::HTTP_CREATED, $response->getStatusCode());

        $this->em->clear();
        $customer = static::getContainer()->get(CustomerRepository::class)->findOneBy(['email' => 'new.customer@test.com']);
        self::assertCount(1, $customer->getAddresses());

        $address = $customer->getPrimaryAddress();
        self::assertSame('12', $address->getNumber());
        self::assertSame('Rue de la Paix', $address->getStreet());
        self::assertSame('Paris', $address->getCity());
        self::assertSame('FR', $address->getCountry());
        self::assertSame('Bat A', $address->getComplement());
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

        $this->em->clear();
        self::assertNull(static::getContainer()->get(CustomerRepository::class)->findOneBy(['email' => 'new.customer@test.com']));
        self::assertSame('owner@test.com', $this->em->find(Address::class, $addressId)->getCustomer()->getEmail());
    }

    public function testValidationErrorsAreReportedPerField(): void
    {
        $response = $this->register(['password' => 'short', 'email' => 'bad-email']);

        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $response->getStatusCode());
        $fields = array_column($response->toArray(false)['violations'], 'propertyPath');
        sort($fields);
        self::assertSame(['birthDate', 'email', 'firstname', 'lastname', 'password'], $fields);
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
        $this->createCustomer('existing@test.com', 'password123');

        $cases = [
            'missing fields' => [['password' => 'password123'], Response::HTTP_UNPROCESSABLE_ENTITY],
            'bad email' => [['email' => 'bad-email'] + self::VALID, Response::HTTP_UNPROCESSABLE_ENTITY],
            'short password' => [['password' => 'short'] + self::VALID, Response::HTTP_UNPROCESSABLE_ENTITY],
            'whitespace name' => [['firstname' => '   '] + self::VALID, Response::HTTP_UNPROCESSABLE_ENTITY],
            'too long name' => [['firstname' => str_repeat('a', 256)] + self::VALID, Response::HTTP_UNPROCESSABLE_ENTITY],
            'bad date' => [['birthDate' => 'bad-date'] + self::VALID, Response::HTTP_BAD_REQUEST],
            'duplicate email' => [['email' => 'existing@test.com'] + self::VALID, Response::HTTP_CONFLICT],
            'duplicate email, other case' => [['email' => ' EXISTING@test.com'] + self::VALID, Response::HTTP_CONFLICT],
        ];

        foreach ($cases as $label => [$json, $expectedStatus]) {
            self::assertSame($expectedStatus, $this->register($json)->getStatusCode(), $label);
        }
    }

    public function testDuplicateEmailMessage(): void
    {
        $this->createCustomer('existing@test.com', 'password123');

        $response = $this->register(['email' => 'existing@test.com'] + self::VALID);

        self::assertSame(Response::HTTP_CONFLICT, $response->getStatusCode());
        self::assertSame('An account already exists with this email.', $response->toArray(false)['detail']);
    }
}
