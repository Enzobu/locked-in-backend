<?php

namespace App\Identity\Infrastructure\Api\Dto;

use App\Identity\Domain\Entity\Customer;
use Symfony\Component\Serializer\Attribute\Context;
use Symfony\Component\Serializer\Normalizer\DateTimeNormalizer;

/**
 * Profile part of the data export. Never contains the password hash.
 */
final class ExportedCustomerOutput
{
    /**
     * @param list<AddressOutput> $addresses
     */
    public function __construct(
        public readonly ?int $id,
        public readonly ?string $email,
        // New address waiting for its confirmation link, if any.
        public readonly ?string $pendingEmail,
        public readonly ?string $phone,
        public readonly ?string $firstname,
        public readonly ?string $lastname,
        // Calendar date, no time nor time zone (#85): YYYY-MM-DD.
        #[Context([DateTimeNormalizer::FORMAT_KEY => '!Y-m-d'])]
        public readonly ?\DateTimeImmutable $birthDate,
        public readonly ?\DateTimeImmutable $createdAt,
        public readonly ?\DateTimeImmutable $updatedAt,
        public readonly array $addresses,
        // Identifier of the customer at the payment provider (Stripe), if any.
        public readonly ?string $paymentProviderCustomerId,
    ) {
    }

    public static function fromEntity(Customer $customer): self
    {
        $addresses = [];
        foreach ($customer->getAddresses() as $address) {
            $addresses[] = AddressOutput::fromEntity($address);
        }

        return new self(
            id: $customer->getId(),
            email: $customer->getEmail(),
            pendingEmail: $customer->getPendingEmail(),
            phone: $customer->getPhone(),
            firstname: $customer->getFirstname(),
            lastname: $customer->getLastname(),
            birthDate: $customer->getBirthDate(),
            createdAt: $customer->getCreatedAt(),
            updatedAt: $customer->getUpdatedAt(),
            addresses: $addresses,
            paymentProviderCustomerId: $customer->getStripeCustomerId(),
        );
    }
}
