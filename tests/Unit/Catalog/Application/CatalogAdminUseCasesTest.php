<?php

namespace App\Tests\Unit\Catalog\Application;

use App\Booking\Application\LockerStateService;
use App\Catalog\Application\ChangeLockerBaySettings\ChangeLockerBaySettings;
use App\Catalog\Application\ChangeLockerBaySettings\ChangeLockerBaySettingsCommand;
use App\Catalog\Application\CreateCompany\CreateCompany;
use App\Catalog\Application\CreateCompany\CreateCompanyCommand;
use App\Catalog\Application\CreateLocker\CreateLocker;
use App\Catalog\Application\CreateLocker\CreateLockerCommand;
use App\Catalog\Application\CreateLockerBay\CreateLockerBay;
use App\Catalog\Application\CreateLockerBay\CreateLockerBayCommand;
use App\Catalog\Application\UpdateCompany\UpdateCompany;
use App\Catalog\Application\UpdateCompany\UpdateCompanyCommand;
use App\Catalog\Application\UpdateLocker\UpdateLocker;
use App\Catalog\Application\UpdateLocker\UpdateLockerCommand;
use App\Catalog\Application\UpdateLockerBay\UpdateLockerBay;
use App\Catalog\Application\UpdateLockerBay\UpdateLockerBayCommand;
use App\Catalog\Domain\Entity\Company;
use App\Catalog\Domain\Entity\Locker;
use App\Catalog\Domain\Entity\LockerBay;
use App\Catalog\Domain\Entity\LockerBayAddress;
use App\Catalog\Domain\Entity\Specification;
use App\Catalog\Domain\Enum\LockerStatus;
use App\Catalog\Domain\Exception\InvalidDurationRange;
use App\Catalog\Domain\Exception\UnknownCatalogReference;
use App\Identity\Application\AddressData;
use App\Tests\Double\InMemoryReservationRepository;
use PHPUnit\Framework\TestCase;

/**
 * Catalog use cases behind the admin API (#108).
 */
final class CatalogAdminUseCasesTest extends TestCase
{
    private InMemoryCatalog $catalog;
    private Company $company;
    private LockerBay $lockerBay;
    private Specification $specification;

    protected function setUp(): void
    {
        $this->catalog = new InMemoryCatalog();
        $this->company = $this->catalog->add((new Company())->setName('Acme'), 1);
        $this->lockerBay = $this->catalog->add((new LockerBay())->setName('Bay')->setCompany($this->company)->setLatitude('1')->setLongitude('2'), 10);
        $this->specification = $this->catalog->add((new Specification())->setName('S'), 100);
    }

    public function testCreateCompanyWithItsAddress(): void
    {
        $company = (new CreateCompany($this->catalog->companies()))(new CreateCompanyCommand(
            'New',
            '12345678900011',
            '123456789',
            '6201Z',
            'SAS',
            '0102030405',
            new AddressData('Main St', 'Paris', 'FR', '1'),
        ));

        self::assertSame('New', $company->getName());
        self::assertSame('Paris', $company->getAddress()->getCity());
        self::assertSame([$company], $this->catalog->saved);
    }

    public function testUpdateCompanyLeavesNullFieldsAndEditsTheAddressInPlace(): void
    {
        $address = (new AddressData('Old St', 'Paris', 'FR'))->toAddress();
        $this->company->setPhone('01')->setAddress($address);

        (new UpdateCompany($this->catalog->companies()))($this->company, new UpdateCompanyCommand(
            phone: '02',
            address: new AddressData('New St', 'Lyon', 'FR'),
        ));

        self::assertSame('Acme', $this->company->getName());
        self::assertSame('02', $this->company->getPhone());
        self::assertSame($address, $this->company->getAddress());
        self::assertSame('Lyon', $address->getCity());
    }

    public function testCreateLockerBayInAnExistingCompany(): void
    {
        $bay = (new CreateLockerBay($this->catalog->companies(), $this->catalog->lockerBays()))(
            new CreateLockerBayCommand(1, 'North', '48.8500000', '2.3500000', 30, 120, 10),
        );

        self::assertSame($this->company, $bay->getCompany());
        self::assertSame(10, $bay->getOvertimeSurchargePercent());
        self::assertSame([$bay], $this->catalog->saved);
    }

    public function testCreateLockerBayTakesItsOwnAddressOrTheCompanyOne(): void
    {
        $this->company->setAddress((new AddressData('Head Office St', 'Paris', 'FR', '1'))->toAddress());
        $create = new CreateLockerBay($this->catalog->companies(), $this->catalog->lockerBays());

        $own = $create(new CreateLockerBayCommand(1, 'Station', '1', '2', address: new LockerBayAddress('3', 'Station Sq', '69002', 'Lyon', 'FR')));
        self::assertSame('Station Sq', $own->getAddress()?->getStreet());
        self::assertSame('69002', $own->getAddress()?->getPostalCode());
        self::assertSame('Lyon', $own->getAddress()?->getCity());

        $inherited = $create(new CreateLockerBayCommand(1, 'Office', '1', '2'));
        self::assertSame('Head Office St', $inherited->getAddress()?->getStreet());
        self::assertSame('1', $inherited->getAddress()?->getNumber());
        self::assertNull($inherited->getAddress()?->getPostalCode());

        // Later changes to the company address do not move the bay.
        $this->company->getAddress()?->setStreet('Elsewhere');
        self::assertSame('Head Office St', $inherited->getAddress()?->getStreet());
    }

