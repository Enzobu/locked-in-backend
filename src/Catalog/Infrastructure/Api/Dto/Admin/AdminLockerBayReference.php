<?php

namespace App\Catalog\Infrastructure\Api\Dto\Admin;

use App\Catalog\Domain\Entity\LockerBay;

/**
 * Locker bay embedded in an admin locker: id, name and company.
 */
final class AdminLockerBayReference
{
    public function __construct(
        public readonly ?int $id,
        public readonly ?string $name,
        public readonly ?AdminCompanyReference $company,
    ) {
    }

    public static function fromEntity(LockerBay $lockerBay): self
    {
        $company = $lockerBay->getCompany();

        return new self(
            $lockerBay->getId(),
            $lockerBay->getName(),
            $company !== null ? AdminCompanyReference::fromEntity($company) : null,
        );
    }
}
