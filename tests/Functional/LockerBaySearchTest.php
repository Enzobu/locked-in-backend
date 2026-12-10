<?php

namespace App\Tests\Functional;

use App\Catalog\Domain\Entity\Locker;
use App\Catalog\Domain\Entity\LockerBay;
use App\Catalog\Domain\Entity\LockerBayAddress;
use App\Catalog\Domain\Entity\Specification;
use App\Catalog\Domain\Enum\LockerStatus;
use App\Identity\Domain\Entity\Customer;
use Symfony\Component\HttpFoundation\Response;

/**
 * #94: search of the locker bays with their stock (lockers, availability,
 * prices, sizes), filters, and availability of the lockers of a bay over a
 * time window, with the booking rules of #73.
 */
final class LockerBaySearchTest extends AbstractApiTestCase
{
    use ReservationFactory;

    private Customer $customer;
    private string $token;
    private Specification $small;
    private Specification $large;

    protected function setUp(): void
    {
        parent::setUp();
        $this->customer = $this->createCustomer();
        $this->token = $this->tokenFor($this->customer);
        $this->small = $this->specification('S', 30, 30, 40, false);
        $this->large = $this->specification('L', 60, 60, 60, true);
    }

    private function specification(string $name, int $width, int $height, int $depth, bool $rechargeable): Specification
    {
        $specification = (new Specification())->setName($name)->setWidth($width)->setHeight($height)->setDepth($depth)
            ->setMaterial('Steel')->setIsRechargeable($rechargeable);
        $this->em->persist($specification);
        $this->em->flush();

        return $specification;
    }

    /**
     * A bay of the company of a fresh locker (the locker is removed).
     */
    private function bay(string $name, string $city = 'Paris', string $latitude = '48.8566000', string $longitude = '2.3522000', ?int $min = 60, ?int $max = 720): LockerBay
    {
        $seed = $this->createLocker();
        $bay = $seed->getLockerBay();
        $this->em->remove($seed);
        $bay->setName($name)->setLatitude($latitude)->setLongitude($longitude)->setMinDuration($min)->setMaxDuration($max)
            ->setAddress(new LockerBayAddress('1', 'Rue du '.$name, '00000', $city, 'FR'));
        $this->em->flush();

        return $bay;
    }

    private function locker(LockerBay $bay, int $number, Specification $specification, int $priceCents = 1000, LockerStatus $status = LockerStatus::AVAILABLE): Locker
    {
        $locker = (new Locker())->setNumber($number)->setPriceCents($priceCents)->setSpecification($specification)
            ->setLockerBay($bay)->setStatus($status);
        $this->em->persist($locker);
        $this->em->flush();

        return $locker;
    }

    /**
     * @return array<mixed>
     */
    private function get(string $url, int $expectedStatus = Response::HTTP_OK, string $accept = 'application/json'): array
    {
        $response = $this->client->request('GET', $url, [
            'headers' => ['Authorization' => 'Bearer '.$this->token, 'Accept' => $accept],
        ]);
        self::assertSame($expectedStatus, $response->getStatusCode(), $url.' '.$response->getContent(false));

        return $response->toArray(false);
    }

    /**
     * @param array<mixed> $bays
     *
     * @return list<string>
     */
    private static function names(array $bays): array
    {
        return array_column($bays, 'name');
    }

    private function window(\DateTimeImmutable $start, \DateTimeImmutable $end): string
    {
        return 'startsAt='.urlencode($this->iso($start)).'&endsAt='.urlencode($this->iso($end));
    }

    private function at(int $hour, int $minute = 0): \DateTimeImmutable
    {
        return $this->future(1, $hour)->setTime($hour, $minute);
    }

    // --- Stock of a bay --------------------------------------------------

