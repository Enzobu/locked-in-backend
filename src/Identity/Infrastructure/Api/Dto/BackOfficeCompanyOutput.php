<?php

namespace App\Identity\Infrastructure\Api\Dto;

use App\Catalog\Domain\Entity\Company;

/**
 * Company a back-office user belongs to, embedded in GET /api/admin/me.
 */
final class BackOfficeCompanyOutput
{
    public function __construct(
        public readonly ?int $id,
        public readonly ?string $name,
    ) {
    }

    public static function fromEntity(Company $company): self
    {
        return new self(
            id: $company->getId(),
            name: $company->getName(),
        );
    }
}
