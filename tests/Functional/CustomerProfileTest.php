<?php

namespace App\Tests\Functional;

use App\Identity\Domain\Entity\Address;
use App\Identity\Domain\Entity\Customer;
use Symfony\Component\HttpFoundation\Response;

/**
 * GET /api/customers/me and PATCH /api/customers
 * (CurrentCustomerProvider, UpdateCustomerProfileProcessor -> UpdateCustomerProfile).
 */
final class CustomerProfileTest extends AbstractApiTestCase
{
    /**
     * @param array<string, mixed> $json
     */
    private function patchProfile(string $token, array $json, string $contentType = 'application/json'): \Symfony\Contracts\HttpClient\ResponseInterface
    {
        return $this->client->request('PATCH', '/api/customers', [
            'headers' => [
                'Authorization' => 'Bearer '.$token,
                'Accept' => 'application/json',
                'Content-Type' => $contentType,
            ],
            'body' => json_encode($json, \JSON_THROW_ON_ERROR),
        ]);
    }

    private function me(string $token): \Symfony\Contracts\HttpClient\ResponseInterface
    {
        return $this->client->request('GET', '/api/customers/me', [
            'headers' => ['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json'],
        ]);
    }

    public function testMeReturnsTheProfileOfTheAuthenticatedCustomer(): void
    {
        $customer = $this->createCustomer('profile@test.com', 'password');
        $customer->addAddress((new Address())->setStreet('Rue Test')->setCity('Paris')->setCountry('FR'));
        $this->em->flush();
        $this->createCustomer('other@test.com', 'password');

        $response = $this->me($this->tokenFor($customer));

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        $body = $response->toArray();
        self::assertSame(
            ['id', 'email', 'firstname', 'lastname', 'birthDate', 'locale', 'roles', 'createdAt', 'updatedAt', 'addresses'],
            array_keys($body),
        );
        self::assertSame($customer->getId(), $body['id']);
        self::assertSame('profile@test.com', $body['email']);
        self::assertSame('1990-01-01T00:00:00+00:00', $body['birthDate']);
        self::assertSame(['ROLE_CUSTOMER'], $body['roles']);
        self::assertSame(
            [['id' => $customer->getPrimaryAddress()->getId(), 'number' => null, 'street' => 'Rue Test', 'city' => 'Paris', 'country' => 'FR', 'complement' => null]],
            $body['addresses'],
        );
    }

    public function testPlainJsonIsTheDefaultFormat(): void
    {
        $token = $this->tokenFor($this->createCustomer('profile@test.com', 'password'));

        $response = $this->client->request('GET', '/api/customers/me', [
            'headers' => ['Authorization' => 'Bearer '.$token, 'Accept' => '*/*'],
        ]);

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertStringStartsWith('application/json', $response->getHeaders()['content-type'][0]);
        self::assertArrayNotHasKey('@context', $response->toArray());

        $jsonLd = $this->client->request('GET', '/api/customers/me', [
            'headers' => ['Authorization' => 'Bearer '.$token, 'Accept' => 'application/ld+json'],
        ]);
        self::assertSame('/api/customers/me', $jsonLd->toArray()['@id']);
    }

    public function testMeRequiresAuthentication(): void
    {
        self::assertSame(Response::HTTP_UNAUTHORIZED, $this->client->request('GET', '/api/customers/me')->getStatusCode());
        self::assertSame(Response::HTTP_UNAUTHORIZED, $this->client->request('PATCH', '/api/customers', ['json' => ['firstname' => 'X']])->getStatusCode());
    }

    public function testCustomerCanUpdateProfile(): void
    {
        $customer = $this->createCustomer('profile@test.com', 'password');
        $token = $this->tokenFor($customer);

        $response = $this->patchProfile($token, [
            'firstname' => 'Updated',
            'lastname' => 'Profile',
            'email' => ' UPDATED@Example.COM ',
            'birthDate' => '1991-02-03',
            'address' => ['number' => '3', 'street' => 'Rue Test', 'city' => 'Paris', 'country' => 'FR', 'complement' => 'B'],
        ]);

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        $body = $response->toArray();
        self::assertSame('updated@example.com', $body['email']);
        self::assertSame('Updated', $body['firstname']);
        self::assertSame('Profile', $body['lastname']);
        self::assertSame('1991-02-03T00:00:00+00:00', $body['birthDate']);
        self::assertCount(1, $body['addresses']);
        self::assertSame('Rue Test', $body['addresses'][0]['street']);

        $this->em->clear();
        $stored = $this->em->find(Customer::class, $customer->getId());
        self::assertSame('updated@example.com', $stored->getEmail());
        self::assertSame('B', $stored->getPrimaryAddress()->getComplement());
    }

    public function testMergePatchContentTypeIsAccepted(): void
    {
        $token = $this->tokenFor($this->createCustomer('profile@test.com', 'password'));

        $response = $this->patchProfile($token, ['firstname' => 'Merge'], 'application/merge-patch+json');

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertSame('Merge', $response->toArray()['firstname']);
    }

    public function testAbsentAndNullFieldsAreLeftUnchanged(): void
    {
        $customer = $this->createCustomer('profile@test.com', 'password');
        $customer->addAddress((new Address())->setStreet('Kept')->setCity('Paris')->setCountry('FR'));
        $this->em->flush();

        $response = $this->patchProfile($this->tokenFor($customer), ['lastname' => 'Only', 'firstname' => null, 'address' => null]);

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        $body = $response->toArray();
        self::assertSame('Test', $body['firstname']);
        self::assertSame('Only', $body['lastname']);
        self::assertSame('profile@test.com', $body['email']);
        self::assertSame('Kept', $body['addresses'][0]['street']);
    }

