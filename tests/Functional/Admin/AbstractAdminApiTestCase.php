<?php

namespace App\Tests\Functional\Admin;

use App\Booking\Domain\Entity\Reservation;
use App\Catalog\Domain\Entity\Company;
use App\Catalog\Domain\Entity\Locker;
use App\Catalog\Domain\Enum\LockerStatus;
use App\Identity\Domain\Entity\Customer;
use App\Identity\Domain\Entity\User;
use App\Tests\Functional\AbstractApiTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Two companies A and B, each with one bay, one locker, one operator and one
 * customer who booked there; plus a platform admin (#61, #108).
 */
abstract class AbstractAdminApiTestCase extends AbstractApiTestCase
{
    protected Locker $lockerA;
    protected Locker $lockerB;
    protected Company $companyA;
    protected Company $companyB;
    protected User $operatorA;
    protected User $operatorB;
    protected User $admin;
    protected Customer $customerA;
    protected Customer $customerB;
    protected Reservation $reservationA;
    protected Reservation $reservationB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->lockerA = $this->createLocker(LockerStatus::AVAILABLE);
        $this->lockerB = $this->createLocker(LockerStatus::OUT_OF_ORDER);
        $this->companyA = $this->lockerA->getLockerBay()->getCompany();
        $this->companyB = $this->lockerB->getLockerBay()->getCompany();
        $this->operatorA = $this->backOfficeUserOf($this->companyA, 'operator-a@test.com');
        $this->operatorB = $this->backOfficeUserOf($this->companyB, 'operator-b@test.com');
        $this->admin = $this->createBackOfficeUser('admin@test.com', 'password', ['ROLE_ADMIN']);
        $this->customerA = $this->createCustomer('customer-a@test.com');
        $this->customerB = $this->createCustomer('customer-b@test.com');
        $this->reservationA = $this->reserve($this->customerA, $this->lockerA, $this->future(2, 10), $this->future(2, 12));
        $this->reservationB = $this->reserve($this->customerB, $this->lockerB, $this->future(3, 10), $this->future(3, 12));
    }

    /**
     * @param list<string> $roles
     */
    protected function backOfficeUserOf(Company $company, string $email, array $roles = []): User
    {
        $hasher = static::getContainer()->get(UserPasswordHasherInterface::class);
        $user = (new User())
            ->setEmail($email)
            ->setFirstname('Back')
            ->setLastname('Office')
            ->setRoles($roles)
            ->setCompany($company);
        $user->setPassword($hasher->hashPassword($user, 'password'));
        $this->em->persist($user);
        $this->em->flush();

        return $user;
    }

    protected function reserve(Customer $customer, Locker $locker, \DateTimeImmutable $startsAt, \DateTimeImmutable $endsAt): Reservation
    {
        $reservation = (new Reservation())
            ->setCustomer($customer)
            ->setLocker($locker)
            ->setStartsAt($startsAt)
            ->setEndsAt($endsAt)
            ->setCurrency('eur')
            ->setPlannedAmountCents(2400);
        $this->em->persist($reservation);
        $this->em->flush();

        return $reservation;
    }

    /**
     * @param array<string, mixed> $json
     */
    protected function as(?User $user, string $method, string $url, array $json = []): ResponseInterface
    {
        $options = ['headers' => ['Accept' => 'application/ld+json']];
        if ($user !== null) {
            $options['headers']['Authorization'] = 'Bearer '.$this->tokenFor($user);
        }
        if ($json !== [] || \in_array($method, ['POST', 'PUT', 'PATCH'], true)) {
            $options['json'] = $json;
            $options['headers']['Content-Type'] = $method === 'PATCH' ? 'application/merge-patch+json' : 'application/json';
        }

        return $this->client->request($method, $url, $options);
    }

    protected function asCustomer(Customer $customer, string $method, string $url): ResponseInterface
    {
        return $this->authedRequest($method, $url, $this->tokenFor($customer));
    }

    /**
     * Ids of the members of a JSON-LD collection.
     *
     * @return list<int>
     */
    protected static function ids(ResponseInterface $response): array
    {
        return array_map(static fn (array $item) => $item['id'], $response->toArray()['member']);
    }
}
