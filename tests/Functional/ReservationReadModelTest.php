<?php

namespace App\Tests\Functional;

use App\Booking\Domain\Entity\Reservation;
use App\Catalog\Domain\Entity\Locker;
use App\Identity\Domain\Entity\Address;
use App\Identity\Domain\Entity\Customer;
use App\Payment\Domain\Enum\PaymentStatus;
use App\Payment\Domain\Enum\RefundStatus;
use Symfony\Component\HttpFoundation\Response;

/**
 * #77: read model of the reservations for the mobile app. The locker is
 * embedded with its specification, bay, company and address; the customer is
 * never embedded, and a customer only reads their own reservations.
 */
final class ReservationReadModelTest extends AbstractApiTestCase
{
    /**
     * @return array<mixed>
     */
    private function getJson(string $url, string $token, string $accept = 'application/json'): array
    {
        $response = $this->client->request('GET', $url, [
            'headers' => ['Authorization' => 'Bearer '.$token, 'Accept' => $accept],
        ]);
        self::assertSame(Response::HTTP_OK, $response->getStatusCode(), $url.' '.$response->getContent(false));

        return $response->toArray();
    }

    private function reserve(Customer $customer, Locker $locker, string $startsAt, string $endsAt = '+2 hours'): Reservation
    {
        $start = new \DateTimeImmutable($startsAt);
        $reservation = (new Reservation())
            ->setCustomer($customer)
            ->setLocker($locker)
            ->setStartsAt($start)
            ->setEndsAt($start->modify($endsAt))
            ->setPlannedAmountCents(2400)
            ->setCurrency('eur');
        $this->em->persist($reservation);
        $this->em->flush();

        return $reservation;
    }

    public function testCollectionEmbedsTheLockerAndNeverTheCustomer(): void
    {
        $customer = $this->createCustomer();
        $locker = $this->createLocker(priceCents: 1500, minDuration: 30, maxDuration: 240, surchargePercent: 25);
        $this->wireLocker($locker, 'device-secret');
        $reservation = $this->reserve($customer, $locker, '2026-03-01T10:00:00+00:00');

        $collection = $this->getJson('/api/reservations', $this->tokenFor($customer));

        self::assertCount(1, $collection);
        $item = $collection[0];
        self::assertSame(
            ['id', 'publicForm', 'startsAt', 'endsAt', 'locker', 'status', 'plannedAmountCents', 'plannedAmountExcludingTaxCents', 'plannedVatAmountCents', 'vatRateBasisPoints', 'currency', 'paymentStatus', 'overtimeMinutes', 'overtimeAmountCents', 'overtimePaymentStatus', 'refundStatus', 'refundAmountCents', 'overtimeOutstanding', 'createdAt', 'updatedAt'],
            array_keys($item),
        );
        self::assertSame($reservation->getId(), $item['id']);
        self::assertSame('RES-'.$reservation->getId(), $item['publicForm']);
        self::assertSame('2026-03-01T10:00:00+00:00', $item['startsAt']);
        self::assertSame('2026-03-01T12:00:00+00:00', $item['endsAt']);
        self::assertSame('pending', $item['status']);

        $bay = $locker->getLockerBay();
        $company = $bay->getCompany();
        $specification = $locker->getSpecification();
        self::assertSame(
            ['id', 'number', 'specification', 'priceCents', 'lockerBay', 'status', 'createdAt', 'updatedAt'],
            array_keys($item['locker']),
        );
        self::assertSame($locker->getId(), $item['locker']['id']);
        self::assertSame($locker->getNumber(), $item['locker']['number']);
        self::assertSame(1500, $item['locker']['priceCents']);
        self::assertSame('available', $item['locker']['status']);
        self::assertSame(
            ['id' => $specification->getId(), 'width' => 35, 'height' => 30, 'depth' => 45, 'material' => 'Steel', 'name' => $specification->getName(), 'rechargeable' => false],
            $item['locker']['specification'],
        );
        self::assertSame(
            [
                'id' => $bay->getId(),
                'name' => $bay->getName(),
                'latitude' => '48.8566000',
                'longitude' => '2.3522000',
                // The bay's own address (#94); the company keeps its head office.
                'address' => ['number' => '5', 'street' => 'Station Sq', 'postalCode' => '75010', 'city' => 'Paris', 'country' => 'FR'],
                'minDuration' => 30,
                'maxDuration' => 240,
                'overtimeSurchargePercent' => 25,
                'company' => [
                    'id' => $company->getId(),
                    'name' => $company->getName(),
                    'siren' => $company->getSiren(),
                    'address' => ['id' => $company->getAddress()->getId(), 'number' => '1', 'street' => 'Main St', 'city' => 'Paris', 'country' => 'FR'],
                ],
            ],
            $item['locker']['lockerBay'],
        );

        // Same representation for the item.
        self::assertSame($item, $this->getJson('/api/reservations/'.$reservation->getId(), $this->tokenFor($customer)));
    }

