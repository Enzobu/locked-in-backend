<?php

namespace App\Catalog\Application\UpdateSpecification;

/**
 * Partial update: a null field is left unchanged. Dimensions are in centimetres.
 */
final readonly class UpdateSpecificationCommand
{
    public function __construct(
        public ?string $name = null,
        public ?int $width = null,
        public ?int $height = null,
        public ?int $depth = null,
        public ?string $material = null,
        public ?bool $rechargeable = null,
    ) {
    }
}
