<?php

namespace App\Identity\Application\UpdateCustomerProfile;

use App\Identity\Application\AddressData;

/**
 * Partial update: a null field is left unchanged. An empty phone removes the
 * number. currentPassword is only needed when the email changes.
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
        public ?string $phone = null,
        #[\SensitiveParameter]
        public ?string $currentPassword = null,
    ) {
    }
}
