<?php

namespace App\Identity\Application\UpdateCustomerProfile;

use App\Identity\Application\AddressData;

/**
 * Partial update: a null field is left unchanged.
 */
final readonly class UpdateCustomerProfileCommand
{
    public function __construct(
        public ?string $firstname = null,
        public ?string $lastname = null,
        public ?string $email = null,
        public ?\DateTimeImmutable $birthDate = null,
        public ?AddressData $address = null,
        public ?string $locale = null,
    ) {
    }
}
