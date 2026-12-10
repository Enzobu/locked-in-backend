<?php

namespace App\Tests\Unit\Catalog\Domain;

use App\Catalog\Domain\Entity\LockerBay;
use App\Catalog\Domain\Entity\LockerBayAddress;
use App\Identity\Domain\Entity\Address;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(LockerBay::class)]
#[CoversClass(LockerBayAddress::class)]
final class LockerBayTest extends TestCase
{
    public function testDurationBoundsAreInclusiveAndNullMeansNoLimit(): void
    {
        $bay = (new LockerBay())->setMinDuration(30)->setMaxDuration(120);

        self::assertFalse($bay->acceptsDuration(29));
        self::assertTrue($bay->acceptsDuration(30));
        self::assertTrue($bay->acceptsDuration(120));
        self::assertFalse($bay->acceptsDuration(121));

        $unbounded = (new LockerBay())->setMinDuration(null)->setMaxDuration(null);
        self::assertTrue($unbounded->acceptsDuration(1));
        self::assertTrue($unbounded->acceptsDuration(100000));
    }

    public function testDurationIsCountedInWholeMinutes(): void
    {
        $start = new \DateTimeImmutable('2026-07-01T10:00:00Z');

        self::assertSame(90, LockerBay::durationMinutes($start, $start->modify('+90 minutes +59 seconds')));
        self::assertSame(0, LockerBay::durationMinutes($start, $start->modify('+30 seconds')));
    }

    public function testAnEmptyAddressReadsAsNull(): void
    {
        $bay = new LockerBay();
        self::assertNull($bay->getAddress());

        $bay->setAddress(new LockerBayAddress(street: 'Quai 1', city: 'Lyon'));
        self::assertSame('Quai 1', $bay->getAddress()?->getStreet());

        $bay->setAddress(null);
        self::assertNull($bay->getAddress());
    }

    public function testAddressCopiedFromTheCompany(): void
    {
        $address = LockerBayAddress::fromCompanyAddress(
            (new Address())->setNumber('3')->setStreet('Rue A')->setCity('Lyon')->setCountry('FR')->setComplement('Bât. B'),
        );

        self::assertSame(['3', 'Rue A', null, 'Lyon', 'FR', 'Bât. B'], [
            $address->getNumber(), $address->getStreet(), $address->getPostalCode(),
            $address->getCity(), $address->getCountry(), $address->getComplement(),
        ]);
    }
}
