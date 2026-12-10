<?php

namespace App\Tests\Functional;

use App\Device\Domain\Enum\LockerActionType;
use App\Device\Domain\Entity\LockerAction;
use App\Identity\Domain\Entity\Address;
use Symfony\Component\HttpFoundation\Response;

/**
 * #57: Customer and Address are no longer generic API Platform resources.
 * No customer data is reachable outside /api/customers/me.
 */
final class CustomerResourceLockdownTest extends AbstractApiTestCase
{
    public function testGenericCustomerAndAddressOperationsAreGone(): void
    {
        $victim = $this->createCustomer('victim@test.com', 'password');
        $address = (new Address())->setStreet('Private')->setCity('Paris')->setCountry('FR');
        $victim->addAddress($address);
        $this->em->flush();

        $token = $this->tokenFor($this->createCustomer('attacker@test.com', 'password'));

        $requests = [
            ['GET', '/api/customers'],
            ['POST', '/api/customers'],
            ['GET', '/api/customers/'.$victim->getId()],
            ['PATCH', '/api/customers/'.$victim->getId()],
            ['DELETE', '/api/customers/'.$victim->getId()],
            ['GET', '/api/addresses'],
            ['POST', '/api/addresses'],
            ['GET', '/api/addresses/'.$address->getId()],
            ['PATCH', '/api/addresses/'.$address->getId()],
            ['DELETE', '/api/addresses/'.$address->getId()],
        ];

        foreach ($requests as [$method, $url]) {
            $status = $this->authedRequest($method, $url, $token, ['email' => 'x@test.com'])->getStatusCode();
            self::assertContains($status, [Response::HTTP_NOT_FOUND, Response::HTTP_METHOD_NOT_ALLOWED], $method.' '.$url);
        }

        $this->em->clear();
        self::assertNotNull($this->em->find(Address::class, $address->getId()));
        self::assertSame('victim@test.com', $this->em->find(\App\Identity\Domain\Entity\Customer::class, $victim->getId())->getEmail());
    }

    public function testReservationNoLongerExposesItsCustomer(): void
    {
        $customer = $this->createCustomer('owner@test.com', 'password');
        $locker = $this->createLocker();
        $token = $this->tokenFor($customer);

        $this->useInMemoryPaymentGateway();
        $created = $this->holdSlot($token, $locker->getId(), $this->future(2), $this->future(2, 12));
        self::assertSame(Response::HTTP_CREATED, $created->getStatusCode());
        self::assertArrayNotHasKey('customer', $created->toArray());

        $read = $this->authedRequest('GET', '/api/reservations/'.$created->toArray()['reservationId'], $token);
        self::assertSame(Response::HTTP_OK, $read->getStatusCode());
        self::assertArrayNotHasKey('customer', $read->toArray());
    }

    public function testEmbeddedAddressDoesNotExposeItsOwner(): void
    {
        $customer = $this->createCustomer('owner@test.com', 'password');
        $locker = $this->createLocker();
        $address = $locker->getLockerBay()->getCompany()->getAddress();
        $customer->addAddress($address);
        $this->em->flush();

        // Since #94 a locker bay exposes its own address, not the company's.
        $response = $this->client->request('GET', '/api/locker_bays/'.$locker->getLockerBay()->getId(), [
            'headers' => ['Authorization' => 'Bearer '.$this->tokenFor($customer), 'Accept' => 'application/json'],
        ]);

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertArrayNotHasKey('address', $response->toArray()['company']);
        self::assertStringNotContainsString('Main St', $response->getContent());
        self::assertStringNotContainsString('owner@test.com', $response->getContent());
    }

    public function testLockerActionIsNoLongerReachable(): void
    {
        $customer = $this->createCustomer('owner@test.com', 'password');
        $locker = $this->createLocker();
        $action = (new LockerAction())
            ->setLocker($locker)
            ->setType(LockerActionType::OPEN)
            ->setRequestedByCustomer($customer)
            ->setRequestedAt(new \DateTimeImmutable());
        $this->em->persist($action);
        $this->em->flush();

        // #106: LockerAction is no longer an API resource at all.
        $response = $this->client->request('GET', '/api/locker_actions/'.$action->getId(), [
            'headers' => ['Authorization' => 'Bearer '.$this->tokenFor($customer), 'Accept' => 'application/json'],
        ]);

        self::assertSame(Response::HTTP_NOT_FOUND, $response->getStatusCode());
    }
}
