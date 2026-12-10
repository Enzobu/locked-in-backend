<?php

namespace App\Catalog\Infrastructure\Api\Dto\Admin;

use App\Catalog\Application\CreateSpecification\CreateSpecificationCommand;
use App\Catalog\Application\UpdateSpecification\UpdateSpecificationCommand;
use App\Catalog\Domain\Entity\Specification;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Body of POST /api/admin/specifications (every field required) and of
 * PATCH /api/admin/specifications/{id} (absent or null = unchanged).
 * Dimensions are inside dimensions, in centimetres.
 */
final class SpecificationInput
{
    #[Assert\NotBlank(allowNull: true, normalizer: 'trim')]
    #[Assert\NotNull(groups: ['create'])]
    #[Assert\Length(max: 255)]
    public ?string $name = null;

    #[Assert\NotNull(groups: ['create'])]
    #[Assert\Range(min: 1, max: Specification::MAX_DIMENSION)]
    public ?int $width = null;

    #[Assert\NotNull(groups: ['create'])]
    #[Assert\Range(min: 1, max: Specification::MAX_DIMENSION)]
    public ?int $height = null;

    #[Assert\NotNull(groups: ['create'])]
    #[Assert\Range(min: 1, max: Specification::MAX_DIMENSION)]
    public ?int $depth = null;

    #[Assert\NotBlank(allowNull: true, normalizer: 'trim')]
    #[Assert\NotNull(groups: ['create'])]
    #[Assert\Length(max: 255)]
    public ?string $material = null;

    // Charging socket inside the locker.
    #[Assert\Type('bool')]
    public ?bool $rechargeable = null;

    public function toCreateCommand(): CreateSpecificationCommand
    {
        return new CreateSpecificationCommand(
            name: trim((string) $this->name),
            width: (int) $this->width,
            height: (int) $this->height,
            depth: (int) $this->depth,
            material: trim((string) $this->material),
            rechargeable: $this->rechargeable ?? false,
        );
    }

    public function toUpdateCommand(): UpdateSpecificationCommand
    {
        return new UpdateSpecificationCommand(
            name: $this->name !== null ? trim($this->name) : null,
            width: $this->width,
            height: $this->height,
            depth: $this->depth,
            material: $this->material !== null ? trim($this->material) : null,
            rechargeable: $this->rechargeable,
        );
    }
}
