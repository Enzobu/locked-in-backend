<?php

namespace App\Catalog\Infrastructure\Api\Dto;

use ApiPlatform\Metadata\ApiProperty;
use App\Catalog\Infrastructure\Api\Resource\SpecificationResource;

/**
 * One locker size offered by a bay, with its stock (#94).
 */
final class LockerBaySizeOutput
{
    public function __construct(
        #[ApiProperty(readableLink: true)]
        public readonly SpecificationResource $specification,
        public readonly LockerStockOutput $lockers,
    ) {
    }
}
