<?php

namespace App\Tests\Functional\Admin;

use App\Catalog\Domain\Entity\Locker;
use App\Catalog\Domain\Entity\LockerBay;
use App\Catalog\Domain\Enum\LockerStatus;
use Symfony\Component\HttpFoundation\Response;

/**
 * Admin API of the Catalog module (#108): companies, locker bays, lockers,
 * with the access rules of #61.
 */
final class AdminCatalogApiTest extends AbstractAdminApiTestCase
{
    private const COMPANY = [
        'name' => 'Acme',
        'siret' => '12345678900011',
        'siren' => '123456789',
        'ape' => '6201Z',
        'juridicForm' => 'SAS',
        'phone' => '0102030405',
        'address' => ['number' => '3', 'street' => 'Rue de la Paix', 'city' => 'Paris', 'country' => 'FR'],
    ];

    // --- Access to the admin API ------------------------------------------

    public function testAdminApiRequiresAToken(): void
    {
        foreach (['/api/admin/companies', '/api/admin/locker-bays', '/api/admin/lockers'] as $url) {
            self::assertSame(Response::HTTP_UNAUTHORIZED, $this->as(null, 'GET', $url)->getStatusCode(), $url);
        }
    }

    public function testCustomerTokenIsRefused(): void
    {
        foreach (['/api/admin/companies', '/api/admin/locker-bays', '/api/admin/lockers'] as $url) {
            self::assertSame(Response::HTTP_UNAUTHORIZED, $this->asCustomer($this->customerA, 'GET', $url)->getStatusCode(), $url);
        }
    }

    // --- Companies: platform admins only ----------------------------------

    public function testOperatorCannotReadOrWriteCompanies(): void
    {
        $id = $this->companyA->getId();
        self::assertSame(Response::HTTP_FORBIDDEN, $this->as($this->operatorA, 'GET', '/api/admin/companies')->getStatusCode());
        self::assertSame(Response::HTTP_FORBIDDEN, $this->as($this->operatorA, 'GET', '/api/admin/companies/'.$id)->getStatusCode());
        self::assertSame(Response::HTTP_FORBIDDEN, $this->as($this->operatorA, 'POST', '/api/admin/companies', self::COMPANY)->getStatusCode());
        self::assertSame(Response::HTTP_FORBIDDEN, $this->as($this->operatorA, 'PATCH', '/api/admin/companies/'.$id, ['name' => 'X'])->getStatusCode());
    }

    public function testAdminListsCompaniesWithPaginationAndSearch(): void
    {
        $response = $this->as($this->admin, 'GET', '/api/admin/companies');

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        $body = $response->toArray();
        // companies A, B and the admin's own company
        self::assertSame(3, $body['totalItems']);

        $search = $this->as($this->admin, 'GET', '/api/admin/companies?q='.urlencode($this->companyA->getSiren()))->toArray();
        self::assertSame([$this->companyA->getId()], array_column($search['member'], 'id'));
    }

    public function testAdminCreatesAndUpdatesACompany(): void
    {
        $created = $this->as($this->admin, 'POST', '/api/admin/companies', self::COMPANY);

        self::assertSame(Response::HTTP_CREATED, $created->getStatusCode());
        $body = $created->toArray();
        self::assertSame('Acme', $body['name']);
        self::assertSame('Paris', $body['address']['city']);
        self::assertSame(0, $body['lockerBayCount']);

        $updated = $this->as($this->admin, 'PATCH', '/api/admin/companies/'.$body['id'], [
            'phone' => '0600000000',
            'address' => ['street' => 'Rue Neuve', 'city' => 'Lyon', 'country' => 'FR'],
        ]);

        self::assertSame(Response::HTTP_OK, $updated->getStatusCode());
        self::assertSame('0600000000', $updated->toArray()['phone']);
        self::assertSame('Acme', $updated->toArray()['name']);
        self::assertSame('Lyon', $updated->toArray()['address']['city']);
        // the address is edited in place
        self::assertSame($body['address']['id'], $updated->toArray()['address']['id']);
    }

    public function testCompanyValidationAndDuplicates(): void
    {
        $invalid = $this->as($this->admin, 'POST', '/api/admin/companies', ['siret' => '12'] + self::COMPANY);
        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $invalid->getStatusCode());
        self::assertSame('siret', $invalid->toArray(false)['violations'][0]['propertyPath']);

