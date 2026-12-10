<?php

namespace App\Booking\Infrastructure\Api\Dto;

use App\Catalog\Domain\Entity\Specification;

/**
 * Specification of the locker embedded in a reservation.
 */
final class ReservedLockerSpecificationOutput
{
    public function __construct(
        public readonly ?int $id,
        public readonly ?int $width,
        public readonly ?int $height,
        public readonly ?int $depth,
        public readonly ?string $material,
        public readonly ?string $name,
        public readonly bool $rechargeable,
    ) {
    }

    public static function fromEntity(Specification $specification): self
    {
        return new self(
            id: $specification->getId(),
            width: $specification->getWidth(),
            height: $specification->getHeight(),
            depth: $specification->getDepth(),
            material: $specification->getMaterial(),
            name: $specification->getName(),
            rechargeable: (bool) $specification->isRechargeable(),
        );
    }
}
