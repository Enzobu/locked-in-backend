<?php

namespace App\Identity\Infrastructure\Api\Dto;

use App\Identity\Application\AddressData;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Embedded address in the registration and profile payloads. Always creates a
 * new address for the customer: references to existing addresses are not accepted.
 */
final class AddressInput
{
    #[Assert\Length(max: 20)]
    public ?string $number = null;

    #[Assert\NotBlank(normalizer: 'trim')]
    #[Assert\Length(max: 255)]
    public ?string $street = null;

    #[Assert\NotBlank(normalizer: 'trim')]
    #[Assert\Length(max: 255)]
    public ?string $city = null;

    #[Assert\NotBlank(normalizer: 'trim')]
    #[Assert\Length(max: 255)]
    public ?string $country = null;

    #[Assert\Length(max: 255)]
    public ?string $complement = null;

    /**
     * Only called on a validated input.
     */
    public function toAddressData(): AddressData
    {
        return new AddressData(
            street: (string) $this->street,
            city: (string) $this->city,
            country: (string) $this->country,
            number: $this->number,
            complement: $this->complement,
        );
    }
}
