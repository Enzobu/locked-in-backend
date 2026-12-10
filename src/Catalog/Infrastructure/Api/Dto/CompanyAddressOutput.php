<?php

namespace App\Catalog\Infrastructure\Api\Dto;

use App\Identity\Domain\Entity\Address;

/**
 * Postal address of a company, embedded in a locker bay.
 */
final class CompanyAddressOutput
{
    public function __construct(
        public readonly ?int $id,
        public readonly ?string $number,
        public readonly ?string $street,
        public readonly ?string $city,
        public readonly ?string $country,
        public readonly ?string $complement,
    ) {
    }

    public static function fromEntity(Address $address): self
    {
        return new self(
            id: $address->getId(),
            number: $address->getNumber(),
            street: $address->getStreet(),
            city: $address->getCity(),
            country: $address->getCountry(),
            complement: $address->getComplement(),
        );
    }
}