    public function testCreateLockerBayRefusesAnUnknownCompanyOrAnInvertedRange(): void
    {
        $create = new CreateLockerBay($this->catalog->companies(), $this->catalog->lockerBays());

        try {
            $create(new CreateLockerBayCommand(99, 'North', '1', '2'));
            self::fail('Unknown company accepted.');
        } catch (UnknownCatalogReference) {
        }

        $this->expectException(InvalidDurationRange::class);
        $create(new CreateLockerBayCommand(1, 'North', '1', '2', 120, 60));
    }

    public function testUpdateLockerBayOnlyChangesTheProvidedFields(): void
    {
        (new UpdateLockerBay($this->catalog->lockerBays()))($this->lockerBay, new UpdateLockerBayCommand(name: 'Renamed'));

        self::assertSame('Renamed', $this->lockerBay->getName());
        self::assertSame('1', $this->lockerBay->getLatitude());
        self::assertSame([$this->lockerBay], $this->catalog->saved);
    }

    public function testUpdateLockerBayReplacesTheAddress(): void
    {
        $this->lockerBay->setAddress(new LockerBayAddress('1', 'Old St', '75001', 'Paris', 'FR', 'Level -1'));

        (new UpdateLockerBay($this->catalog->lockerBays()))($this->lockerBay, new UpdateLockerBayCommand(name: 'Renamed'));
        self::assertSame('Old St', $this->lockerBay->getAddress()?->getStreet());

        (new UpdateLockerBay($this->catalog->lockerBays()))($this->lockerBay, new UpdateLockerBayCommand(address: new LockerBayAddress(street: 'New St', city: 'Lyon', country: 'FR')));
        self::assertSame('New St', $this->lockerBay->getAddress()?->getStreet());
        self::assertNull($this->lockerBay->getAddress()?->getComplement());
    }

    public function testChangeLockerBaySettingsReplacesTheThreeSettings(): void
    {
        $this->lockerBay->setMinDuration(10)->setMaxDuration(100);
        $change = new ChangeLockerBaySettings($this->catalog->lockerBays());

        $change($this->lockerBay, new ChangeLockerBaySettingsCommand(null, 240, 15));

        self::assertNull($this->lockerBay->getMinDuration());
        self::assertSame(240, $this->lockerBay->getMaxDuration());
        self::assertSame(15, $this->lockerBay->getOvertimeSurchargePercent());

        $this->expectException(InvalidDurationRange::class);
        $change($this->lockerBay, new ChangeLockerBaySettingsCommand(60, 30, 0));
    }

    public function testCreateLocker(): void
    {
        $create = new CreateLocker($this->catalog->lockerBays(), $this->catalog->specifications(), $this->catalog->lockers());

        $locker = $create(new CreateLockerCommand(10, 7, 100, 1500));

        self::assertSame($this->lockerBay, $locker->getLockerBay());
        self::assertSame($this->specification, $locker->getSpecification());
        self::assertFalse($locker->isWired());
        self::assertSame(LockerStatus::AVAILABLE, $locker->getStatus());

        $this->expectException(UnknownCatalogReference::class);
        $create(new CreateLockerCommand(10, 8, 999, 1500));
    }

    public function testUpdateLockerPriceAloneLeavesTheRest(): void
    {
        $locker = (new Locker())->setNumber(3)->setPriceCents(100)->setSpecification($this->specification);
        $update = new UpdateLocker($this->catalog->specifications(), $this->catalog->lockers(), new LockerStateService(new InMemoryReservationRepository()));

        $update($locker, new UpdateLockerCommand(priceCents: 250));

        self::assertSame(250, $locker->getPriceCents());
        self::assertSame(3, $locker->getNumber());

        // The status is never set by hand, except out of order (#72).
        $update($locker, new UpdateLockerCommand(outOfOrder: true));
        self::assertSame(3, $locker->getNumber());
        self::assertSame(LockerStatus::OUT_OF_ORDER, $locker->getStatus());
        $update($locker, new UpdateLockerCommand(outOfOrder: false));
        self::assertSame(LockerStatus::AVAILABLE, $locker->getStatus());
        // OFFLINE follows the device presence.
        $locker->setStatus(LockerStatus::OFFLINE);
        $update($locker, new UpdateLockerCommand(outOfOrder: false));
        self::assertSame(LockerStatus::OFFLINE, $locker->getStatus());

        $this->expectException(UnknownCatalogReference::class);
        $update($locker, new UpdateLockerCommand(specificationId: 999));
    }
}