    public function testBayListsItsStockPricesAndSizes(): void
    {
        $bay = $this->bay('Gare');
        $this->locker($bay, 1, $this->large, 1500, LockerStatus::OUT_OF_ORDER);
        $this->locker($bay, 2, $this->small, 800);
        $this->locker($bay, 3, $this->small, 1000, LockerStatus::RESERVED);

        $item = $this->get('/api/locker_bays/'.$bay->getId());

        self::assertSame(['total' => 3, 'available' => 2, 'minPriceCents' => 800, 'maxPriceCents' => 1500], $item['lockers']);
        self::assertSame(['number' => '1', 'street' => 'Rue du Gare', 'postalCode' => '00000', 'city' => 'Paris', 'country' => 'FR', 'complement' => null], $item['address']);
        self::assertNull($item['distanceKm']);
        // Smallest volume first.
        self::assertSame([
            [
                'specification' => ['id' => $this->small->getId(), 'width' => 30, 'height' => 30, 'depth' => 40, 'material' => 'Steel', 'name' => 'S', 'rechargeable' => false],
                'lockers' => ['total' => 2, 'available' => 2, 'minPriceCents' => 800, 'maxPriceCents' => 1000],
            ],
            [
                'specification' => ['id' => $this->large->getId(), 'width' => 60, 'height' => 60, 'depth' => 60, 'material' => 'Steel', 'name' => 'L', 'rechargeable' => true],
                'lockers' => ['total' => 1, 'available' => 0, 'minPriceCents' => 1500, 'maxPriceCents' => 1500],
            ],
        ], $item['sizes']);

        self::assertSame([$item], $this->get('/api/locker_bays'));
    }

    public function testAReservationHoldingTheSlotMakesTheLockerUnavailableNow(): void
    {
        $bay = $this->bay('Gare');
        $lockers = [];
        foreach (['pending', 'confirmed', 'active', 'cancelled', 'expired', 'completed', 'free'] as $i => $state) {
            $lockers[$state] = $this->locker($bay, $i + 1, $this->small);
            if ($state !== 'free') {
                $this->createReservation($this->customer, $lockers[$state], $state);
            }
        }
        // Later today: does not hold the locker now.
        $this->createReservation($this->customer, $lockers['free'], 'confirmed', '+3 hours', '+5 hours');

        $item = $this->get('/api/locker_bays/'.$bay->getId());
        self::assertSame(7, $item['lockers']['total']);
        // cancelled, expired, completed and free
        self::assertSame(4, $item['lockers']['available']);
    }

    public function testExplicitWindowAppliesTheBookingRules(): void
    {
        $bay = $this->bay('Gare', min: 60, max: 240);
        $booked = $this->locker($bay, 1, $this->small);
        $this->locker($bay, 2, $this->small);
        $this->createReservation($this->customer, $booked, 'confirmed', $this->iso($this->at(10)), $this->iso($this->at(12)));
        $url = '/api/locker_bays/'.$bay->getId().'?';

        self::assertSame(2, $this->get('/api/locker_bays/'.$bay->getId())['lockers']['available'], 'now');
        self::assertSame(1, $this->get($url.$this->window($this->at(11), $this->at(13)))['lockers']['available'], 'overlap');
        self::assertSame(2, $this->get($url.$this->window($this->at(12), $this->at(14)))['lockers']['available'], 'touching');
        self::assertSame(0, $this->get($url.$this->window($this->at(14), $this->at(14, 30)))['lockers']['available'], 'shorter than the minimum');
        self::assertSame(0, $this->get($url.$this->window($this->at(13), $this->at(18)))['lockers']['available'], 'longer than the maximum');
        self::assertSame(2, $this->get($url.$this->window($this->at(13), $this->at(17)))['lockers']['available'], 'maximum');
    }

