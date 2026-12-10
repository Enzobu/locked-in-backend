<?php

namespace App\Tests\Functional\Admin;

use App\Identity\Domain\Entity\Customer;
use App\Identity\Domain\Entity\User;
use Symfony\Component\HttpFoundation\Response;

/**
 * Admin API of the Identity module (#108): customers scoped by company for
 * operators and writable by platform admins only (#61); back-office users
 * managed by platform admins only.
 */
final class AdminIdentityApiTest extends AbstractAdminApiTestCase
{
    // --- Customers --------------------------------------------------------

    public function testCustomersRequireABackOfficeToken(): void
    {
        self::assertSame(Response::HTTP_UNAUTHORIZED, $this->as(null, 'GET', '/api/admin/customers')->getStatusCode());
        self::assertSame(Response::HTTP_UNAUTHORIZED, $this->asCustomer($this->customerA, 'GET', '/api/admin/customers')->getStatusCode());
    }

    public function testOperatorOnlySeesTheCustomersWhoBookedItsLockers(): void
    {
        // a customer without reservation belongs to no company
        $this->createCustomer('nobody@test.com');

        self::assertSame([$this->customerA->getId()], self::ids($this->as($this->operatorA, 'GET', '/api/admin/customers')));

        $detail = $this->as($this->operatorA, 'GET', '/api/admin/customers/'.$this->customerA->getId());
        self::assertSame(Response::HTTP_OK, $detail->getStatusCode());
        self::assertSame('customer-a@test.com', $detail->toArray()['email']);
        self::assertArrayNotHasKey('password', $detail->toArray());

        self::assertSame(Response::HTTP_NOT_FOUND, $this->as($this->operatorA, 'GET', '/api/admin/customers/'.$this->customerB->getId())->getStatusCode());
    }

    public function testAdminSeesEveryCustomerAndSearches(): void
    {
        $this->createCustomer('nobody@test.com');

        self::assertCount(3, self::ids($this->as($this->admin, 'GET', '/api/admin/customers')));
        self::assertSame([$this->customerB->getId()], self::ids($this->as($this->admin, 'GET', '/api/admin/customers?q=customer-b')));
    }

    public function testOperatorCannotWriteCustomers(): void
    {
        $id = $this->customerA->getId();

        self::assertSame(Response::HTTP_FORBIDDEN, $this->as($this->operatorA, 'PATCH', '/api/admin/customers/'.$id, ['firstname' => 'X'])->getStatusCode());
        self::assertSame(Response::HTTP_FORBIDDEN, $this->as($this->operatorA, 'POST', '/api/admin/customers/'.$id.'/deactivate')->getStatusCode());
        self::assertSame(Response::HTTP_FORBIDDEN, $this->as($this->operatorA, 'POST', '/api/admin/customers/'.$id.'/reactivate')->getStatusCode());

        $this->em->clear();
        self::assertSame('Test', $this->em->find(Customer::class, $id)->getFirstname());
    }

    public function testAdminUpdatesACustomerIncludingAddressAndPassword(): void
    {
        $response = $this->as($this->admin, 'PATCH', '/api/admin/customers/'.$this->customerA->getId(), [
            'firstname' => 'Alice',
            'address' => ['number' => '5', 'street' => 'Rue Haute', 'city' => 'Nantes', 'country' => 'FR'],
            'password' => 'new-password',
        ]);

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertSame('Alice', $response->toArray()['firstname']);
        self::assertSame(['Nantes'], array_column($response->toArray()['addresses'], 'city'));
        self::assertSame([$this->customerA->getId()], self::ids($this->as($this->admin, 'GET', '/api/admin/customers?q=nantes')));

        $login = $this->client->request('POST', '/api/login', ['json' => ['email' => 'customer-a@test.com', 'password' => 'new-password']]);
        self::assertSame(Response::HTTP_OK, $login->getStatusCode());
    }

    /**
     * #65: the back office changes the email at once (support case), but the
     * new address must be verified before the customer logs in again.
     */
    public function testAdminChangesACustomerEmailThatMustThenBeVerified(): void
    {
        $customerToken = $this->tokenFor($this->customerA);

        $response = $this->as($this->admin, 'PATCH', '/api/admin/customers/'.$this->customerA->getId(), ['email' => 'Moved@Test.com']);

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertSame('moved@test.com', $response->toArray()['email']);
        self::assertSame(Response::HTTP_UNAUTHORIZED, $this->authedRequest('GET', '/api/customers/me', $customerToken)->getStatusCode());
        self::assertSame('email_changed', self::emailType($this->lastEmailTo('customer-a@test.com')));

        $login = ['json' => ['email' => 'moved@test.com', 'password' => 'password']];
        self::assertSame(Response::HTTP_UNAUTHORIZED, $this->client->request('POST', '/api/login', $login)->getStatusCode());

        $verification = $this->lastEmailTo('moved@test.com');
        self::assertSame('verify_email', self::emailType($verification));
        $verified = $this->client->request('POST', '/api/register/verify', ['json' => ['token' => self::tokenInEmail($verification)]]);
        self::assertSame(Response::HTTP_OK, $verified->getStatusCode());
        self::assertSame(Response::HTTP_OK, $this->client->request('POST', '/api/login', $login)->getStatusCode());
    }

