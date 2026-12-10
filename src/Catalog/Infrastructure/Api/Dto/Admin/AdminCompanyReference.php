<?php

namespace App\Catalog\Infrastructure\Api\Dto\Admin;

use App\Catalog\Domain\Entity\Company;

/**
 * Company embedded in an admin resource: id and name only.
 */
final class AdminCompanyReference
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
