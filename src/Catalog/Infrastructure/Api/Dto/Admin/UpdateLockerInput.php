<?php

namespace App\Catalog\Infrastructure\Api\Dto\Admin;

use App\Catalog\Application\UpdateLocker\UpdateLockerCommand;
use App\Catalog\Domain\Enum\LockerStatus;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Body of PATCH /api/admin/lockers/{id}. An absent or null field is left
 * unchanged. The door of the locker is wired by PUT /api/admin/lockers/{id}/door.
 */
final class UpdateLockerInput
{
    #[Assert\Positive]
    public ?int $number = null;

    #[Assert\Positive]
    public ?int $specificationId = null;

    #[Assert\PositiveOrZero]
    public ?int $priceCents = null;

    public ?LockerStatus $status = null;

    public function toCommand(): UpdateLockerCommand
    {
        return new UpdateLockerCommand(
            number: $this->number,
            specificationId: $this->specificationId,
            priceCents: $this->priceCents,
            status: $this->status,
        );
    }
}