    public function testInvalidWindowIsRefused(): void
    {
        $bay = $this->bay('Gare');
        $this->locker($bay, 1, $this->small);
        $now = new \DateTimeImmutable();

        $cases = [
            'startsAt='.urlencode($this->iso($this->at(10))) => 'Both startsAt and endsAt are required.',
            'startsAt=tomorrow&endsAt=later' => 'startsAt must be an ISO 8601 date and time',
            $this->window($this->at(12), $this->at(10)) => 'end',
            $this->window($now->modify('-1 hour'), $now->modify('+1 hour')) => 'past',
            $this->window($now->modify('+91 days'), $now->modify('+91 days +2 hours')) => '90 days',
        ];

        foreach ($cases as $query => $detail) {
            foreach (['/api/locker_bays?', '/api/locker_bays/'.$bay->getId().'?', '/api/locker_bays/'.$bay->getId().'/availability?'] as $path) {
                $error = $this->get($path.$query, Response::HTTP_UNPROCESSABLE_ENTITY);
                self::assertStringContainsStringIgnoringCase($detail, $error['detail'], $path.$query);
            }
        }

        // An unencoded "+" arrives as a space: still accepted.
        $start = $this->at(10)->format('Y-m-d\TH:i:s').'+00:00';
        $end = $this->at(12)->format('Y-m-d\TH:i:s').'+00:00';
        $this->get('/api/locker_bays?startsAt='.$start.'&endsAt='.$end);
    }

    // --- Filters -------------------------------------------------------------

    public function testTextCityAndSizeFilters(): void
    {
        $gare = $this->bay('Gare du Nord', 'Paris');
        $this->locker($gare, 1, $this->small);
        $bellecour = $this->bay('Bellecour', 'Lyon');
        $this->locker($bellecour, 1, $this->large);
        $this->locker($bellecour, 2, $this->small);
        // No locker: never listed.
        $this->bay('Empty', 'Lyon');

        self::assertSame(['Bellecour', 'Gare du Nord'], self::names($this->get('/api/locker_bays')));
        self::assertSame(['Gare du Nord'], self::names($this->get('/api/locker_bays?q=nord')));
        self::assertSame(['Bellecour'], self::names($this->get('/api/locker_bays?q=lyon')), 'city');
        self::assertSame(['Bellecour'], self::names($this->get('/api/locker_bays?q=rue%20du%20bell')), 'street');
        self::assertSame(['Bellecour', 'Gare du Nord'], self::names($this->get('/api/locker_bays?q=company')), 'company name');
        self::assertSame([], $this->get('/api/locker_bays?q=%25'), 'LIKE wildcards are literal');
        self::assertSame(['Bellecour'], self::names($this->get('/api/locker_bays?city=LYON')));
        self::assertSame([], $this->get('/api/locker_bays?city=Ly'));

        $large = $this->get('/api/locker_bays?specificationId='.$this->large->getId());
        self::assertSame(['Bellecour'], self::names($large));
        self::assertSame(1, $large[0]['lockers']['total']);
        self::assertSame([$this->large->getId()], array_column(array_column($large[0]['sizes'], 'specification'), 'id'));

        self::assertSame(['Bellecour'], self::names($this->get('/api/locker_bays?rechargeable=true')));
        $notRechargeable = $this->get('/api/locker_bays?rechargeable=false');
        self::assertSame(['Bellecour', 'Gare du Nord'], self::names($notRechargeable));
        self::assertSame(1, $notRechargeable[0]['lockers']['total']);

        // Invalid filters are ignored.
        self::assertCount(2, $this->get('/api/locker_bays?specificationId=abc&rechargeable=maybe&available=no&latitude=x'));

        // The item keeps a bay without locker, with an empty stock.
        $empty = $this->get('/api/locker_bays/'.$gare->getId().'?specificationId='.$this->large->getId());
        self::assertSame(['total' => 0, 'available' => 0, 'minPriceCents' => null, 'maxPriceCents' => null], $empty['lockers']);
        self::assertSame([], $empty['sizes']);
    }

