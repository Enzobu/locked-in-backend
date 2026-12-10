<?php

namespace App\Catalog\Application\CreateSpecification;

/**
 * Dimensions are in centimetres.
 */
final readonly class CreateSpecificationCommand
{
    public function __construct(
        public string $name,
        public int $width,
        public int $height,
        public int $depth,
        public string $material,
        public bool $rechargeable,
    ) {
    }
}
