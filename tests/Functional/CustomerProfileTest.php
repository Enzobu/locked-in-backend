<?php

namespace App\Tests\Functional;

use App\Identity\Domain\Entity\Address;
use App\Identity\Domain\Entity\Customer;
use App\Identity\Domain\Port\PaymentCustomerProfileSyncInterface;
use App\Tests\Double\Identity\InMemoryPaymentCustomerProfileSync;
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

    private function confirmEmailChange(string $token, string $link): \Symfony\Contracts\HttpClient\ResponseInterface
    {
        return $this->client->request('POST', '/api/customers/me/email/confirm', [
            'headers' => ['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json'],
            'json' => ['token' => $link],
        ]);
    }

    /**
     * @return array{token: string, refreshToken: string}
     */
    private function login(string $email): array
    {
        $response = $this->client->request('POST', '/api/login', ['json' => ['email' => $email, 'password' => 'password']]);
        self::assertSame(Response::HTTP_OK, $response->getStatusCode());

        return $response->toArray();
    }

    private function useInMemoryPaymentCustomerProfileSync(): InMemoryPaymentCustomerProfileSync
    {
        $sync = new InMemoryPaymentCustomerProfileSync();
        static::getContainer()->set(PaymentCustomerProfileSyncInterface::class, $sync);

        return $sync;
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
            ['id', 'email', 'pendingEmail', 'firstname', 'lastname', 'birthDate', 'phone', 'locale', 'roles', 'createdAt', 'updatedAt', 'addresses'],
            array_keys($body),
        );
        self::assertNull($body['pendingEmail']);
        self::assertNull($body['phone']);
        self::assertSame($customer->getId(), $body['id']);
        self::assertSame('profile@test.com', $body['email']);
        // A calendar date, without time nor offset (#85).
        self::assertSame('1990-01-01', $body['birthDate']);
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
            'phone' => '+33 6 12 34 56 78',
            'birthDate' => '1991-02-03',
            'address' => ['number' => '3', 'street' => 'Rue Test', 'city' => 'Paris', 'country' => 'FR', 'complement' => 'B'],
        ]);

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        $body = $response->toArray();
        self::assertSame('profile@test.com', $body['email']);
        self::assertSame('+33612345678', $body['phone']);
        self::assertSame('Updated', $body['firstname']);
        self::assertSame('Profile', $body['lastname']);
        self::assertSame('1991-02-03', $body['birthDate']);
        self::assertCount(1, $body['addresses']);
        self::assertSame('Rue Test', $body['addresses'][0]['street']);

        $this->em->clear();
        $stored = $this->em->find(Customer::class, $customer->getId());
        self::assertSame('+33612345678', $stored->getPhone());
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

        $response = $this->patchProfile($token, ['email' => 'Taken@Test.com', 'currentPassword' => 'password']);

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
            'bad date' => [['birthDate' => 'not-a-date'], Response::HTTP_UNPROCESSABLE_ENTITY],
            'bad email' => [['email' => 'not-an-email'], Response::HTTP_UNPROCESSABLE_ENTITY],
            'blank firstname' => [['firstname' => ''], Response::HTTP_UNPROCESSABLE_ENTITY],
            'whitespace lastname' => [['lastname' => '   '], Response::HTTP_UNPROCESSABLE_ENTITY],
            'too long lastname' => [['lastname' => str_repeat('a', 256)], Response::HTTP_UNPROCESSABLE_ENTITY],
            'incomplete address' => [['address' => ['street' => 'X']], Response::HTTP_UNPROCESSABLE_ENTITY],
            'national phone' => [['phone' => '06 12 34 56 78'], Response::HTTP_UNPROCESSABLE_ENTITY],
            'phone with letters' => [['phone' => '+33 6 CALL ME'], Response::HTTP_UNPROCESSABLE_ENTITY],
        ];

        foreach ($cases as $label => [$json, $expectedStatus]) {
            self::assertSame($expectedStatus, $this->patchProfile($token, $json)->getStatusCode(), $label);
        }

        $this->em->clear();
        $stored = $this->em->getRepository(Customer::class)->findOneBy(['email' => 'profile-errors@test.com']);
        self::assertSame('Test', $stored->getFirstname());
    }

    public function testAPhoneCanBeRemoved(): void
    {
        $customer = $this->createCustomer('profile@test.com', 'password');
        $customer->setPhone('+33612345678');
        $this->em->flush();

        $response = $this->patchProfile($this->tokenFor($customer), ['phone' => '']);

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertNull($response->toArray()['phone']);
    }

    /**
     * #65, #78: the new address is confirmed before it becomes the login, and
     * the caller gets a new token once it changes (the JWT carries the email).
     */
    public function testAnEmailChangeIsConfirmedByTheNewAddressThenReissuesTheTokens(): void
    {
        $paymentProfile = $this->useInMemoryPaymentCustomerProfileSync();
        $this->createCustomer('before@test.com', 'password');
        $session = $this->login('before@test.com');
        $token = $session['token'];

        $response = $this->patchProfile($token, ['email' => 'After@Test.com', 'currentPassword' => 'password']);

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertSame('before@test.com', $response->toArray()['email']);
        self::assertSame('after@test.com', $response->toArray()['pendingEmail']);
        self::assertSame('confirm_email_change', self::emailType($this->lastEmailTo('after@test.com')));
        self::assertSame([], $this->sentEmails('before@test.com'));
        self::assertSame(Response::HTTP_OK, $this->me($token)->getStatusCode(), 'the current session keeps working until the confirmation');

        $confirmed = $this->confirmEmailChange($token, self::tokenInEmail($this->lastEmailTo('after@test.com')));

        self::assertSame(Response::HTTP_OK, $confirmed->getStatusCode());
        $tokens = $confirmed->toArray();
        self::assertSame(['token', 'refreshToken'], array_keys($tokens));
        $me = $this->me($tokens['token']);
        self::assertSame(Response::HTTP_OK, $me->getStatusCode());
        self::assertSame('after@test.com', $me->toArray()['email']);
        self::assertNull($me->toArray()['pendingEmail']);

        // Every previous session is revoked.
        self::assertSame(Response::HTTP_UNAUTHORIZED, $this->me($token)->getStatusCode());
        $refresh = $this->client->request('POST', '/api/token/refresh', ['json' => ['refreshToken' => $session['refreshToken']]]);
        self::assertSame(Response::HTTP_UNAUTHORIZED, $refresh->getStatusCode());

        $notice = $this->lastEmailTo('before@test.com');
        self::assertSame('email_changed', self::emailType($notice));
        self::assertStringContainsString('after@test.com', (string) $notice->getTextBody());
        self::assertSame('after@test.com', $paymentProfile->synced[0]['email'] ?? null);

        self::assertSame(Response::HTTP_OK, $this->client->request('POST', '/api/login', ['json' => ['email' => 'after@test.com', 'password' => 'password']])->getStatusCode());
        self::assertSame(Response::HTTP_UNAUTHORIZED, $this->client->request('POST', '/api/login', ['json' => ['email' => 'before@test.com', 'password' => 'password']])->getStatusCode());
    }

    public function testAnEmailChangeNeedsTheCurrentPassword(): void
    {
        $token = $this->tokenFor($this->createCustomer('profile@test.com', 'password'));

        $missing = $this->patchProfile($token, ['email' => 'new@test.com', 'firstname' => 'Changed']);
        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $missing->getStatusCode());
        self::assertSame('The current password is required to change the email address.', $missing->toArray(false)['detail']);

        for ($i = 0; $i < 5; ++$i) {
            self::assertSame(Response::HTTP_FORBIDDEN, $this->patchProfile($token, ['email' => 'new@test.com', 'currentPassword' => 'wrong'])->getStatusCode());
        }
        self::assertSame(Response::HTTP_TOO_MANY_REQUESTS, $this->patchProfile($token, ['email' => 'new@test.com', 'currentPassword' => 'password'])->getStatusCode());

        $this->em->clear();
        $stored = $this->em->getRepository(Customer::class)->findOneBy(['email' => 'profile@test.com']);
        self::assertSame('Test', $stored->getFirstname());
        self::assertNull($stored->getPendingEmail());
        self::assertSame([], $this->sentEmails());
    }

    public function testAnInvalidConfirmationLinkIsRefused(): void
    {
        $token = $this->tokenFor($this->createCustomer('profile@test.com', 'password'));
        $this->patchProfile($token, ['email' => 'new@test.com', 'currentPassword' => 'password']);
        $link = self::tokenInEmail($this->lastEmailTo('new@test.com'));
        $intruder = $this->tokenFor($this->createCustomer('intruder@test.com', 'password'));

        self::assertSame(Response::HTTP_BAD_REQUEST, $this->confirmEmailChange($token, 'unknown-token')->getStatusCode());
        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $this->confirmEmailChange($token, '')->getStatusCode());
        self::assertSame(Response::HTTP_UNAUTHORIZED, $this->client->request('POST', '/api/customers/me/email/confirm', ['json' => ['token' => $link]])->getStatusCode());
        self::assertSame(Response::HTTP_BAD_REQUEST, $this->confirmEmailChange($intruder, $link)->getStatusCode(), "another customer's session");

        $this->em->clear();
        self::assertNotNull($this->em->getRepository(Customer::class)->findOneBy(['email' => 'profile@test.com']));
    }

    public function testResubmittingTheCurrentEmailCancelsThePendingChange(): void
    {
        $token = $this->tokenFor($this->createCustomer('profile@test.com', 'password'));
        $this->patchProfile($token, ['email' => 'new@test.com', 'currentPassword' => 'password']);
        $link = self::tokenInEmail($this->lastEmailTo('new@test.com'));

        $response = $this->patchProfile($token, ['email' => 'profile@test.com']);

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertNull($response->toArray()['pendingEmail']);
        self::assertSame(Response::HTTP_BAD_REQUEST, $this->confirmEmailChange($token, $link)->getStatusCode());
    }

    public function testAnAddressTakenBeforeTheConfirmationIsRefused(): void
    {
        $token = $this->tokenFor($this->createCustomer('profile@test.com', 'password'));
        $this->patchProfile($token, ['email' => 'new@test.com', 'currentPassword' => 'password']);
        $link = self::tokenInEmail($this->lastEmailTo('new@test.com'));
        $this->createCustomer('new@test.com', 'password');

        $response = $this->confirmEmailChange($token, $link);

        self::assertSame(Response::HTTP_CONFLICT, $response->getStatusCode());
        self::assertNull($this->me($token)->toArray()['pendingEmail']);
    }

    public function testTheNameAndPhoneAreSentToThePaymentProvider(): void
    {
        $paymentProfile = $this->useInMemoryPaymentCustomerProfileSync();
        $token = $this->tokenFor($this->createCustomer('profile@test.com', 'password'));

        $this->patchProfile($token, ['lastname' => 'Lovelace', 'phone' => '+33612345678']);

        self::assertSame([['email' => 'profile@test.com', 'firstname' => 'Test', 'lastname' => 'Lovelace', 'phone' => '+33612345678']], $paymentProfile->synced);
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
