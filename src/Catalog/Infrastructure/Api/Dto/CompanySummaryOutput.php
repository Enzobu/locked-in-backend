<?php

namespace App\Catalog\Infrastructure\Api\Dto;

use App\Catalog\Domain\Entity\Company;

/**
 * Company embedded in a locker bay: public identity only (no SIRET, APE code,
 * phone, legal form or users). Its head office address is not exposed: the
 * location of the lockers is the bay's own address (#94).
 */
final class CompanySummaryOutput
{
    public function __construct(
        public readonly ?int $id,
        public readonly ?string $name,
        public readonly ?string $siren,
    ) {
    }

    public static function fromEntity(Company $company): self
    {
        return new self(
            id: $company->getId(),
            name: $company->getName(),
            siren: $company->getSiren(),
        );
    }
}
