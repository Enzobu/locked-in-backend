<?php

namespace App\Identity\Application\RegisterCustomer;

use App\Identity\Application\AddressData;

final readonly class RegisterCustomerCommand
{
    public function __construct(
        public string $email,
        public string $plainPassword,
        public string $firstname,
        public string $lastname,
        public \DateTimeImmutable $birthDate,
        public ?AddressData $address = null,
    ) {
    }
}
