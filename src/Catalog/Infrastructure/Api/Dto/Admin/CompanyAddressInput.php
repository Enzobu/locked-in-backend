<?php

namespace App\Catalog\Infrastructure\Api\Dto\Admin;

use App\Identity\Application\AddressData;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Postal address of a company in the admin payloads.
 */
final class CompanyAddressInput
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
