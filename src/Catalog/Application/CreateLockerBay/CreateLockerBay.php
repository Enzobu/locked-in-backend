<?php

namespace App\Catalog\Application\CreateLockerBay;

use App\Catalog\Application\LockerBaySettings;
use App\Catalog\Domain\Entity\LockerBay;
use App\Catalog\Domain\Exception\DuplicateCatalogEntry;
use App\Catalog\Domain\Exception\InvalidDurationRange;
use App\Catalog\Domain\Exception\UnknownCatalogReference;
use App\Catalog\Domain\Repository\CompanyRepositoryInterface;
use App\Catalog\Domain\Repository\LockerBayRepositoryInterface;

/**
 * Creates a locker bay in an existing company.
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

        $lockerBay = (new LockerBay())
            ->setCompany($company)
            ->setName($command->name)
            ->setLatitude($command->latitude)
            ->setLongitude($command->longitude)
            ->setMinDuration($command->minDuration)
            ->setMaxDuration($command->maxDuration)
            ->setOvertimeSurchargePercent($command->overtimeSurchargePercent);

        $this->lockerBays->save($lockerBay);

        return $lockerBay;
    }
}
