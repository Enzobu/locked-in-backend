<?php

namespace App\Catalog\Infrastructure\Api\Dto\Admin;

use App\Catalog\Domain\Entity\Specification;

/**
 * Specification embedded in an admin locker: id and name only.
 */
final class AdminSpecificationReference
{
    public function __construct(
        public readonly ?int $id,
        public readonly ?string $name,
    ) {
    }

    public static function fromEntity(Specification $specification): self
    {
        return new self($specification->getId(), $specification->getName());
    }
}
