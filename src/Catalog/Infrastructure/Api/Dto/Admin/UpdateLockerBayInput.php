<?php

namespace App\Catalog\Infrastructure\Api\Dto\Admin;

use App\Catalog\Application\UpdateLockerBay\UpdateLockerBayCommand;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Body of PATCH /api/admin/locker-bays/{id}. An absent or null field is left unchanged.
 */
final class UpdateLockerBayInput
{
    #[Assert\NotBlank(allowNull: true, normalizer: 'trim')]
    #[Assert\Length(max: 255)]
    public ?string $name = null;

    #[Assert\Range(min: -90, max: 90)]
    public ?float $latitude = null;

    #[Assert\Range(min: -180, max: 180)]
    public ?float $longitude = null;

    /** Replaces the whole address of the bay. */
    #[Assert\Valid]
    public ?LockerBayAddressInput $address = null;

    public function toCommand(): UpdateLockerBayCommand
    {
        return new UpdateLockerBayCommand(
            name: $this->name !== null ? trim($this->name) : null,
            latitude: Coordinates::format($this->latitude),
            longitude: Coordinates::format($this->longitude),
            address: $this->address?->toAddress(),
        );
    }
}
