<?php

namespace App\Tests\Functional;

use App\Booking\Domain\Entity\Reservation;
use App\Catalog\Domain\Entity\Locker;
use App\Catalog\Domain\Enum\LockerStatus;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\RouterInterface;

/**
 * #104: Catalog is exposed through read-only DTOs (locker bays, lockers,
 * specifications). No hardware id, no internal company data, no write
 * operation (#56).
 */
final class CatalogReadTest extends AbstractApiTestCase
{
    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->token = $this->tokenFor($this->createCustomer());
    }

    /**
     * @return array<mixed>
     */
    private function getJson(string $url, int $expectedStatus = Response::HTTP_OK, string $accept = 'application/json'): array
    {
        $response = $this->client->request('GET', $url, [
            'headers' => ['Authorization' => 'Bearer '.$this->token, 'Accept' => $accept],
        ]);
        self::assertSame($expectedStatus, $response->getStatusCode(), $url);

        return $response->toArray(false);
    }

    public function testLockerBayExposesLocationDurationsAndPublicCompanyOnly(): void
    {
        $locker = $this->createLocker(minDuration: 30, maxDuration: 240, surchargePercent: 15);
        $bay = $locker->getLockerBay();

        $item = $this->getJson('/api/locker_bays/'.$bay->getId());

        self::assertSame(
            ['id', 'name', 'latitude', 'longitude', 'address', 'company', 'maxDuration', 'minDuration', 'overtimeSurchargePercent', 'distanceKm', 'lockers', 'sizes', 'createdAt', 'updatedAt'],
            array_keys($item),
        );
        // The bay's own address (#94), not the company's head office.
        self::assertSame(['number' => '5', 'street' => 'Station Sq', 'postalCode' => '75010', 'city' => 'Paris', 'country' => 'FR', 'complement' => null], $item['address']);
        self::assertSame($bay->getId(), $item['id']);
        self::assertSame('48.8566000', $item['latitude']);
        self::assertSame('2.3522000', $item['longitude']);
        self::assertSame(240, $item['maxDuration']);
        self::assertSame(30, $item['minDuration']);
        self::assertSame(15, $item['overtimeSurchargePercent']);

        // Public identity only: no SIRET, APE code, phone, legal form, users nor head office.
        self::assertSame(['id', 'name', 'siren'], array_keys($item['company']));
        self::assertSame($bay->getCompany()->getSiren(), $item['company']['siren']);

        $collection = $this->getJson('/api/locker_bays');
        self::assertCount(1, $collection);
        self::assertSame($item, $collection[0]);
    }

    public function testLockerExposesSpecificationAndBayButNotItsDoor(): void
    {
        $locker = $this->createLocker(priceCents: 1500);
        $this->wireLocker($locker, 'device-secret');
        $locker->getSpecification()->setIsRechargeable(true);
        $this->em->flush();

        $item = $this->getJson('/api/lockers/'.$locker->getId());

        self::assertSame(
            ['id', 'number', 'specification', 'priceCents', 'lockerBay', 'status', 'createdAt', 'updatedAt'],
            array_keys($item),
        );
        self::assertSame(1500, $item['priceCents']);
        self::assertSame('available', $item['status']);
        self::assertSame(
            ['id' => $locker->getSpecification()->getId(), 'width' => 35, 'height' => 30, 'depth' => 45, 'material' => 'Steel', 'name' => $locker->getSpecification()->getName(), 'rechargeable' => true],
            $item['specification'],
        );
        $bay = $locker->getLockerBay();
        $company = $bay->getCompany();
        self::assertSame(
            [
                'id' => $bay->getId(),
                'name' => $bay->getName(),
                'latitude' => '48.8566000',
                'longitude' => '2.3522000',
                'address' => ['number' => '5', 'street' => 'Station Sq', 'postalCode' => '75010', 'city' => 'Paris', 'country' => 'FR'],
                'minDuration' => 60,
                'maxDuration' => 720,
                'overtimeSurchargePercent' => 0,
                'company' => [
                    'id' => $company->getId(),
                    'name' => $company->getName(),
                    'siren' => $company->getSiren(),
                ],
            ],
            $item['lockerBay'],
        );
        foreach ([$company->getSiret(), '0102030405', 'SAS', '6201Z'] as $private) {
            self::assertStringNotContainsString($private, json_encode($item, JSON_THROW_ON_ERROR));
        }
        self::assertStringNotContainsString('device-secret', json_encode($item));
        self::assertStringNotContainsString('device-1', json_encode($item));

        $locker->setLastSeenAt(new \DateTimeImmutable('2026-01-02T03:04:05+00:00'));
        $this->em->flush();
        self::assertSame('2026-01-02T03:04:05+00:00', $this->getJson('/api/lockers/'.$locker->getId())['lastSeenAt']);
    }

    public function testLockerCollectionCanBeFilteredByBay(): void
    {
        $first = $this->createLocker();
        $second = $this->createLocker(LockerStatus::OUT_OF_ORDER);

        $all = $this->getJson('/api/lockers');
        self::assertSame([$first->getId(), $second->getId()], array_column($all, 'id'));

        $filtered = $this->getJson('/api/lockers?lockerBayId='.$second->getLockerBay()->getId());
        self::assertSame([$second->getId()], array_column($filtered, 'id'));
        self::assertSame('out_of_order', $filtered[0]['status']);

        self::assertSame([], $this->getJson('/api/lockers?lockerBayId=999999'));

        // Not a positive integer: the filter is ignored, as before.
        foreach (['abc', '-1', '', '1.5'] as $invalid) {
            self::assertCount(2, $this->getJson('/api/lockers?lockerBayId='.urlencode($invalid)), $invalid);
        }
    }

    public function testSpecificationIsReadable(): void
    {
        $specification = $this->createLocker()->getSpecification();

        $item = $this->getJson('/api/specifications/'.$specification->getId());

        self::assertSame(
            ['id' => $specification->getId(), 'width' => 35, 'height' => 30, 'depth' => 45, 'material' => 'Steel', 'name' => $specification->getName(), 'rechargeable' => false],
            $item,
        );
        self::assertSame([$item], $this->getJson('/api/specifications'));
    }

    public function testJsonLdKeepsTheResourceIris(): void
    {
        $locker = $this->createLocker();

        $item = $this->getJson('/api/lockers/'.$locker->getId(), accept: 'application/ld+json');
        self::assertSame('/api/lockers/'.$locker->getId(), $item['@id']);
        self::assertSame('Locker', $item['@type']);
        self::assertSame('/api/specifications/'.$locker->getSpecification()->getId(), $item['specification']['@id']);

        $collection = $this->getJson('/api/locker_bays', accept: 'application/ld+json');
        self::assertSame(1, $collection['totalItems']);
        self::assertSame('/api/locker_bays/'.$locker->getLockerBay()->getId(), $collection['member'][0]['@id']);
    }

    public function testCollectionsArePaginatedByThirty(): void
    {
        $first = $this->createLocker();
        $bay = $first->getLockerBay();
        for ($number = 100; $number < 130; ++$number) {
            $this->em->persist((new Locker())
                ->setNumber($number)
                ->setPriceCents(1000)
                ->setSpecification($first->getSpecification())
                ->setLockerBay($bay));
        }
        $this->em->flush();

        self::assertCount(30, $this->getJson('/api/lockers'));
        self::assertCount(1, $this->getJson('/api/lockers?page=2'));
        self::assertCount(1, $this->getJson('/api/lockers?lockerBayId='.$bay->getId().'&page=2'));

        $jsonLd = $this->getJson('/api/lockers?page=2', accept: 'application/ld+json');
        self::assertSame(31, $jsonLd['totalItems']);
        self::assertSame('/api/lockers?page=1', $jsonLd['view']['first']);

        $this->getJson('/api/lockers?page=0', Response::HTTP_BAD_REQUEST);
    }

    public function testUnknownItemsReturn404(): void
    {
        foreach (['/api/lockers/999999', '/api/locker_bays/999999', '/api/specifications/999999', '/api/lockers/abc'] as $url) {
            $this->getJson($url, Response::HTTP_NOT_FOUND);
        }
    }

    public function testCatalogRequiresAnAuthenticatedCustomer(): void
    {
        $locker = $this->createLocker();

        foreach (['/api/lockers', '/api/lockers/'.$locker->getId(), '/api/locker_bays', '/api/specifications'] as $url) {
            $response = $this->client->request('GET', $url, ['headers' => ['Accept' => 'application/json']]);
            self::assertSame(Response::HTTP_UNAUTHORIZED, $response->getStatusCode(), $url);
        }
    }

    public function testWritesAreRefused(): void
    {
        $locker = $this->createLocker();
        $bay = $locker->getLockerBay();
        $specification = $locker->getSpecification();
        $company = $bay->getCompany();

        $requests = [
            ['POST', '/api/lockers'],
            ['PUT', '/api/lockers/'.$locker->getId()],
            ['PATCH', '/api/lockers/'.$locker->getId()],
            ['DELETE', '/api/lockers/'.$locker->getId()],
            ['POST', '/api/locker_bays'],
            ['PATCH', '/api/locker_bays/'.$bay->getId()],
            ['DELETE', '/api/locker_bays/'.$bay->getId()],
            ['POST', '/api/specifications'],
            ['PATCH', '/api/specifications/'.$specification->getId()],
            ['DELETE', '/api/specifications/'.$specification->getId()],
            ['GET', '/api/companies'],
            ['GET', '/api/companies/'.$company->getId()],
            ['POST', '/api/companies'],
            ['PATCH', '/api/companies/'.$company->getId()],
            ['DELETE', '/api/companies/'.$company->getId()],
        ];

        foreach ($requests as [$method, $url]) {
            $status = $this->authedRequest($method, $url, $this->token, ['name' => 'Hacked', 'priceCents' => 1], $method === 'PATCH' ? 'application/merge-patch+json' : null)->getStatusCode();
            self::assertContains($status, [Response::HTTP_NOT_FOUND, Response::HTTP_METHOD_NOT_ALLOWED], $method.' '.$url);
        }

        $this->em->clear();
        $reloaded = $this->em->find(Locker::class, $locker->getId());
        self::assertSame(1200, $reloaded->getPriceCents());
        self::assertSame($bay->getName(), $reloaded->getLockerBay()->getName());
        self::assertSame($company->getName(), $reloaded->getLockerBay()->getCompany()->getName());
        self::assertSame($specification->getName(), $reloaded->getSpecification()->getName());
    }

    public function testNoCatalogWriteRouteRemains(): void
    {
        $router = static::getContainer()->get(RouterInterface::class);

        foreach ($router->getRouteCollection() as $name => $route) {
            if (preg_match('#^/api/(lockers|locker_bays|specifications|companies)\b#', $route->getPath()) !== 1) {
                continue;
            }
            self::assertSame(['GET'], $route->getMethods(), $name.' '.$route->getPath());
        }
    }

    public function testReservationReferencesItsLockerByIriAndEmbedsIt(): void
    {
        $locker = $this->createLocker();
        $this->wireLocker($locker, 'device-secret');

        $this->useInMemoryPaymentGateway();
        $created = $this->holdSlot($this->token, '/api/lockers/'.$locker->getId(), $this->future(2), $this->future(2, 12));
        self::assertSame(Response::HTTP_CREATED, $created->getStatusCode());
        $id = $created->toArray()['reservationId'];

        $read = $this->authedRequest('GET', '/api/reservations/'.$id, $this->token);
        self::assertSame($locker->getId(), $read->toArray()['locker']['id']);
        self::assertStringNotContainsString('device-secret', $read->getContent());

        $this->em->clear();
        self::assertSame($locker->getId(), $this->em->find(Reservation::class, $id)->getLocker()->getId());
    }

    public function testReservationRejectsAnythingButALockerIri(): void
    {
        $locker = $this->createLocker();

        $cases = [
            ['/api/lockers/999999', 'Locker not found.', Response::HTTP_BAD_REQUEST],
            ['/api/specifications/'.$locker->getSpecification()->getId(), 'Locker not found.', Response::HTTP_BAD_REQUEST],
            ['garbage', 'Locker not found.', Response::HTTP_BAD_REQUEST],
            // Not a string: a type error on the field (#84).
            [42, null, Response::HTTP_UNPROCESSABLE_ENTITY],
            // A nested document used to be denormalized into a new Locker.
            [['number' => 99, 'priceCents' => 1], null, Response::HTTP_UNPROCESSABLE_ENTITY],
        ];

        $this->useInMemoryPaymentGateway();
        foreach ($cases as [$value, $detail, $status]) {
            $response = $this->authedRequest('POST', '/api/payments/intents', $this->token, [
                'locker' => $value,
                'startsAt' => $this->iso($this->future(2)),
                'endsAt' => $this->iso($this->future(2, 12)),
                'offSessionConsent' => true,
            ]);
            self::assertSame($status, $response->getStatusCode(), json_encode($value));
            if ($detail !== null) {
                self::assertStringContainsString($detail, $response->toArray(false)['detail']);
            }
        }

        $this->em->clear();
        self::assertSame(1, $this->em->getRepository(Locker::class)->count([]));
        self::assertSame(0, $this->em->getRepository(Reservation::class)->count([]));
    }
}
