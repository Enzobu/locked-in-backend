<?php

namespace App\Catalog\Infrastructure\Api\Dto\Admin;

use App\Catalog\Domain\Entity\Specification;

/**
 * Specification embedded in an admin locker: the characteristics of the
 * locker (#89), dimensions in centimetres. Managed by /admin/specifications.
 */
final class AdminSpecificationReference
{
    public function __construct(
        public readonly ?int $id,
        public readonly ?string $name,
        public readonly ?int $width = null,
        public readonly ?int $height = null,
        public readonly ?int $depth = null,
        public readonly ?string $material = null,
        public readonly bool $rechargeable = false,
    ) {
    }

    public static function fromEntity(Specification $specification): self
    {
        return new self(
            $specification->getId(),
            $specification->getName(),
            $specification->getWidth(),
            $specification->getHeight(),
            $specification->getDepth(),
            $specification->getMaterial(),
            (bool) $specification->isRechargeable(),
        );
    }
}