    public function testGeographicSearchIsSortedByDistance(): void
    {
        // Paris center, Gare de Lyon (~2.9 km), Versailles (~17 km), Lyon (~390 km).
        $this->locker($this->bay('Versailles', 'Versailles', '48.8049000', '2.1204000'), 1, $this->small);
        $this->locker($this->bay('Lyon', 'Lyon', '45.7640000', '4.8357000'), 1, $this->small);
        $this->locker($this->bay('Gare de Lyon', 'Paris', '48.8443000', '2.3744000'), 1, $this->small);
        $this->locker($this->bay('Chatelet', 'Paris', '48.8584000', '2.3470000'), 1, $this->small);

        $near = $this->get('/api/locker_bays?latitude=48.8566&longitude=2.3522');
        self::assertSame(['Chatelet', 'Gare de Lyon'], self::names($near));
        self::assertEqualsWithDelta(0.43, $near[0]['distanceKm'], 0.05);
        self::assertEqualsWithDelta(2.15, $near[1]['distanceKm'], 0.1);

        self::assertSame(['Chatelet', 'Gare de Lyon', 'Versailles'], self::names($this->get('/api/locker_bays?latitude=48.8566&longitude=2.3522&radius=20')));
        self::assertSame(['Chatelet', 'Gare de Lyon', 'Versailles'], self::names($this->get('/api/locker_bays?latitude=48.8566&longitude=2.3522&radius=1000')), 'radius capped at 100 km');

        // Without coordinates: by name, no distance.
        $all = $this->get('/api/locker_bays');
        self::assertSame(['Chatelet', 'Gare de Lyon', 'Lyon', 'Versailles'], self::names($all));
        self::assertSame([null, null, null, null], array_column($all, 'distanceKm'));
    }

    public function testAvailableFilterKeepsTheBaysWithAFreeLockerOverTheWindow(): void
    {
        $full = $this->bay('Full');
        $this->createReservation($this->customer, $this->locker($full, 1, $this->small), 'confirmed', $this->iso($this->at(9)), $this->iso($this->at(18)));
        $broken = $this->bay('Broken');
        $this->locker($broken, 1, $this->small, status: LockerStatus::OFFLINE);
        $open = $this->bay('Open');
        $this->locker($open, 1, $this->small);
        $short = $this->bay('Short', max: 60);
        $this->locker($short, 1, $this->small);

        $window = $this->window($this->at(10), $this->at(12));

        self::assertSame(['Broken', 'Full', 'Open', 'Short'], self::names($this->get('/api/locker_bays?'.$window)));
        self::assertSame(['Open'], self::names($this->get('/api/locker_bays?available=true&'.$window)));
        // Now: the reservation of "Full" starts tomorrow.
        self::assertSame(['Full', 'Open', 'Short'], self::names($this->get('/api/locker_bays?available=true')));
    }

    public function testPagination(): void
    {
        foreach (['A', 'B', 'C'] as $name) {
            $this->locker($this->bay($name), 1, $this->small);
        }

        self::assertSame(['A', 'B'], self::names($this->get('/api/locker_bays?itemsPerPage=2')));
        self::assertSame(['C'], self::names($this->get('/api/locker_bays?itemsPerPage=2&page=2')));

        $ld = $this->get('/api/locker_bays?itemsPerPage=2&available=true', accept: 'application/ld+json');
        self::assertSame(3, $ld['totalItems']);
        self::assertCount(2, $ld['member']);
        self::assertSame('/api/locker_bays/'.$this->em->getRepository(LockerBay::class)->findOneBy(['name' => 'A'])->getId(), $ld['member'][0]['@id']);
    }

    public function testASearchPageCostsAConstantNumberOfQueries(): void
    {
        $this->locker($this->bay('First'), 1, $this->small);
        $single = $this->countQueries('/api/locker_bays?latitude=48.85&longitude=2.35');
        $this->small = $this->em->find(Specification::class, $this->small->getId());
        $this->large = $this->em->find(Specification::class, $this->large->getId());
        $this->customer = $this->em->find(Customer::class, $this->customer->getId());

        for ($i = 0; $i < 10; ++$i) {
            $bay = $this->bay('Bay '.$i);
            $this->locker($bay, 1, $this->small);
            $this->createReservation($this->customer, $this->locker($bay, 2, $this->large));
        }
        $many = $this->countQueries('/api/locker_bays?latitude=48.85&longitude=2.35');
        self::assertCount(11, $this->get('/api/locker_bays'));

        self::assertSame($single, $many, 'The number of SQL queries must not grow with the page size.');
        // Customer, slots held (Booking), count, page, sizes, bays.
        self::assertSame(6, $many);
    }

