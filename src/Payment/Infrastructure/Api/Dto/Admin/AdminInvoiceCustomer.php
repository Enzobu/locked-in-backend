<?php

namespace App\Payment\Infrastructure\Api\Dto\Admin;

use App\Identity\Domain\Entity\Customer;

/**
 * Customer of a document, as the back office sees it (#91).
 */
final readonly class AdminInvoiceCustomer
{
    public function __construct(
        public ?int $id,
        public ?string $email,
        public bool $anonymized,
    ) {
    }

    public static function fromEntity(Customer $customer): self
    {
        return new self($customer->getId(), $customer->getEmail(), $customer->isAnonymized());
    }
}
