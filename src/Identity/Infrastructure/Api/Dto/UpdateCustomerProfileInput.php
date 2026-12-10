<?php

namespace App\Identity\Infrastructure\Api\Dto;

use App\Identity\Application\UpdateCustomerProfile\UpdateCustomerProfileCommand;
use App\Identity\Domain\Entity\Customer;
use App\Identity\Infrastructure\Validator\PasswordPolicy;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;
use Symfony\Component\Serializer\Attribute\Context;
use Symfony\Component\Serializer\Normalizer\DateTimeNormalizer;

/**
 * Body of PATCH /api/customers. Every field is optional: an absent or null
 * field is left unchanged. An empty phone removes the number.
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

    /**
     * Required to change the email only (#65): proves that the person holding
     * the session knows the password before the login address moves.
     */
    #[Assert\Length(max: PasswordPolicy::MAX_LENGTH)]
    public ?string $currentPassword = null;

    // International E.164 format; spaces, dots, dashes, parentheses and a 00 prefix are tolerated.
    #[Assert\Length(max: 32)]
    #[Assert\Callback([self::class, 'validatePhone'])]
    public ?string $phone = null;

    #[Assert\GreaterThanOrEqual('1900-01-01')]
    #[Assert\LessThan('today')]
    // Calendar date, no time nor time zone (#85): YYYY-MM-DD.
    #[Context([DateTimeNormalizer::FORMAT_KEY => '!Y-m-d'])]
    public ?\DateTimeImmutable $birthDate = null;

    #[Assert\Choice(choices: Customer::LOCALES)]
    public ?string $locale = null;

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
            locale: $this->locale,
            phone: $this->phone,
            currentPassword: $this->currentPassword,
        );
    }

    public static function validatePhone(?string $phone, ExecutionContextInterface $context): void
    {
        if ($phone === null) {
            return;
        }

        $normalized = Customer::normalizePhone($phone);
        if ($normalized !== '' && !Customer::isValidPhone($normalized)) {
            $context->buildViolation('This phone number is not valid. Use the international format, e.g. +33612345678.')
                ->setCode('PHONE_FORMAT')
                ->addViolation();
        }
    }
}
