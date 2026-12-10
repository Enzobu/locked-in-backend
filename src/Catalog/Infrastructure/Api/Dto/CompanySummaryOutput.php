<?php

namespace App\Catalog\Infrastructure\Api\Dto;

use App\Catalog\Domain\Entity\Company;

/**
 * Company embedded in a locker bay: public identity and address only
 * (no SIRET, APE code, phone, legal form or users).
 */
final class CompanySummaryOutput
{
    public function __construct(
        public readonly ?int $id,
        public readonly ?string $name,
        public readonly ?string $siren,
        public readonly ?CompanyAddressOutput $address,
    ) {
    }

    public static function fromEntity(Company $company): self
    {
        $address = $company->getAddress();

        return new self(
            id: $company->getId(),
            name: $company->getName(),
            siren: $company->getSiren(),
            address: $address !== null ? CompanyAddressOutput::fromEntity($address) : null,
        );
    }
}
