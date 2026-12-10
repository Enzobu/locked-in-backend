<?php

namespace App\Catalog\Application\UpdateLocker;

/**
 * Partial update: a null field is left unchanged.
 */
final readonly class UpdateLockerCommand
{
    public function __construct(
        public ?int $number = null,
        public ?int $specificationId = null,
        public ?int $priceCents = null,
        // true: out of order; false: back in service (#72). Other statuses are derived.
        public ?bool $outOfOrder = null,
    ) {
    }
}
