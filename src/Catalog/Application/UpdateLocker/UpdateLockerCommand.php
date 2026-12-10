<?php

namespace App\Catalog\Application\UpdateLocker;

use App\Catalog\Domain\Enum\LockerStatus;

/**
 * Partial update: a null field is left unchanged.
 */
final readonly class UpdateLockerCommand
{
    public function __construct(
        public ?int $number = null,
        public ?int $specificationId = null,
        public ?int $priceCents = null,
        public ?string $hardwareId = null,
        public ?LockerStatus $status = null,
    ) {
    }
}
