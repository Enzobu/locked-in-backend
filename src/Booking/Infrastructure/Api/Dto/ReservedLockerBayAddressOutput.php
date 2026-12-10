<?php

namespace App\Booking\Infrastructure\Api\Dto;

use App\Catalog\Domain\Entity\LockerBayAddress;

/**
 * Where the reserved locker is: the address of its bay (#94), not the head
 * office of the operating company.
 */
final class ReservedLockerBayAddressOutput
{
    public function __construct(
        public readonly ?string $number,
        public readonly ?string $street,
        public readonly ?string $postalCode,
        public readonly ?string $city,
        public readonly ?string $country,
        public readonly ?string $complement,
    ) {
    }

    public static function fromAddress(?LockerBayAddress $address): ?self
    {
        if ($address === null) {
            return null;
        }

        return new self(
            number: $address->getNumber(),
            street: $address->getStreet(),
            postalCode: $address->getPostalCode(),
            city: $address->getCity(),
            country: $address->getCountry(),
            complement: $address->getComplement(),
        );
    }
}
