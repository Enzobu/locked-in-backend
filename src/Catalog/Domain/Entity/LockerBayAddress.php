<?php

namespace App\Catalog\Domain\Entity;

use App\Identity\Domain\Entity\Address;
use Doctrine\ORM\Mapping as ORM;

/**
 * Where the lockers of a bay physically are (#94). Distinct from the address
 * of the operating company (its head office). Every column is nullable so a
 * bay without address can still be stored: see LockerBay::getAddress().
 */
#[ORM\Embeddable]
final class LockerBayAddress
{
    public function __construct(
        #[ORM\Column(length: 20, nullable: true)]
        private ?string $number = null,
        #[ORM\Column(length: 255, nullable: true)]
        private ?string $street = null,
        #[ORM\Column(length: 20, nullable: true)]
        private ?string $postalCode = null,
        #[ORM\Column(length: 255, nullable: true)]
        private ?string $city = null,
        #[ORM\Column(length: 255, nullable: true)]
        private ?string $country = null,
        #[ORM\Column(length: 255, nullable: true)]
        private ?string $complement = null,
    ) {
    }

    /**
     * The address of the company, used when a bay is created without its own.
     */
    public static function fromCompanyAddress(Address $address): self
    {
        return new self(
            number: $address->getNumber(),
            street: $address->getStreet(),
            city: $address->getCity(),
            country: $address->getCountry(),
            complement: $address->getComplement(),
        );
    }

    public function getNumber(): ?string
    {
        return $this->number;
    }

    public function getStreet(): ?string
    {
        return $this->street;
    }

    public function getPostalCode(): ?string
    {
        return $this->postalCode;
    }

    public function getCity(): ?string
    {
        return $this->city;
    }

    public function getCountry(): ?string
    {
        return $this->country;
    }

    public function getComplement(): ?string
    {
        return $this->complement;
    }

    public function isEmpty(): bool
    {
        return $this->street === null && $this->city === null;
    }
}