    public function testNoSensitiveDataIsEmbedded(): void
    {
        $customer = $this->createCustomer('owner@test.com');
        $customer->setStripeCustomerId('cus_SECRET')->setRoles(['ROLE_SECRET']);
        $customer->addAddress((new Address())->setNumber('9')->setStreet('Private Lane')->setCity('Lyon')->setCountry('FR'));
        $other = $this->createCustomer('other@test.com');
        $other->setStripeCustomerId('cus_OTHER');
        $this->em->flush();

        $locker = $this->createLocker();
        $this->wireLocker($locker, 'device-secret');
        $mine = $this->reserve($customer, $locker, '2026-03-01T10:00:00+00:00');
        $mine->recordPayment('pi_SECRET', PaymentStatus::SUCCEEDED);
        $mine->confirmPayment();
        $mine->complete(new \DateTimeImmutable('2026-03-01T12:30:00+00:00'), 30, 600);
        $mine->recordOvertimePayment('pi_OVERTIME', PaymentStatus::SUCCEEDED);
        $mine->recordRefund(RefundStatus::PENDING, 're_SECRET');
        $this->em->flush();
        $this->reserve($other, $locker, '2026-03-02T10:00:00+00:00');
        $company = $locker->getLockerBay()->getCompany();

        foreach (['application/json', 'application/ld+json'] as $accept) {
            $body = json_encode($this->getJson('/api/reservations', $this->tokenFor($customer), $accept), JSON_THROW_ON_ERROR);

            foreach ([
                'owner@test.com', 'other@test.com', 'cus_SECRET', 'pi_SECRET', 'pi_OVERTIME', 're_SECRET', 'cus_OTHER', 'ROLE_SECRET', 'Private Lane',
                (string) $customer->getPassword(), 'HW-SECRET', 'device-secret',
                (string) $company->getSiret(), '0102030405', '6201Z',
                '"customer"', '"password"', '"roles"', '"stripeCustomerId"', '"device"', '"channel"', '"door"', '"paymentIntentId"', '"overtimePaymentIntentId"', '"refundId"', '"siret"', '"phone"', '"users"', '"reservations"',
            ] as $secret) {
                self::assertStringNotContainsString($secret, $body, $accept.': '.$secret);
            }
        }
    }

    public function testACustomerOnlyReadsTheirOwnReservations(): void
    {
        $owner = $this->createCustomer('owner@test.com');
        $other = $this->createCustomer('other@test.com');
        $locker = $this->createLocker();
        $mine = $this->reserve($owner, $locker, '2026-03-01T10:00:00+00:00');
        $theirs = $this->reserve($other, $locker, '2026-03-02T10:00:00+00:00');

        self::assertSame([$mine->getId()], array_column($this->getJson('/api/reservations', $this->tokenFor($owner)), 'id'));
        self::assertSame([$theirs->getId()], array_column($this->getJson('/api/reservations', $this->tokenFor($other)), 'id'));

        $response = $this->authedRequest('GET', '/api/reservations/'.$theirs->getId(), $this->tokenFor($owner));
        self::assertSame(Response::HTTP_NOT_FOUND, $response->getStatusCode());
        self::assertStringNotContainsString('other@test.com', $response->getContent(false));
    }

