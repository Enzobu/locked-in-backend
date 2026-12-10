<?php

namespace App\Catalog\Application\CreateLockerBay;

use App\Catalog\Application\LockerBaySettings;
use App\Catalog\Domain\Entity\LockerBay;
use App\Catalog\Domain\Entity\LockerBayAddress;
use App\Catalog\Domain\Exception\DuplicateCatalogEntry;
use App\Catalog\Domain\Exception\InvalidDurationRange;
use App\Catalog\Domain\Exception\UnknownCatalogReference;
use App\Catalog\Domain\Repository\CompanyRepositoryInterface;
use App\Catalog\Domain\Repository\LockerBayRepositoryInterface;

/**
 * Creates a locker bay in an existing company. Without its own address, the
 * bay starts at the company's (#94).
 */
final class CreateLockerBay
{
    public function __construct(
        private readonly CompanyRepositoryInterface $companies,
        private readonly LockerBayRepositoryInterface $lockerBays,
    ) {
    }

    /**
     * @throws UnknownCatalogReference|InvalidDurationRange|DuplicateCatalogEntry
     */
    public function __invoke(CreateLockerBayCommand $command): LockerBay
    {
        $company = $this->companies->findById($command->companyId)
            ?? throw UnknownCatalogReference::of('Company', $command->companyId);

        LockerBaySettings::assertDurationRange($command->minDuration, $command->maxDuration);

        $address = $command->address;
        if ($address === null && $company->getAddress() !== null) {
            $address = LockerBayAddress::fromCompanyAddress($company->getAddress());
        }

        $lockerBay = (new LockerBay())
            ->setCompany($company)
            ->setName($command->name)
            ->setLatitude($command->latitude)
            ->setLongitude($command->longitude)
            ->setMinDuration($command->minDuration)
            ->setMaxDuration($command->maxDuration)
            ->setOvertimeSurchargePercent($command->overtimeSurchargePercent)
            ->setAddress($address);

        $this->lockerBays->save($lockerBay);

        return $lockerBay;
    }
}
