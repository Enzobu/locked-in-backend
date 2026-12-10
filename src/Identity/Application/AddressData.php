<?php

namespace App\Identity\Application;

use App\Identity\Domain\Entity\Address;

/**
 * Postal address carried by the Identity commands. Always turned into a new
 * Address owned by the customer: a command never references an existing address.
 */
final readonly class AddressData
{
    public function __construct(
        public string $street,
        public string $city,
        public string $country,
        public ?string $number = null,
        public ?string $complement = null,
    ) {
    }

    public function toAddress(): Address
    {
        return (new Address())
            ->setNumber($this->number)
            ->setStreet($this->street)
            ->setCity($this->city)
            ->setCountry($this->country)
            ->setComplement($this->complement);
    }
}
