<?php

namespace App\Identity\Application\RegisterCustomer;

use App\Identity\Application\AddressData;
use App\Identity\Domain\Entity\Customer;

final readonly class RegisterCustomerCommand
{
    public function __construct(
        public string $email,
        public string $plainPassword,
        public string $firstname,
        public string $lastname,
        public ?\DateTimeImmutable $birthDate = null,
        public ?AddressData $address = null,
        public string $locale = Customer::DEFAULT_LOCALE,
        /** @var array<string, string> version of each legal document accepted (#92) */
        public array $acceptedLegalVersions = [],
    ) {
    }
}
