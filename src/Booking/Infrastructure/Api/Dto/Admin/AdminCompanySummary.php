<?php

namespace App\Booking\Infrastructure\Api\Dto\Admin;

use App\Catalog\Domain\Entity\Company;

/**
 * Company of the locker of an admin reservation or incident.
 */
final class AdminCompanySummary
{
    public function __construct(
        public readonly ?int $id,
        public readonly ?string $name,
    ) {
    }

    public static function fromEntity(Company $company): self
    {
        return new self($company->getId(), $company->getName());
    }
}
