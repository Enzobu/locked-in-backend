<?php

namespace App\Catalog\Infrastructure\Api\Dto\Admin;

use App\Catalog\Application\CreateLocker\CreateLockerCommand;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Body of POST /api/admin/lockers. Prices are in cents.
 */
final class CreateLockerInput
{
    #[Assert\NotNull]
    #[Assert\Positive]
    public ?int $lockerBayId = null;

    #[Assert\NotNull]
    #[Assert\Positive]
    public ?int $number = null;

    #[Assert\NotNull]
    #[Assert\Positive]
    public ?int $specificationId = null;

    #[Assert\NotNull]
    #[Assert\PositiveOrZero]
    public ?int $priceCents = null;

    // The only status set by hand (#72); the others derive from reservations and the device.
    #[Assert\Type('bool')]
    public ?bool $outOfOrder = null;

    public function toCommand(): CreateLockerCommand
    {
        return new CreateLockerCommand(
            lockerBayId: (int) $this->lockerBayId,
            number: (int) $this->number,
            specificationId: (int) $this->specificationId,
            priceCents: (int) $this->priceCents,
            outOfOrder: $this->outOfOrder ?? false,
        );
    }
}
