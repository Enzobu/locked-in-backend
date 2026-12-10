<?php

namespace App\Catalog\Domain\Entity;

use App\Catalog\Infrastructure\Doctrine\Repository\SpecificationRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: SpecificationRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_specification_name', columns: ['name'])]
class Specification
{
    // Largest inner dimension of a locker, in centimeters.
    public const MAX_DIMENSION = 1000;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private int $width;

    #[ORM\Column]
    private int $height;

    #[ORM\Column]
    private int $depth;

    #[ORM\Column(length: 255)]
    private string $material;

    #[ORM\Column(length: 255)]
    private string $name;

    #[ORM\Column(type: 'boolean', options: ['default' => false])]
    private bool $isRechargeable = false;

    private static function dimension(string $name, int $centimeters): int
    {
        if ($centimeters < 1 || $centimeters > self::MAX_DIMENSION) {
            throw new \InvalidArgumentException(\sprintf('The %s of a locker is 1 to %d cm.', $name, self::MAX_DIMENSION));
        }

        return $centimeters;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getWidth(): ?int
    {
        return $this->width ?? null;
    }

    public function setWidth(int $width): static
    {
        $this->width = self::dimension('width', $width);

        return $this;
    }

    public function getHeight(): ?int
    {
        return $this->height ?? null;
    }

    public function setHeight(int $height): static
    {
        $this->height = self::dimension('height', $height);

        return $this;
    }

    public function getDepth(): ?int
    {
        return $this->depth ?? null;
    }

    public function setDepth(int $depth): static
    {
        $this->depth = self::dimension('depth', $depth);

        return $this;
    }

    public function getMaterial(): ?string
    {
        return $this->material ?? null;
    }

    public function setMaterial(string $material): static
    {
        $this->material = $material;

        return $this;
    }

    public function getName(): ?string
    {
        return $this->name ?? null;
    }

    public function setName(string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function isRechargeable(): ?bool
    {
        return $this->isRechargeable;
    }

    public function setIsRechargeable(bool $isRechargeable): static
    {
        $this->isRechargeable = $isRechargeable;

        return $this;
    }

}