    /**
     * #68: API Platform before 4.4 followed dotted keys of an input DTO as
     * property paths (PKSA-jqcy-c6jv-nz7g). A key such as "address.street" is
     * an unknown attribute, not a path into the nested address input.
     */
    public function testDottedKeysAreNotFollowedAsPropertyPaths(): void
    {
        $customer = $this->createCustomer('profile@test.com', 'password');
        $customer->addAddress((new Address())->setStreet('Kept')->setCity('Paris')->setCountry('FR'));
        $this->em->flush();

        $response = $this->patchProfile($this->tokenFor($customer), [
            'lastname' => 'Only',
            'address.street' => 'Injected',
            'address.city' => 'Injected',
            'address.country' => 'FR',
        ]);

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        $body = $response->toArray();
        self::assertSame('Only', $body['lastname']);
        self::assertCount(1, $body['addresses']);
        self::assertSame('Kept', $body['addresses'][0]['street']);
        self::assertSame('Paris', $body['addresses'][0]['city']);
    }

    public function testNewAddressReplacesThePreviousOne(): void
    {
        $customer = $this->createCustomer('profile@test.com', 'password');
        $old = (new Address())->setStreet('Old')->setCity('Paris')->setCountry('FR');
        $customer->addAddress($old);
        $this->em->flush();
        $oldId = $old->getId();

        $response = $this->patchProfile($this->tokenFor($customer), [
            'address' => ['street' => 'New', 'city' => 'Lyon', 'country' => 'FR'],
        ]);

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        $addresses = $response->toArray()['addresses'];
        self::assertCount(1, $addresses);
        self::assertSame('New', $addresses[0]['street']);
        self::assertNotSame($oldId, $addresses[0]['id']);

        $this->em->clear();
        self::assertNull($this->em->find(Address::class, $oldId), 'orphan address is removed');
    }

    /**
     * #60: PATCH can no longer take over another customer's address by reference.
     */
    public function testAnotherCustomersAddressCannotBeReferenced(): void
    {
        $victim = $this->createCustomer('victim@test.com', 'password');
        $address = (new Address())->setStreet('Private')->setCity('Paris')->setCountry('FR');
        $victim->addAddress($address);
        $this->em->flush();
        $addressId = $address->getId();

        $token = $this->tokenFor($this->createCustomer('attacker@test.com', 'password'));

        foreach (['/api/addresses/'.$addressId, $addressId] as $reference) {
            $status = $this->patchProfile($token, ['address' => $reference])->getStatusCode();
            self::assertContains($status, [Response::HTTP_BAD_REQUEST, Response::HTTP_UNPROCESSABLE_ENTITY]);
        }

        $this->em->clear();
        self::assertSame('victim@test.com', $this->em->find(Address::class, $addressId)->getCustomer()->getEmail());
    }

    public function testEmailAlreadyUsedByAnotherCustomerIsRejected(): void
    {
        $this->createCustomer('taken@test.com', 'password');
        $token = $this->tokenFor($this->createCustomer('profile@test.com', 'password'));

        $response = $this->patchProfile($token, ['email' => 'Taken@Test.com']);

        self::assertSame(Response::HTTP_CONFLICT, $response->getStatusCode());
        self::assertSame('An account already exists with this email.', $response->toArray(false)['detail']);
    }

    public function testOwnEmailCanBeResubmitted(): void
    {
        $token = $this->tokenFor($this->createCustomer('profile@test.com', 'password'));

        $response = $this->patchProfile($token, ['email' => ' PROFILE@test.com']);

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertSame('profile@test.com', $response->toArray()['email']);
    }

    public function testProfileUpdateRejectsInvalidPayloads(): void
    {
        $token = $this->tokenFor($this->createCustomer('profile-errors@test.com', 'password'));

        $cases = [
            'bad date' => [['birthDate' => 'not-a-date'], Response::HTTP_BAD_REQUEST],
            'bad email' => [['email' => 'not-an-email'], Response::HTTP_UNPROCESSABLE_ENTITY],
            'blank firstname' => [['firstname' => ''], Response::HTTP_UNPROCESSABLE_ENTITY],
            'whitespace lastname' => [['lastname' => '   '], Response::HTTP_UNPROCESSABLE_ENTITY],
            'too long lastname' => [['lastname' => str_repeat('a', 256)], Response::HTTP_UNPROCESSABLE_ENTITY],
            'incomplete address' => [['address' => ['street' => 'X']], Response::HTTP_UNPROCESSABLE_ENTITY],
        ];

        foreach ($cases as $label => [$json, $expectedStatus]) {
            self::assertSame($expectedStatus, $this->patchProfile($token, $json)->getStatusCode(), $label);
        }

        $this->em->clear();
        $stored = $this->em->getRepository(Customer::class)->findOneBy(['email' => 'profile-errors@test.com']);
        self::assertSame('Test', $stored->getFirstname());
    }

    public function testAnEmailChangeIsNotifiedToThePreviousAddress(): void
    {
        $token = $this->tokenFor($this->createCustomer('before@test.com', 'password'));

        self::assertSame(Response::HTTP_OK, $this->patchProfile($token, ['email' => 'after@test.com'])->getStatusCode());

        $email = $this->lastEmailTo('before@test.com');
        self::assertSame('email_changed', self::emailType($email));
        self::assertStringContainsString('after@test.com', (string) $email->getTextBody());
        self::assertSame([], $this->sentEmails('after@test.com'));
    }

    public function testTheLanguageOfTheEmailsCanBeChanged(): void
    {
        $token = $this->tokenFor($this->createCustomer('profile@test.com', 'password'));

        $response = $this->patchProfile($token, ['locale' => 'de']);
        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertSame('de', $response->toArray()['locale']);

        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $this->patchProfile($token, ['locale' => 'xx'])->getStatusCode());
    }
}
