<?php

namespace App\Tests\Unit\Catalog\Infrastructure\Api;

use App\Catalog\Domain\Entity\Company;
use App\Catalog\Domain\Entity\Locker;
use App\Catalog\Domain\Entity\LockerBay;
use App\Catalog\Domain\Entity\LockerBayAddress;
use App\Catalog\Domain\Entity\Specification;
use App\Catalog\Domain\Enum\LockerStatus;
use App\Shared\Infrastructure\Api\PaginatedCollection;
use App\Catalog\Infrastructure\Api\Dto\LockerStockOutput;
use App\Catalog\Infrastructure\Api\Resource\LockerBayResource;
use App\Catalog\Infrastructure\Api\Resource\LockerResource;
use App\Identity\Domain\Entity\Address;
use PHPUnit\Framework\TestCase;

final class CatalogResourceMappingTest extends TestCase
{
    private function locker(): Locker
    {
        $company = (new Company())
            ->setName('Acme')->setSiret('12345678900011')->setSiren('123456789')
            ->setApe('6201Z')->setJuridicForm('SAS')->setPhone('0102030405')
            ->setAddress((new Address())->setNumber('3')->setStreet('Rue A')->setCity('Lyon')->setCountry('FR')->setComplement('Bât. B'));
        $bay = (new LockerBay())->setName('Gare')->setLatitude('45.7600000')->setLongitude('4.8600000')
            ->setCompany($company)->setMinDuration(15)->setMaxDuration(600)->setOvertimeSurchargePercent(20)
            ->setAddress(new LockerBayAddress('1', 'Place de la Gare', '69003', 'Lyon', 'FR', 'Quai 2'));
        $specification = (new Specification())->setName('M')->setWidth(1)->setHeight(2)->setDepth(3)
            ->setMaterial('Wood')->setIsRechargeable(true);

        return (new Locker())->setNumber(7)->setPriceCents(900)
            ->setSpecification($specification)->setLockerBay($bay)->setStatus(LockerStatus::RESERVED);
    }

    public function testLockerMapping(): void
    {
        $resource = LockerResource::fromEntity($this->locker());

        self::assertSame(7, $resource->number);
        self::assertSame(900, $resource->priceCents);
        self::assertSame(LockerStatus::RESERVED, $resource->status);
        self::assertTrue($resource->specification->rechargeable);
        self::assertSame('Wood', $resource->specification->material);
        self::assertSame('Gare', $resource->lockerBay->name);
        self::assertSame('45.7600000', $resource->lockerBay->latitude);
        self::assertFalse(property_exists($resource, 'device'));
        self::assertFalse(property_exists($resource, 'channel'));
    }

    public function testLockerBayMappingKeepsOnlyThePublicCompanyDataAndUsesTheBayAddress(): void
    {
        $stock = new LockerStockOutput(4, 1, 500, 900);
        $resource = LockerBayResource::fromEntity($this->locker()->getLockerBay(), $stock, distanceKm: 1.5);

        self::assertSame(600, $resource->maxDuration);
        self::assertSame(15, $resource->minDuration);
        self::assertSame(20, $resource->overtimeSurchargePercent);
        self::assertSame(['id', 'name', 'siren'], array_keys(get_object_vars($resource->company)));
        self::assertSame('123456789', $resource->company->siren);
        self::assertSame('Place de la Gare', $resource->address?->street);
        self::assertSame('69003', $resource->address?->postalCode);
        self::assertSame('Quai 2', $resource->address?->complement);
        self::assertSame($stock, $resource->lockers);
        self::assertSame([], $resource->sizes);
        self::assertSame(1.5, $resource->distanceKm);
    }

    public function testLockerEmbedsTheBayAddress(): void
    {
        $resource = LockerResource::fromEntity($this->locker());

        self::assertSame('Place de la Gare', $resource->lockerBay?->address?->street);
        self::assertSame(['id', 'name', 'siren'], array_keys(get_object_vars($resource->lockerBay->company)));
    }

    public function testUriIdentifier(): void
    {
        self::assertSame(5, PaginatedCollection::id(['id' => 5]));
        self::assertSame(5, PaginatedCollection::id(['id' => '5']));
        self::assertNull(PaginatedCollection::id(['id' => 'abc']));
        self::assertNull(PaginatedCollection::id(['id' => 0]));
        self::assertNull(PaginatedCollection::id([]));
    }
}