    public function testMostRecentReservationsComeFirst(): void
    {
        $customer = $this->createCustomer();
        $locker = $this->createLocker();
        $old = $this->reserve($customer, $locker, '2025-01-01T10:00:00+00:00');
        $future = $this->reserve($customer, $locker, '2027-01-01T10:00:00+00:00');
        $middle = $this->reserve($customer, $locker, '2026-01-01T10:00:00+00:00');
        // Same start as $middle, created later: the higher id comes first.
        $sameStart = $this->reserve($customer, $locker, '2026-01-01T10:00:00+00:00', '+1 hour');

        self::assertSame(
            [$future->getId(), $sameStart->getId(), $middle->getId(), $old->getId()],
            array_column($this->getJson('/api/reservations', $this->tokenFor($customer)), 'id'),
        );
    }

    public function testPagination(): void
    {
        $customer = $this->createCustomer();
        $locker = $this->createLocker();
        $start = new \DateTimeImmutable('2026-01-01T10:00:00+00:00');
        for ($i = 0; $i < 35; ++$i) {
            $this->em->persist((new Reservation())
                ->setCustomer($customer)
                ->setLocker($locker)
                ->setStartsAt($start->modify(sprintf('+%d days', $i)))
                ->setEndsAt($start->modify(sprintf('+%d days +2 hours', $i))));
        }
        $this->em->flush();
        $token = $this->tokenFor($customer);

        // 30 per page by default; page 1 holds the most recent ones.
        $first = $this->getJson('/api/reservations', $token);
        self::assertCount(30, $first);
        self::assertSame('2026-02-04T10:00:00+00:00', $first[0]['startsAt']);
        $second = $this->getJson('/api/reservations?page=2', $token);
        self::assertCount(5, $second);
        self::assertSame('2026-01-01T10:00:00+00:00', $second[4]['startsAt']);
        self::assertSame([], $this->getJson('/api/reservations?page=3', $token));

        // The client chooses the page size, capped at 100.
        self::assertCount(10, $this->getJson('/api/reservations?itemsPerPage=10', $token));
        self::assertCount(5, $this->getJson('/api/reservations?itemsPerPage=10&page=4', $token));
        self::assertCount(35, $this->getJson('/api/reservations?itemsPerPage=500', $token));
        self::assertSame([], $this->getJson('/api/reservations?itemsPerPage=0', $token));
        foreach (['itemsPerPage=-1', 'page=0', 'page=abc'] as $query) {
            self::assertSame(Response::HTTP_BAD_REQUEST, $this->authedRequest('GET', '/api/reservations?'.$query, $token)->getStatusCode(), $query);
        }

        // JSON-LD carries the total and the navigation links.
        $ld = $this->getJson('/api/reservations?itemsPerPage=10&page=2', $token, 'application/ld+json');
        self::assertSame(35, $ld['totalItems']);
        self::assertCount(10, $ld['member']);
        self::assertSame('/api/reservations?itemsPerPage=10&page=4', $ld['view']['last']);
        self::assertSame('/api/reservations?itemsPerPage=10&page=3', $ld['view']['next']);
    }

    public function testAPageCostsAConstantNumberOfQueries(): void
    {
        $customer = $this->createCustomer();
        $token = $this->tokenFor($customer);
        $this->reserve($customer, $this->createLocker(), '2026-01-01T10:00:00+00:00');
        $single = $this->countQueries('/api/reservations', $token);

        // 20 reservations on 20 lockers, each in its own bay, company and address.
        $customer = $this->em->find(Customer::class, $customer->getId());
        for ($i = 0; $i < 19; ++$i) {
            $this->reserve($customer, $this->createLocker(), sprintf('2026-02-%02dT10:00:00+00:00', $i + 1));
        }
        $many = $this->countQueries('/api/reservations', $token);
        self::assertCount(20, $this->getJson('/api/reservations', $token));

        self::assertSame($single, $many, 'The number of SQL queries must not grow with the page size.');
        // Customer loaded by the user provider, then the count and the page.
        self::assertSame(3, $many);
    }

    /**
     * SQL statements run by the request, read from the MariaDB session counter:
     * the client does not reboot the kernel, so the request shares the test's
     * connection.
     */
    private function countQueries(string $url, string $token): int
    {
        $this->em->clear();
        $before = $this->statementCount();
        $this->getJson($url, $token);

        // The second SHOW STATUS counts itself.
        return $this->statementCount() - $before - 1;
    }

    private function statementCount(): int
    {
        return (int) $this->em->getConnection()->fetchAssociative("SHOW SESSION STATUS LIKE 'Questions'")['Value'];
    }
}
