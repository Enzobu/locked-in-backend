<?php

namespace App\Payment\Infrastructure\Api\Dto\Admin;

use App\Catalog\Domain\Entity\Company;

/**
 * Company operating the locker of a document or a payout (#91, #98).
 */
final readonly class AdminCompanyReference
{
    public function __construct(
        public ?int $id,
        public ?string $name,
    ) {
    }

    public static function fromEntity(Company $company): self
    {
        return new self($company->getId(), $company->getName());
    }
}