        $duplicate = $this->as($this->admin, 'POST', '/api/admin/companies', ['siret' => $this->companyA->getSiret()] + self::COMPANY);
        self::assertSame(Response::HTTP_CONFLICT, $duplicate->getStatusCode());

        self::assertSame(Response::HTTP_NOT_FOUND, $this->as($this->admin, 'PATCH', '/api/admin/companies/999999', ['name' => 'X'])->getStatusCode());
    }

    // --- Locker bays ------------------------------------------------------

    public function testOperatorOnlySeesTheBaysOfItsCompany(): void
    {
        $bayA = $this->lockerA->getLockerBay()->getId();
        $bayB = $this->lockerB->getLockerBay()->getId();

        $list = $this->as($this->operatorA, 'GET', '/api/admin/locker-bays');
        self::assertSame(Response::HTTP_OK, $list->getStatusCode());
        self::assertSame([$bayA], self::ids($list));

        // filtering on another company does not widen the scope
        self::assertSame([], self::ids($this->as($this->operatorA, 'GET', '/api/admin/locker-bays?companyId='.$this->companyB->getId())));

        self::assertSame(Response::HTTP_OK, $this->as($this->operatorA, 'GET', '/api/admin/locker-bays/'.$bayA)->getStatusCode());
        self::assertSame(Response::HTTP_NOT_FOUND, $this->as($this->operatorA, 'GET', '/api/admin/locker-bays/'.$bayB)->getStatusCode());
    }

    public function testAdminSeesEveryBay(): void
    {
        $response = $this->as($this->admin, 'GET', '/api/admin/locker-bays');

        self::assertCount(2, self::ids($response));
        $bayB = $this->as($this->admin, 'GET', '/api/admin/locker-bays/'.$this->lockerB->getLockerBay()->getId())->toArray();
        self::assertSame($this->companyB->getId(), $bayB['company']['id']);
        self::assertSame(
            ['total' => 1, 'available' => 0, 'reserved' => 0, 'occupied' => 0, 'outOfOrder' => 1, 'offline' => 0, 'openDoors' => 0],
            array_diff_key($bayB['lockers'], ['@id' => true, '@type' => true]),
        );
    }

    /**
     * #97: the lockers counted for each bay are loaded for the whole page at once.
     */
    public function testABayPageCostsAConstantNumberOfQueries(): void
    {
        $few = $this->countQueries('/api/admin/locker-bays');
        for ($i = 0; $i < 5; ++$i) {
            $this->createLocker(LockerStatus::AVAILABLE);
        }
        $many = $this->countQueries('/api/admin/locker-bays');

        self::assertCount(7, self::ids($this->as($this->admin, 'GET', '/api/admin/locker-bays')));
        self::assertSame($few, $many, 'The number of SQL queries must not grow with the page size.');
    }

    public function testOnlyAdminsCreateAndEditBays(): void
    {
        $payload = ['companyId' => $this->companyA->getId(), 'name' => 'North', 'latitude' => 48.85, 'longitude' => 2.35];

        self::assertSame(Response::HTTP_FORBIDDEN, $this->as($this->operatorA, 'POST', '/api/admin/locker-bays', $payload)->getStatusCode());
        $bayA = $this->lockerA->getLockerBay()->getId();
        self::assertSame(Response::HTTP_FORBIDDEN, $this->as($this->operatorA, 'PATCH', '/api/admin/locker-bays/'.$bayA, ['name' => 'X'])->getStatusCode());

        $created = $this->as($this->admin, 'POST', '/api/admin/locker-bays', $payload);
        self::assertSame(Response::HTTP_CREATED, $created->getStatusCode());
        self::assertSame('48.8500000', $created->toArray()['latitude']);
        self::assertSame(0, $created->toArray()['overtimeSurchargePercent']);

        self::assertSame(Response::HTTP_CONFLICT, $this->as($this->admin, 'POST', '/api/admin/locker-bays', $payload)->getStatusCode());
        self::assertSame(
            Response::HTTP_UNPROCESSABLE_ENTITY,
            $this->as($this->admin, 'POST', '/api/admin/locker-bays', ['companyId' => 999999] + $payload)->getStatusCode(),
        );

        $renamed = $this->as($this->admin, 'PATCH', '/api/admin/locker-bays/'.$created->toArray()['id'], ['name' => 'South']);
        self::assertSame(Response::HTTP_OK, $renamed->getStatusCode());
        self::assertSame('South', $renamed->toArray()['name']);
        self::assertSame('48.8500000', $renamed->toArray()['latitude']);
    }

    public function testBayAddressDefaultsToTheCompanyAndCanBeReplaced(): void
    {
        $payload = ['companyId' => $this->companyA->getId(), 'name' => 'North', 'latitude' => 48.85, 'longitude' => 2.35];

        // Without an address, the bay starts at the company's (#94).
        $created = $this->as($this->admin, 'POST', '/api/admin/locker-bays', $payload)->toArray();
        self::assertSame(['number' => '1', 'street' => 'Main St', 'postalCode' => null, 'city' => 'Paris', 'country' => 'FR', 'complement' => null], array_diff_key($created['address'], ['@type' => true, '@id' => true]));

        $address = ['number' => '2', 'street' => ' Gare de Lyon ', 'postalCode' => '75012', 'city' => 'Paris', 'country' => 'FR', 'complement' => 'Hall 1'];
        $own = $this->as($this->admin, 'POST', '/api/admin/locker-bays', ['name' => 'Station', 'address' => $address] + $payload);
        self::assertSame(Response::HTTP_CREATED, $own->getStatusCode());
        self::assertSame('Gare de Lyon', $own->toArray()['address']['street']);

        $moved = $this->as($this->admin, 'PATCH', '/api/admin/locker-bays/'.$created['id'], ['address' => ['street' => 'Quai 3', 'city' => 'Lyon', 'country' => 'FR']]);
        self::assertSame(Response::HTTP_OK, $moved->getStatusCode());
        self::assertSame(['number' => null, 'street' => 'Quai 3', 'postalCode' => null, 'city' => 'Lyon', 'country' => 'FR', 'complement' => null], array_diff_key($moved->toArray()['address'], ['@type' => true, '@id' => true]));
        self::assertSame('North', $moved->toArray()['name']);

        $invalid = $this->as($this->admin, 'PATCH', '/api/admin/locker-bays/'.$created['id'], ['address' => ['street' => '', 'city' => 'Lyon', 'country' => 'FR', 'postalCode' => str_repeat('9', 21)]]);
        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $invalid->getStatusCode());
        self::assertEqualsCanonicalizing(['address.street', 'address.postalCode'], array_column($invalid->toArray(false)['violations'], 'propertyPath'));
    }

    public function testOperatorSetsTheSettingsOfItsBaysOnly(): void
    {
        $bayA = $this->lockerA->getLockerBay()->getId();
        $bayB = $this->lockerB->getLockerBay()->getId();
        $settings = ['minDuration' => 30, 'maxDuration' => null, 'overtimeSurchargePercent' => 25];

        $response = $this->as($this->operatorA, 'PUT', '/api/admin/locker-bays/'.$bayA.'/settings', $settings);
        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertSame(30, $response->toArray()['minDuration']);
        self::assertNull($response->toArray()['maxDuration']);
        self::assertSame(25, $response->toArray()['overtimeSurchargePercent']);

        self::assertSame(Response::HTTP_NOT_FOUND, $this->as($this->operatorA, 'PUT', '/api/admin/locker-bays/'.$bayB.'/settings', $settings)->getStatusCode());
        // platform admins may change the surcharge too (it was refused to them in the Twig back office, #89)
        self::assertSame(Response::HTTP_OK, $this->as($this->admin, 'PUT', '/api/admin/locker-bays/'.$bayB.'/settings', $settings)->getStatusCode());
    }

    public function testBaySettingsAreValidated(): void
    {
        $bayA = '/api/admin/locker-bays/'.$this->lockerA->getLockerBay()->getId().'/settings';

        $range = $this->as($this->operatorA, 'PUT', $bayA, ['minDuration' => 120, 'maxDuration' => 60, 'overtimeSurchargePercent' => 0]);
        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $range->getStatusCode());

        $negative = $this->as($this->operatorA, 'PUT', $bayA, ['minDuration' => 10, 'overtimeSurchargePercent' => -5]);
        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $negative->getStatusCode());
        self::assertSame('overtimeSurchargePercent', $negative->toArray(false)['violations'][0]['propertyPath']);

        $missing = $this->as($this->operatorA, 'PUT', $bayA, ['minDuration' => 10]);
        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $missing->getStatusCode());

        $extra = $this->as($this->operatorA, 'PUT', $bayA, ['overtimeSurchargePercent' => 0, 'name' => 'Renamed']);
        self::assertSame(Response::HTTP_BAD_REQUEST, $extra->getStatusCode());
    }

    // --- Lockers ----------------------------------------------------------

    public function testOperatorOnlySeesTheLockersOfItsCompany(): void
    {
        $list = $this->as($this->operatorA, 'GET', '/api/admin/lockers');
        self::assertSame([$this->lockerA->getId()], self::ids($list));

        $detail = $this->as($this->operatorA, 'GET', '/api/admin/lockers/'.$this->lockerA->getId());
        self::assertSame(Response::HTTP_OK, $detail->getStatusCode());
        self::assertSame($this->companyA->getId(), $detail->toArray()['lockerBay']['company']['id']);
        self::assertArrayHasKey('door', $detail->toArray());
        self::assertNull($detail->toArray()['door']);

        self::assertSame(Response::HTTP_NOT_FOUND, $this->as($this->operatorA, 'GET', '/api/admin/lockers/'.$this->lockerB->getId())->getStatusCode());
    }

    public function testAdminFiltersLockersByBayAndStatus(): void
    {
        self::assertCount(2, self::ids($this->as($this->admin, 'GET', '/api/admin/lockers')));
        self::assertSame([$this->lockerB->getId()], self::ids($this->as($this->admin, 'GET', '/api/admin/lockers?status=out_of_order')));
        self::assertSame(
            [$this->lockerA->getId()],
            self::ids($this->as($this->admin, 'GET', '/api/admin/lockers?lockerBayId='.$this->lockerA->getLockerBay()->getId())),
        );
    }

    public function testSearchOnBaysAndLockers(): void
    {
        $this->wireLocker($this->lockerB, 'Board-Search');

        self::assertSame([$this->lockerB->getId()], self::ids($this->as($this->admin, 'GET', '/api/admin/lockers?q=board-search')));
        self::assertSame([$this->lockerA->getId()], self::ids($this->as($this->admin, 'GET', '/api/admin/lockers?q='.$this->lockerA->getNumber())));
        self::assertSame(
            [$this->lockerA->getLockerBay()->getId()],
            self::ids($this->as($this->admin, 'GET', '/api/admin/locker-bays?q='.urlencode($this->lockerA->getLockerBay()->getName()))),
        );
        self::assertSame(
            [$this->lockerB->getLockerBay()->getId()],
            self::ids($this->as($this->admin, 'GET', '/api/admin/locker-bays?companyId='.$this->companyB->getId())),
        );
    }

    public function testOnlyAdminsCreateAndEditLockers(): void
    {
        $payload = [
            'lockerBayId' => $this->lockerA->getLockerBay()->getId(),
            'number' => 42,
            'specificationId' => $this->lockerA->getSpecification()->getId(),
            'priceCents' => 1500,
        ];

        self::assertSame(Response::HTTP_FORBIDDEN, $this->as($this->operatorA, 'POST', '/api/admin/lockers', $payload)->getStatusCode());
        self::assertSame(Response::HTTP_FORBIDDEN, $this->as($this->operatorA, 'PATCH', '/api/admin/lockers/'.$this->lockerA->getId(), ['number' => 7])->getStatusCode());

        $created = $this->as($this->admin, 'POST', '/api/admin/lockers', $payload);
        self::assertSame(Response::HTTP_CREATED, $created->getStatusCode());
        self::assertSame('available', $created->toArray()['status']);
        self::assertSame(1500, $created->toArray()['priceCents']);

        self::assertSame(Response::HTTP_CONFLICT, $this->as($this->admin, 'POST', '/api/admin/lockers', $payload)->getStatusCode());
        self::assertSame(
            Response::HTTP_UNPROCESSABLE_ENTITY,
            $this->as($this->admin, 'POST', '/api/admin/lockers', ['specificationId' => 999999, 'number' => 43] + $payload)->getStatusCode(),
        );

        $updated = $this->as($this->admin, 'PATCH', '/api/admin/lockers/'.$created->toArray()['id'], ['outOfOrder' => true]);
        self::assertSame(Response::HTTP_OK, $updated->getStatusCode());
        self::assertSame('out_of_order', $updated->toArray()['status']);
        self::assertNull($updated->toArray()['door']);
        self::assertSame(42, $updated->toArray()['number']);

        // Back in service: the status derives from its reservations again; the status itself is not writable (#72).
        $back = $this->as($this->admin, 'PATCH', '/api/admin/lockers/'.$created->toArray()['id'], ['outOfOrder' => false]);
        self::assertSame('available', $back->toArray()['status']);
        self::assertSame(Response::HTTP_BAD_REQUEST, $this->as($this->admin, 'PATCH', '/api/admin/lockers/'.$created->toArray()['id'], ['status' => 'occupied'])->getStatusCode());
        self::assertSame(Response::HTTP_BAD_REQUEST, $this->as($this->admin, 'POST', '/api/admin/lockers', ['number' => 44, 'status' => 'offline'] + $payload)->getStatusCode());
    }

    public function testOperatorSetsThePriceOfItsLockersInCents(): void
    {
        $response = $this->as($this->operatorA, 'PUT', '/api/admin/lockers/'.$this->lockerA->getId().'/price', ['priceCents' => 990]);
        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertSame(990, $response->toArray()['priceCents']);

        $this->em->clear();
        self::assertSame(990, $this->em->find(Locker::class, $this->lockerA->getId())->getPriceCents());

        self::assertSame(Response::HTTP_NOT_FOUND, $this->as($this->operatorA, 'PUT', '/api/admin/lockers/'.$this->lockerB->getId().'/price', ['priceCents' => 990])->getStatusCode());
        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $this->as($this->operatorA, 'PUT', '/api/admin/lockers/'.$this->lockerA->getId().'/price', ['priceCents' => -1])->getStatusCode());
        // euros are no longer parsed: a string is a type error on the field (#84)
        $euros = $this->as($this->operatorA, 'PUT', '/api/admin/lockers/'.$this->lockerA->getId().'/price', ['priceCents' => '9,90']);
        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $euros->getStatusCode());
        self::assertSame(['priceCents'], array_column($euros->toArray(false)['violations'], 'propertyPath'));
        self::assertSame(Response::HTTP_BAD_REQUEST, $this->as($this->operatorA, 'PUT', '/api/admin/lockers/'.$this->lockerA->getId().'/price', ['priceEuro' => '9.90'])->getStatusCode());
        self::assertSame(Response::HTTP_OK, $this->as($this->admin, 'PUT', '/api/admin/lockers/'.$this->lockerB->getId().'/price', ['priceCents' => 100])->getStatusCode());
    }

    public function testCatalogEntitiesStayUnchangedOnRefusedWrites(): void
    {
        $this->as($this->operatorB, 'PUT', '/api/admin/locker-bays/'.$this->lockerA->getLockerBay()->getId().'/settings', ['overtimeSurchargePercent' => 99]);

        $this->em->clear();
        self::assertSame(0, $this->em->find(LockerBay::class, $this->lockerA->getLockerBay()->getId())->getOvertimeSurchargePercent());
        self::assertSame(LockerStatus::AVAILABLE, $this->em->find(Locker::class, $this->lockerA->getId())->getStatus());
    }

    private function countQueries(string $url): int
    {
        $this->em->clear();
        $connection = $this->em->getConnection();
        $before = (int) $connection->fetchAssociative("SHOW SESSION STATUS LIKE 'Questions'")['Value'];
        self::assertSame(Response::HTTP_OK, $this->as($this->admin, 'GET', $url)->getStatusCode());

        // The second SHOW STATUS counts itself.
        return (int) $connection->fetchAssociative("SHOW SESSION STATUS LIKE 'Questions'")['Value'] - $before - 1;
    }
}
