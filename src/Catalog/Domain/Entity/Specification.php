<?php

namespace App\Catalog\Domain\Entity;

use App\Catalog\Infrastructure\Doctrine\Repository\SpecificationRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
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
    private ?int $width = null;

    #[ORM\Column]
    private ?int $height = null;

    #[ORM\Column]
    private ?int $depth = null;

    #[ORM\Column(length: 255)]
    private ?string $material = null;

    #[ORM\Column(length: 255)]
    private ?string $name = null;

    #[ORM\Column(type: 'boolean', options: ['default' => false])]
    private bool $isRechargeable = false;

    /**
     * @var Collection<int, Locker>
     */
    #[ORM\OneToMany(targetEntity: Locker::class, mappedBy: 'specification')]
    private Collection $lockers;

    public function __construct()
    {
        $this->lockers = new ArrayCollection();
    }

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
        return $this->width;
    }

    public function setWidth(int $width): static
    {
        $this->width = self::dimension('width', $width);

        return $this;
    }

    public function getHeight(): ?int
    {
        return $this->height;
    }

    public function setHeight(int $height): static
    {
        $this->height = self::dimension('height', $height);

        return $this;
    }

    public function getDepth(): ?int
    {
        return $this->depth;
    }

    public function setDepth(int $depth): static
    {
        $this->depth = self::dimension('depth', $depth);

        return $this;
    }

    public function getMaterial(): ?string
    {
        return $this->material;
    }

    public function setMaterial(string $material): static
    {
        $this->material = $material;

        return $this;
    }

    public function getName(): ?string
    {
        return $this->name;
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

    /**
     * @return Collection<int, Locker>
     */
    public function getLockers(): Collection
    {
        return $this->lockers;
    }

    public function addLocker(Locker $locker): static
    {
        if (!$this->lockers->contains($locker)) {
            $this->lockers->add($locker);
            $locker->setSpecification($this);
        }

        return $this;
    }

    public function removeLocker(Locker $locker): static
    {
        if ($this->lockers->removeElement($locker)) {
            // set the owning side to null (unless already changed)
            if ($locker->getSpecification() === $this) {
                $locker->setSpecification(null);
            }
        }

        return $this;
    }
}
