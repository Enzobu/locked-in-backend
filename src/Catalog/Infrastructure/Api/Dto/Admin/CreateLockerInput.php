<?php

namespace App\Catalog\Infrastructure\Api\Dto\Admin;

use App\Catalog\Application\CreateLocker\CreateLockerCommand;
use App\Catalog\Domain\Enum\LockerStatus;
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

    #[Assert\Length(max: 64)]
    public ?string $hardwareId = null;

    public ?LockerStatus $status = null;

    public function toCommand(): CreateLockerCommand
    {
        return new CreateLockerCommand(
            lockerBayId: (int) $this->lockerBayId,
            number: (int) $this->number,
            specificationId: (int) $this->specificationId,
            priceCents: (int) $this->priceCents,
            hardwareId: $this->hardwareId !== null ? trim($this->hardwareId) : null,
            status: $this->status ?? LockerStatus::AVAILABLE,
        );
    }
}
