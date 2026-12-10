<?php

namespace App\Catalog\Infrastructure\Api\Resource;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use App\Catalog\Domain\Entity\Specification;
use App\Catalog\Infrastructure\Api\Provider\SpecificationProvider;

/**
 * Locker specification (size, material) as read by the mobile app. Read-only.
 */
#[ApiResource(
    shortName: 'Specification',
    operations: [
        new GetCollection(provider: SpecificationProvider::class),
        new Get(provider: SpecificationProvider::class),
    ],
)]
final class SpecificationResource
{
    public function __construct(
        #[ApiProperty(identifier: true)]
        public readonly ?int $id = null,
        public readonly ?int $width = null,
        public readonly ?int $height = null,
        public readonly ?int $depth = null,
        public readonly ?string $material = null,
        public readonly ?string $name = null,
        public readonly bool $rechargeable = false,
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
