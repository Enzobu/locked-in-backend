<?php

namespace App\Catalog\Infrastructure\Api\Dto\Admin;

use App\Catalog\Application\CreateLockerBay\CreateLockerBayCommand;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Body of POST /api/admin/locker-bays.
 */
final class CreateLockerBayInput
{
    #[Assert\NotNull]
    #[Assert\Positive]
    public ?int $companyId = null;

    #[Assert\NotBlank(normalizer: 'trim')]
    #[Assert\Length(max: 255)]
    public ?string $name = null;

    #[Assert\NotNull]
    #[Assert\Range(min: -90, max: 90)]
    public ?float $latitude = null;

    #[Assert\NotNull]
    #[Assert\Range(min: -180, max: 180)]
    public ?float $longitude = null;

    /** Minutes; null for no minimum. */
    #[Assert\PositiveOrZero]
    public ?int $minDuration = null;

    /** Minutes; null for no maximum. */
    #[Assert\PositiveOrZero]
    public ?int $maxDuration = null;

    #[Assert\PositiveOrZero]
    public ?int $overtimeSurchargePercent = null;

    /** Where the lockers are; the company's address when absent. */
    #[Assert\Valid]
    public ?LockerBayAddressInput $address = null;

    public function toCommand(): CreateLockerBayCommand
    {
        return new CreateLockerBayCommand(
            companyId: (int) $this->companyId,
            name: trim((string) $this->name),
            latitude: (string) Coordinates::format($this->latitude),
            longitude: (string) Coordinates::format($this->longitude),
            minDuration: $this->minDuration,
            maxDuration: $this->maxDuration,
            overtimeSurchargePercent: $this->overtimeSurchargePercent ?? 0,
            address: $this->address?->toAddress(),
        );
    }
}