    public function testCustomerUpdateIsValidated(): void
    {
        $url = '/api/admin/customers/'.$this->customerA->getId();

        self::assertSame(Response::HTTP_CONFLICT, $this->as($this->admin, 'PATCH', $url, ['email' => 'customer-b@test.com'])->getStatusCode());
        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $this->as($this->admin, 'PATCH', $url, ['password' => 'short'])->getStatusCode());
        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $this->as($this->admin, 'PATCH', $url, ['email' => 'not-an-email'])->getStatusCode());
        self::assertSame(Response::HTTP_BAD_REQUEST, $this->as($this->admin, 'PATCH', $url, ['roles' => ['ROLE_ADMIN']])->getStatusCode());
        self::assertSame(Response::HTTP_NOT_FOUND, $this->as($this->admin, 'PATCH', '/api/admin/customers/999999', ['firstname' => 'X'])->getStatusCode());
    }

    public function testAdminDeactivatesAndReactivatesACustomer(): void
    {
        $url = '/api/admin/customers/'.$this->customerA->getId();
        $customerToken = $this->tokenFor($this->customerA);

        $deactivated = $this->as($this->admin, 'POST', $url.'/deactivate');
        self::assertSame(Response::HTTP_OK, $deactivated->getStatusCode());
        self::assertTrue($deactivated->toArray()['deleted']);
        self::assertNotNull($deactivated->toArray()['deletedAt']);

        // the customer's token is refused right away, and the account leaves the default list
        self::assertSame(Response::HTTP_UNAUTHORIZED, $this->authedRequest('GET', '/api/customers/me', $customerToken)->getStatusCode());
        self::assertNotContains($this->customerA->getId(), self::ids($this->as($this->admin, 'GET', '/api/admin/customers')));
        self::assertSame([$this->customerA->getId()], self::ids($this->as($this->admin, 'GET', '/api/admin/customers?deleted=true')));

        $reactivated = $this->as($this->admin, 'POST', $url.'/reactivate');
        self::assertSame(Response::HTTP_OK, $reactivated->getStatusCode());
        self::assertFalse($reactivated->toArray()['deleted']);
        self::assertSame(Response::HTTP_OK, $this->authedRequest('GET', '/api/customers/me', $this->tokenFor($this->customerA))->getStatusCode());
    }

    public function testAnAnonymizedCustomerCannotBeEditedNorReactivated(): void
    {
        $this->customerB->anonymize(new \DateTimeImmutable());
        $this->em->flush();
        $url = '/api/admin/customers/'.$this->customerB->getId();

        self::assertSame(Response::HTTP_CONFLICT, $this->as($this->admin, 'POST', $url.'/reactivate')->getStatusCode());
        self::assertSame(Response::HTTP_CONFLICT, $this->as($this->admin, 'PATCH', $url, ['email' => 'back@test.com'])->getStatusCode());
        self::assertSame(Response::HTTP_CONFLICT, $this->as($this->admin, 'PATCH', $url, ['password' => 'new-password'])->getStatusCode());

        $detail = $this->as($this->admin, 'GET', $url)->toArray();
        self::assertTrue($detail['deleted']);
        self::assertNotNull($detail['anonymizedAt']);
    }

    // --- Back-office users ------------------------------------------------

    public function testOperatorCannotManageBackOfficeUsers(): void
    {
        $id = $this->operatorB->getId();

        self::assertSame(Response::HTTP_FORBIDDEN, $this->as($this->operatorA, 'GET', '/api/admin/users')->getStatusCode());
        self::assertSame(Response::HTTP_FORBIDDEN, $this->as($this->operatorA, 'GET', '/api/admin/users/'.$id)->getStatusCode());
        self::assertSame(Response::HTTP_FORBIDDEN, $this->as($this->operatorA, 'POST', '/api/admin/users', ['email' => 'x@test.com'])->getStatusCode());
        self::assertSame(Response::HTTP_FORBIDDEN, $this->as($this->operatorA, 'PATCH', '/api/admin/users/'.$this->operatorA->getId(), ['roles' => ['ROLE_ADMIN']])->getStatusCode());
        self::assertSame(Response::HTTP_FORBIDDEN, $this->as($this->operatorA, 'POST', '/api/admin/users/'.$id.'/deactivate')->getStatusCode());
        self::assertSame(Response::HTTP_UNAUTHORIZED, $this->asCustomer($this->customerA, 'GET', '/api/admin/users')->getStatusCode());
    }

    public function testAdminListsBackOfficeUsers(): void
    {
        $response = $this->as($this->admin, 'GET', '/api/admin/users');

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertCount(3, self::ids($response));

        $operator = $this->as($this->admin, 'GET', '/api/admin/users/'.$this->operatorA->getId())->toArray();
        self::assertSame(['ROLE_OPERATOR'], $operator['roles']);
        self::assertSame($this->companyA->getId(), $operator['company']['id']);
        self::assertArrayNotHasKey('password', $operator);
    }

    public function testAdminCreatesAnOperatorWhoCanLogIn(): void
    {
        $created = $this->as($this->admin, 'POST', '/api/admin/users', [
            'email' => ' New.Operator@Test.com ',
            'password' => 'password123',
            'firstname' => 'New',
            'lastname' => 'Operator',
            'companyId' => $this->companyB->getId(),
            'roles' => ['ROLE_OPERATOR'],
        ]);

        self::assertSame(Response::HTTP_CREATED, $created->getStatusCode());
        self::assertSame('new.operator@test.com', $created->toArray()['email']);
        self::assertSame($this->companyB->getId(), $created->toArray()['company']['id']);

        $token = $this->client->request('POST', '/api/admin/login', [
            'json' => ['email' => 'new.operator@test.com', 'password' => 'password123'],
        ])->toArray()['token'];
        // the new operator is scoped to company B
        self::assertSame(
            [$this->lockerB->getId()],
            array_column($this->authedRequest('GET', '/api/admin/lockers', $token)->toArray()['member'], 'id'),
        );
    }

    public function testBackOfficeUserCreationIsValidated(): void
    {
        $payload = ['email' => 'x@test.com', 'password' => 'password123', 'firstname' => 'X', 'lastname' => 'Y', 'companyId' => $this->companyA->getId()];

        self::assertSame(Response::HTTP_CONFLICT, $this->as($this->admin, 'POST', '/api/admin/users', ['email' => 'operator-a@test.com'] + $payload)->getStatusCode());
        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $this->as($this->admin, 'POST', '/api/admin/users', ['companyId' => 999999] + $payload)->getStatusCode());
        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $this->as($this->admin, 'POST', '/api/admin/users', ['roles' => ['ROLE_SUPER_ADMIN']] + $payload)->getStatusCode());
        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $this->as($this->admin, 'POST', '/api/admin/users', ['password' => 'short'] + $payload)->getStatusCode());
    }

    public function testAdminPromotesAndMovesAUser(): void
    {
        $response = $this->as($this->admin, 'PATCH', '/api/admin/users/'.$this->operatorA->getId(), [
            'roles' => ['ROLE_ADMIN'],
            'companyId' => $this->companyB->getId(),
            'lastname' => 'Promoted',
        ]);

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertSame(['ROLE_ADMIN', 'ROLE_OPERATOR'], $response->toArray()['roles']);
        self::assertSame($this->companyB->getId(), $response->toArray()['company']['id']);
        self::assertSame('operator-a@test.com', $response->toArray()['email']);

        self::assertSame(Response::HTTP_CONFLICT, $this->as($this->admin, 'PATCH', '/api/admin/users/'.$this->operatorA->getId(), ['email' => 'operator-b@test.com'])->getStatusCode());
    }

    public function testAdminDeactivatesAndReactivatesAUserButNotItself(): void
    {
        $url = '/api/admin/users/'.$this->operatorA->getId();

        $deactivated = $this->as($this->admin, 'POST', $url.'/deactivate');
        self::assertSame(Response::HTTP_OK, $deactivated->getStatusCode());
        self::assertTrue($deactivated->toArray()['deleted']);
        self::assertSame(Response::HTTP_UNAUTHORIZED, $this->authedRequest('GET', '/api/admin/me', $this->tokenFor($this->operatorA))->getStatusCode());

        self::assertSame(Response::HTTP_OK, $this->as($this->admin, 'POST', $url.'/reactivate')->getStatusCode());

        self::assertSame(Response::HTTP_CONFLICT, $this->as($this->admin, 'POST', '/api/admin/users/'.$this->admin->getId().'/deactivate')->getStatusCode());
        $this->em->clear();
        self::assertFalse($this->em->find(User::class, $this->admin->getId())->isDeleted());
    }
}
