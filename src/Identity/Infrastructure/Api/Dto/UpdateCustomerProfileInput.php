<?php

namespace App\Identity\Infrastructure\Api\Dto;

use App\Identity\Application\UpdateCustomerProfile\UpdateCustomerProfileCommand;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Body of PATCH /api/customers. Every field is optional: an absent or null
 * field is left unchanged.
 */
final class UpdateCustomerProfileInput
{
    #[Assert\NotBlank(allowNull: true, normalizer: 'trim')]
    #[Assert\Length(max: 255)]
    public ?string $firstname = null;

    #[Assert\NotBlank(allowNull: true, normalizer: 'trim')]
    #[Assert\Length(max: 255)]
    public ?string $lastname = null;

    // Surrounding spaces are tolerated: the email is trimmed and lowercased when stored.
    #[Assert\NotBlank(allowNull: true, normalizer: 'trim')]
    #[Assert\Email(normalizer: 'trim')]
    #[Assert\Length(max: 255, normalizer: 'trim')]
    public ?string $email = null;

    public ?\DateTimeImmutable $birthDate = null;

    #[Assert\Valid]
    public ?AddressInput $address = null;

    public function toCommand(): UpdateCustomerProfileCommand
    {
        return new UpdateCustomerProfileCommand(
            firstname: $this->firstname,
            lastname: $this->lastname,
            email: $this->email,
            birthDate: $this->birthDate,
            address: $this->address?->toAddressData(),
        );
    }
}
