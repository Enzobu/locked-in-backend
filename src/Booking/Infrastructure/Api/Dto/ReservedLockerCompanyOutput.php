<?php

namespace App\Booking\Infrastructure\Api\Dto;

use App\Catalog\Domain\Entity\Company;

/**
 * Company operating the bay of a reserved locker: public identity and postal
 * address only (no SIRET, APE code, phone, legal form or users).
 */
final class ReservedLockerCompanyOutput
{
    public function __construct(
        public readonly ?int $id,
        public readonly ?string $name,
        public readonly ?string $siren,
        public readonly ?ReservedLockerAddressOutput $address,
    ) {
    }

    public static function fromEntity(Company $company): self
    {
        $address = $company->getAddress();

        return new self(
            id: $company->getId(),
            name: $company->getName(),
            siren: $company->getSiren(),
            address: $address !== null ? ReservedLockerAddressOutput::fromEntity($address) : null,
        );
    }
}