    // --- Availability of the lockers of a bay ----------------------------

    public function testAvailabilityOfTheLockersOfABay(): void
    {
        $bay = $this->bay('Gare', max: 240);
        $booked = $this->locker($bay, 3, $this->small, 900);
        $this->locker($bay, 1, $this->small, 800);
        $this->locker($bay, 2, $this->large, 1500, LockerStatus::OUT_OF_ORDER);
        $this->createReservation($this->customer, $booked, 'pending', $this->iso($this->at(11)), $this->iso($this->at(12)));

        $availability = $this->get('/api/locker_bays/'.$bay->getId().'/availability?'.$this->window($this->at(10), $this->at(12)));

        self::assertSame(['id', 'startsAt', 'endsAt', 'durationMinutes', 'durationAllowed', 'availableLockers', 'lockers'], array_keys($availability));
        self::assertSame($bay->getId(), $availability['id']);
        self::assertSame(120, $availability['durationMinutes']);
        self::assertTrue($availability['durationAllowed']);
        self::assertSame(1, $availability['availableLockers']);
        self::assertSame([1, 2, 3], array_column($availability['lockers'], 'number'));
        self::assertSame([true, false, false], array_column($availability['lockers'], 'available'));
        self::assertSame([null, 'out_of_service', 'booked'], array_column($availability['lockers'], 'unavailableReason'));
        self::assertSame(['id', 'number', 'specification', 'priceCents', 'available', 'unavailableReason'], array_keys($availability['lockers'][0]));
        self::assertSame(800, $availability['lockers'][0]['priceCents']);
        self::assertSame('S', $availability['lockers'][0]['specification']['name']);

        $tooLong = $this->get('/api/locker_bays/'.$bay->getId().'/availability?'.$this->window($this->at(10), $this->at(15)));
        self::assertFalse($tooLong['durationAllowed']);
        self::assertSame(0, $tooLong['availableLockers']);
        self::assertSame(['duration_not_allowed', 'out_of_service', 'duration_not_allowed'], array_column($tooLong['lockers'], 'unavailableReason'), 'out of service first, as when booking');

        $small = $this->get('/api/locker_bays/'.$bay->getId().'/availability?specificationId='.$this->small->getId().'&'.$this->window($this->at(10), $this->at(12)));
        self::assertSame([1, 3], array_column($small['lockers'], 'number'));
        $rechargeable = $this->get('/api/locker_bays/'.$bay->getId().'/availability?rechargeable=true&'.$this->window($this->at(10), $this->at(12)));
        self::assertSame([2], array_column($rechargeable['lockers'], 'number'));

        $this->get('/api/locker_bays/999999/availability?'.$this->window($this->at(10), $this->at(12)), Response::HTTP_NOT_FOUND);
        $this->get('/api/locker_bays/'.$bay->getId().'/availability', Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    public function testSearchRequiresAnAuthenticatedCustomer(): void
    {
        $bay = $this->bay('Gare');

        foreach (['/api/locker_bays', '/api/locker_bays/'.$bay->getId(), '/api/locker_bays/'.$bay->getId().'/availability'] as $url) {
            $response = $this->client->request('GET', $url, ['headers' => ['Accept' => 'application/json']]);
            self::assertSame(Response::HTTP_UNAUTHORIZED, $response->getStatusCode(), $url);
        }
    }

    private function countQueries(string $url): int
    {
        $this->em->clear();
        $connection = $this->em->getConnection();
        $before = (int) $connection->fetchAssociative("SHOW SESSION STATUS LIKE 'Questions'")['Value'];
        $this->get($url);

        // The second SHOW STATUS counts itself.
        return (int) $connection->fetchAssociative("SHOW SESSION STATUS LIKE 'Questions'")['Value'] - $before - 1;
    }
}
