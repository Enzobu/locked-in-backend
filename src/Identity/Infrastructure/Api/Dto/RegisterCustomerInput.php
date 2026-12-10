<?php

namespace App\Identity\Infrastructure\Api\Dto;

use App\Identity\Application\RegisterCustomer\RegisterCustomerCommand;
use App\Identity\Domain\Entity\Customer;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Serializer\Attribute\Context;
use Symfony\Component\Serializer\Normalizer\DateTimeNormalizer;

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
    #[Assert\Length(min: PasswordRules::MIN_LENGTH, max: PasswordRules::MAX_LENGTH)]
    public ?string $password = null;

    #[Assert\NotBlank(normalizer: 'trim')]
    #[Assert\Length(max: 255)]
    public ?string $firstname = null;

    #[Assert\NotBlank(normalizer: 'trim')]
    #[Assert\Length(max: 255)]
    public ?string $lastname = null;

    /**
     * Optional (#60). When given, it must be a plausible past date.
     */
    #[Assert\GreaterThanOrEqual('1900-01-01')]
    #[Assert\LessThan('today')]
    // Calendar date, no time nor time zone (#85): YYYY-MM-DD.
    #[Context([DateTimeNormalizer::FORMAT_KEY => '!Y-m-d'])]
    public ?\DateTimeImmutable $birthDate = null;

    /**
     * Language of the emails. Defaults to the Accept-Language header, then French.
     */
    #[Assert\Choice(choices: Customer::LOCALES)]
    public ?string $locale = null;

    #[Assert\Valid]
    public ?AddressInput $address = null;

    /**
     * Version of each legal document the customer accepted (#92), as listed by
     * GET /api/legal/documents: {"terms_of_service": "2026-12-11", …}.
     *
     * @var array<string, string>|null
     */
    #[Assert\NotBlank(message: 'acceptedLegalVersions is required: accept the terms of service, terms of sale and privacy policy.')]
    #[Assert\All([new Assert\Type('string')])]
    public ?array $acceptedLegalVersions = null;

    /**
     * Only called on a validated input.
     */
    public function toCommand(string $defaultLocale = Customer::DEFAULT_LOCALE): RegisterCustomerCommand
    {
        return new RegisterCustomerCommand(
            email: (string) $this->email,
            plainPassword: (string) $this->password,
            firstname: (string) $this->firstname,
            lastname: (string) $this->lastname,
            birthDate: $this->birthDate,
            address: $this->address?->toAddressData(),
            locale: $this->locale ?? $defaultLocale,
            acceptedLegalVersions: $this->acceptedLegalVersions ?? [],
        );
    }
}
