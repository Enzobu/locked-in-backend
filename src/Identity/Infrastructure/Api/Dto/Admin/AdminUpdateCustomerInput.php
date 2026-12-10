<?php

namespace App\Identity\Infrastructure\Api\Dto\Admin;

use App\Identity\Application\UpdateCustomerProfile\UpdateCustomerProfileCommand;
use App\Identity\Infrastructure\Api\Dto\AddressInput;
use App\Identity\Infrastructure\Validator\PasswordPolicy;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Serializer\Attribute\Context;
use Symfony\Component\Serializer\Normalizer\DateTimeNormalizer;

/**
 * Body of PATCH /api/admin/customers/{id}: the profile fields of PATCH
 * /api/customers, plus a new password set by the back office. An absent or
 * null field is left unchanged; an address replaces the current addresses.
 * The email is applied by AdminChangeCustomerEmail, not by the profile command.
 */
final class AdminUpdateCustomerInput
{
    #[Assert\NotBlank(allowNull: true, normalizer: 'trim')]
    #[Assert\Length(max: 255)]
    public ?string $firstname = null;

    #[Assert\NotBlank(allowNull: true, normalizer: 'trim')]
    #[Assert\Length(max: 255)]
    public ?string $lastname = null;

    #[Assert\NotBlank(allowNull: true, normalizer: 'trim')]
    #[Assert\Email(normalizer: 'trim')]
    #[Assert\Length(max: 255, normalizer: 'trim')]
    public ?string $email = null;

    // Same rules as the customer's own profile.
    #[Assert\GreaterThanOrEqual('1900-01-01')]
    #[Assert\LessThan('today')]
    // Calendar date, no time nor time zone (#85): YYYY-MM-DD.
    #[Context([DateTimeNormalizer::FORMAT_KEY => '!Y-m-d'])]
    public ?\DateTimeImmutable $birthDate = null;

    #[Assert\Valid]
    public ?AddressInput $address = null;

    #[Assert\NotBlank(allowNull: true, normalizer: 'trim')]
    #[PasswordPolicy]
    public ?string $password = null;

    public function toProfileCommand(): UpdateCustomerProfileCommand
    {
        return new UpdateCustomerProfileCommand(
            firstname: $this->firstname,
            lastname: $this->lastname,
            birthDate: $this->birthDate,
            address: $this->address?->toAddressData(),
        );
    }
}
