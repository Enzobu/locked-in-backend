<?php

namespace App\Tests\Functional;

use App\Device\Domain\Enum\LockerActionType;
use App\Booking\Domain\Entity\Reservation;
use App\Catalog\Domain\Entity\Locker;
use App\Device\Domain\Entity\LockerAction;
use App\Identity\Domain\Entity\Address;
use App\Identity\Domain\Entity\Customer;
use App\Payment\Domain\Enum\PaymentStatus;
use App\Payment\Domain\Port\PaymentGatewayInterface;
use App\Tests\Double\InMemoryPaymentGateway;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * DELETE /api/customers/me: account deletion confirmed by the password (#66).
 */
final class CustomerAccountDeletionTest extends AbstractApiTestCase
{
    private const EMAIL = 'leaving@test.com';
    private const PASSWORD = 'password';

    private InMemoryPaymentGateway $gateway;

    protected function setUp(): void
    {
        parent::setUp();
        $this->gateway = new InMemoryPaymentGateway();
        static::getContainer()->set(PaymentGatewayInterface::class, $this->gateway);
    }

    /**
     * @param array<string, mixed>|null $json null sends no body at all
     */
    private function deleteAccount(string $token, ?array $json = ['password' => self::PASSWORD]): ResponseInterface
    {
        $options = ['headers' => ['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json']];
        if ($json !== null) {
            $options['json'] = $json;
        }

        return $this->client->request('DELETE', '/api/customers/me', $options);
    }

    private function customerWithHistory(): Customer
    {
        $customer = $this->createCustomer(self::EMAIL, self::PASSWORD);
        $customer->setStripeCustomerId('cus_leaving');
        $customer->addAddress((new Address())->setNumber('3')->setStreet('Rue Privée')->setCity('Lyon')->setCountry('FR'));
        $this->em->flush();

        return $customer;
    }

    private function reservationFor(Customer $customer, Locker $locker, int $daysFromNow): Reservation
    {
        $reservation = (new Reservation())
            ->setCustomer($customer)
            ->setLocker($locker)
            ->setStartsAt($this->future($daysFromNow, 10))
            ->setEndsAt($this->future($daysFromNow, 12))
            ->setPlannedAmountCents(2400);
        $this->em->persist($reservation);
        $this->em->flush();

        return $reservation;
    }

    private function completedReservationFor(Customer $customer, Locker $locker): Reservation
    {
        $reservation = $this->reservationFor($customer, $locker, -3);
        $reservation->recordPayment('pi_past', PaymentStatus::SUCCEEDED);
        $reservation->confirmPayment();
        $reservation->complete($this->future(-3, 12), 0, 0);
        $this->em->flush();

        return $reservation;
    }

    private function reload(Customer $customer): Customer
    {
        $this->em->clear();

        return $this->em->find(Customer::class, $customer->getId());
    }

    public function testDeletesTheAccountAndKeepsTheAccountingRecords(): void
    {
        $customer = $this->customerWithHistory();
        $locker = $this->createLocker();
        $past = $this->completedReservationFor($customer, $locker);
        $action = (new LockerAction())->setLocker($locker)->setType(LockerActionType::OPEN)->setRequestedByCustomer($customer)->setReservation($past);
        $this->em->persist($action);
        $this->em->flush();
        $token = $this->tokenFor($customer);

        $response = $this->deleteAccount($token);

        self::assertSame(Response::HTTP_NO_CONTENT, $response->getStatusCode());
        self::assertSame('', $response->getContent());
        self::assertSame(['cus_leaving'], $this->gateway->callsTo('deleteCustomer'));

        $customer = $this->reload($customer);
        self::assertTrue($customer->isAnonymized());
        self::assertTrue($customer->isDeleted());
        self::assertSame(sprintf('anonymized-%d@anonymized.invalid', $customer->getId()), $customer->getEmail());
        self::assertSame(Customer::ANONYMIZED_NAME, $customer->getFirstname());
        self::assertSame(Customer::ANONYMIZED_NAME, $customer->getLastname());
        self::assertNull($customer->getStripeCustomerId());
        self::assertCount(0, $customer->getAddresses());
        self::assertSame(0, (int) $this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM address WHERE customer_id = ?', [$customer->getId()]));

        $past = $this->em->find(Reservation::class, $past->getId());
        self::assertSame($customer->getId(), $past->getCustomer()->getId());
        self::assertSame('pi_past', $past->getPaymentIntentId());
        self::assertSame(2400, $past->getPlannedAmountCents());
        self::assertSame($customer->getId(), $this->em->find(LockerAction::class, $action->getId())->getRequestedByCustomer()->getId());
    }

    public function testTheTokenAndTheCredentialsStopWorking(): void
    {
        $token = $this->tokenFor($this->customerWithHistory());
        self::assertSame(Response::HTTP_NO_CONTENT, $this->deleteAccount($token)->getStatusCode());

        self::assertSame(Response::HTTP_UNAUTHORIZED, $this->authedRequest('GET', '/api/customers/me', $token)->getStatusCode());
        self::assertSame(Response::HTTP_UNAUTHORIZED, $this->client->request('POST', '/api/login', [
            'json' => ['email' => self::EMAIL, 'password' => self::PASSWORD],
        ])->getStatusCode());
    }

    public function testTheEmailCanBeUsedForANewAccount(): void
    {
        self::assertSame(Response::HTTP_NO_CONTENT, $this->deleteAccount($this->tokenFor($this->customerWithHistory()))->getStatusCode());

        $response = $this->client->request('POST', '/api/register', ['json' => [
            'email' => self::EMAIL,
            'password' => 'password123',
            'firstname' => 'Back',
            'lastname' => 'Again',
            'acceptedLegalVersions' => $this->currentLegalVersions(),
        ]]);

        self::assertSame(Response::HTTP_ACCEPTED, $response->getStatusCode());
        self::assertSame('verify_email', self::emailType($this->lastEmailTo(self::EMAIL)), 'a new account, not the anonymized one');
    }

    public function testWrongPasswordIsRefused(): void
    {
        $customer = $this->customerWithHistory();

        $response = $this->deleteAccount($this->tokenFor($customer), ['password' => 'wrong-password']);

        self::assertSame(Response::HTTP_FORBIDDEN, $response->getStatusCode());
        self::assertSame('The password is incorrect.', $response->toArray(false)['detail']);
        self::assertFalse($this->reload($customer)->isAnonymized());
        self::assertSame([], $this->gateway->calls);
    }

    public function testMissingPasswordIsAValidationError(): void
    {
        $customer = $this->customerWithHistory();

        $response = $this->deleteAccount($this->tokenFor($customer), ['password' => '']);

        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $response->getStatusCode());
        self::assertSame('password', $response->toArray(false)['violations'][0]['propertyPath']);
        self::assertFalse($this->reload($customer)->isAnonymized());
    }

    public function testRequestWithoutBodyIsRefused(): void
    {
        $customer = $this->customerWithHistory();

        $response = $this->deleteAccount($this->tokenFor($customer), null);

        self::assertSame(Response::HTTP_UNSUPPORTED_MEDIA_TYPE, $response->getStatusCode());
        self::assertFalse($this->reload($customer)->isAnonymized());
    }

    public function testRefusedWhileAReservationIsOpen(): void
    {
        $customer = $this->customerWithHistory();
        $upcoming = $this->reservationFor($customer, $this->createLocker(), 2);
        $upcoming->recordPayment('pi_upcoming', PaymentStatus::SUCCEEDED);
        $upcoming->confirmPayment();
        $this->em->flush();

        $response = $this->deleteAccount($this->tokenFor($customer));

        self::assertSame(Response::HTTP_CONFLICT, $response->getStatusCode());
        self::assertStringContainsString((string) $upcoming->getId(), $response->toArray(false)['detail']);
        self::assertFalse($this->reload($customer)->isAnonymized());
        self::assertSame([], $this->gateway->calls);
    }

    public function testRefusedWhileAPaymentIsPending(): void
    {
        $customer = $this->customerWithHistory();
        $this->reservationFor($customer, $this->createLocker(), 2);

        self::assertSame(Response::HTTP_CONFLICT, $this->deleteAccount($this->tokenFor($customer))->getStatusCode());
        self::assertFalse($this->reload($customer)->isAnonymized());
    }

    public function testPaymentProviderFailureLeavesTheAccountIntact(): void
    {
        $customer = $this->customerWithHistory();
        $this->gateway->failing = true;

        $response = $this->deleteAccount($this->tokenFor($customer));

        self::assertSame(Response::HTTP_SERVICE_UNAVAILABLE, $response->getStatusCode());
        $customer = $this->reload($customer);
        self::assertFalse($customer->isAnonymized());
        self::assertSame(self::EMAIL, $customer->getEmail());
        self::assertSame('cus_leaving', $customer->getStripeCustomerId());
    }

    public function testRequiresAnAuthenticatedCustomer(): void
    {
        $response = $this->client->request('DELETE', '/api/customers/me', ['json' => ['password' => self::PASSWORD]]);

        self::assertSame(Response::HTTP_UNAUTHORIZED, $response->getStatusCode());
    }

    public function testBackOfficeTokenIsRefused(): void
    {
        $customer = $this->customerWithHistory();
        $operator = $this->createBackOfficeUser(self::EMAIL, self::PASSWORD);

        $response = $this->deleteAccount($this->tokenFor($operator));

        self::assertSame(Response::HTTP_UNAUTHORIZED, $response->getStatusCode());
        self::assertFalse($this->reload($customer)->isAnonymized());
    }

    public function testACustomerCannotDeleteAnotherAccount(): void
    {
        $victim = $this->createCustomer('victim@test.com', 'victim-password');
        $attacker = $this->createCustomer('attacker@test.com', 'attacker-password');
        $token = $this->tokenFor($attacker);

        // The victim's password does not unlock anything: the password is
        // checked against the authenticated account.
        self::assertSame(Response::HTTP_FORBIDDEN, $this->deleteAccount($token, ['password' => 'victim-password'])->getStatusCode());
        // There is no route taking an account id.
        self::assertSame(Response::HTTP_NOT_FOUND, $this->authedRequest('DELETE', '/api/customers/'.$victim->getId(), $token, ['password' => 'attacker-password'])->getStatusCode());

        self::assertFalse($this->reload($victim)->isAnonymized());
        self::assertFalse($this->reload($attacker)->isAnonymized());
    }

    public function testUnknownFieldsAreRefused(): void
    {
        $victim = $this->createCustomer('victim@test.com', 'victim-password');
        $attacker = $this->createCustomer('attacker@test.com', 'attacker-password');

        $response = $this->deleteAccount($this->tokenFor($attacker), ['password' => 'attacker-password', 'id' => $victim->getId(), 'email' => 'victim@test.com']);

        self::assertSame(Response::HTTP_BAD_REQUEST, $response->getStatusCode());
        self::assertFalse($this->reload($victim)->isAnonymized());
        self::assertFalse($this->reload($attacker)->isAnonymized());
    }

    public function testWrongPasswordsAreThrottledPerCustomer(): void
    {
        $customer = $this->customerWithHistory();
        $token = $this->tokenFor($customer);
        for ($i = 0; $i < 5; ++$i) {
            self::assertSame(Response::HTTP_FORBIDDEN, $this->deleteAccount($token, ['password' => 'wrong-password'])->getStatusCode());
        }

        // Even the right password is refused until the window has passed.
        self::assertSame(Response::HTTP_TOO_MANY_REQUESTS, $this->deleteAccount($token)->getStatusCode());
        self::assertFalse($this->reload($customer)->isAnonymized());

        // Another customer is not affected.
        $other = $this->createCustomer('other@test.com', self::PASSWORD);
        self::assertSame(Response::HTTP_NO_CONTENT, $this->deleteAccount($this->tokenFor($other))->getStatusCode());
    }
}
