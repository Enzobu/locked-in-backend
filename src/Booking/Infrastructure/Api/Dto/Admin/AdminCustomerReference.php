<?php

namespace App\Booking\Infrastructure\Api\Dto\Admin;

use App\Identity\Domain\Entity\Customer;

/**
 * Customer embedded in an admin reservation.
 */
final class AdminCustomerReference
{
    public function __construct(
        public readonly ?int $id,
        public readonly ?string $email,
        public readonly ?string $firstname,
        public readonly ?string $lastname,
    ) {
    }

    public static function fromEntity(Customer $customer): self
    {
        return new self($customer->getId(), $customer->getEmail(), $customer->getFirstname(), $customer->getLastname());
    }
}
