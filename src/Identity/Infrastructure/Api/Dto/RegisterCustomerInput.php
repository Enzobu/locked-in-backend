<?php

namespace App\Identity\Infrastructure\Api\Dto;

use App\Identity\Application\RegisterCustomer\RegisterCustomerCommand;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Body of POST /api/register.
 */
final class RegisterCustomerInput
{
    // Surrounding spaces are tolerated: the email is trimmed and lowercased when stored.
    #[Assert\NotBlank(normalizer: 'trim')]
    #[Assert\Email(normalizer: 'trim')]
    #[Assert\Length(max: 255, normalizer: 'trim')]
    public ?string $email = null;

    #[Assert\NotBlank(normalizer: 'trim')]
    #[Assert\Length(min: 8)]
    public ?string $password = null;

    #[Assert\NotBlank(normalizer: 'trim')]
    #[Assert\Length(max: 255)]
    public ?string $firstname = null;

    #[Assert\NotBlank(normalizer: 'trim')]
    #[Assert\Length(max: 255)]
    public ?string $lastname = null;

    #[Assert\NotNull]
    public ?\DateTimeImmutable $birthDate = null;

    #[Assert\Valid]
    public ?AddressInput $address = null;

    /**
     * Only called on a validated input.
     */
    public function toCommand(): RegisterCustomerCommand
    {
        return new RegisterCustomerCommand(
            email: (string) $this->email,
            plainPassword: (string) $this->password,
            firstname: (string) $this->firstname,
            lastname: (string) $this->lastname,
            birthDate: $this->birthDate ?? throw new \LogicException('birthDate must be validated before building the command.'),
            address: $this->address?->toAddressData(),
        );
    }
}
