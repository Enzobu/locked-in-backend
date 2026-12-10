<?php

namespace App\Catalog\Domain\Entity;

use App\Catalog\Infrastructure\Doctrine\Repository\LockerBayRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: LockerBayRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_company_locker_bay_name', columns: ['company_id', 'name'])]
// Search by distance (bounding box first) and by city (#94).
#[ORM\Index(name: 'idx_locker_bay_coordinates', columns: ['latitude', 'longitude'])]
#[ORM\Index(name: 'idx_locker_bay_city', columns: ['address_city'])]
#[ORM\HasLifecycleCallbacks]
class LockerBay
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    private ?string $name = null;

    #[ORM\Column(type: 'decimal', precision: 10, scale: 7)]
    private ?string $latitude = null;

    #[ORM\Column(type: 'decimal', precision: 10, scale: 7)]
    private ?string $longitude = null;

    #[ORM\Embedded(class: LockerBayAddress::class, columnPrefix: 'address_')]
    private LockerBayAddress $address;

    #[ORM\ManyToOne(inversedBy: 'lockerBays')]
    #[ORM\JoinColumn(nullable: false)]
    private ?Company $company = null;

    /**
     * @var Collection<int, Locker>
     */
    #[ORM\OneToMany(targetEntity: Locker::class, mappedBy: 'lockerBay')]
    private Collection $lockers;

    #[ORM\Column(nullable: true)]
    private ?int $maxDuration = null;

    #[ORM\Column(nullable: true)]
    private ?int $minDuration = null;

    #[ORM\Column(options: ['default' => 0])]
    private int $overtimeSurchargePercent = 0;

    #[ORM\Column]
    private ?\DateTimeImmutable $createdAt = null;

    #[ORM\Column]
    private ?\DateTimeImmutable $updatedAt = null;

    public function __construct()
    {
        $this->lockers = new ArrayCollection();
        $this->address = new LockerBayAddress();
        $this->createdAt = new \DateTimeImmutable();
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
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

    public function getLatitude(): ?string
    {
        return $this->latitude;
    }

    public function setLatitude(string $latitude): static
    {
        $this->latitude = $latitude;

        return $this;
    }

    public function getLongitude(): ?string
    {
        return $this->longitude;
    }

    public function setLongitude(string $longitude): static
    {
        $this->longitude = $longitude;

        return $this;
    }

    /**
     * Where the lockers are, null when the bay has no address yet.
     */
    public function getAddress(): ?LockerBayAddress
    {
        return $this->address->isEmpty() ? null : $this->address;
    }

    public function setAddress(?LockerBayAddress $address): static
    {
        $this->address = $address ?? new LockerBayAddress();

        return $this;
    }

    public function getCompany(): ?Company
    {
        return $this->company;
    }

    public function setCompany(?Company $company): static
    {
        $this->company = $company;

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
            $locker->setLockerBay($this);
        }

        return $this;
    }

    public function removeLocker(Locker $locker): static
    {
        if ($this->lockers->removeElement($locker)) {
            // set the owning side to null (unless already changed)
            if ($locker->getLockerBay() === $this) {
                $locker->setLockerBay(null);
            }
        }

        return $this;
    }

    public function getMaxDuration(): ?int
    {
        return $this->maxDuration;
    }

    public function setMaxDuration(?int $maxDuration): static
    {
        $this->maxDuration = self::duration($maxDuration);

        return $this;
    }

    public function getMinDuration(): ?int
    {
        return $this->minDuration;
    }

    public function setMinDuration(?int $minDuration): static
    {
        $this->minDuration = self::duration($minDuration);

        return $this;
    }

    private static function duration(?int $minutes): ?int
    {
        if ($minutes !== null && $minutes < 0) {
            throw new \InvalidArgumentException('A duration bound cannot be negative.');
        }

        return $minutes;
    }

    /**
     * True when a booking of this many minutes fits the bay's bounds (a null
     * bound means no limit). The rule applied by Booking (#73) and by the
     * availability search (#94).
     */
    public function acceptsDuration(int $minutes): bool
    {
        return ($this->minDuration === null || $minutes >= $this->minDuration)
            && ($this->maxDuration === null || $minutes <= $this->maxDuration);
    }

    /**
     * Duration of a booking window in whole minutes, as compared with the bounds.
     */
    public static function durationMinutes(\DateTimeImmutable $startsAt, \DateTimeImmutable $endsAt): int
    {
        return intdiv($endsAt->getTimestamp() - $startsAt->getTimestamp(), 60);
    }

    public function getCreatedAt(): ?\DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getOvertimeSurchargePercent(): int
    {
        return $this->overtimeSurchargePercent;
    }

    public function setOvertimeSurchargePercent(int $overtimeSurchargePercent): static
    {
        $this->overtimeSurchargePercent = max(0, $overtimeSurchargePercent);

        return $this;
    }

    public function getUpdatedAt(): ?\DateTimeImmutable
    {
        return $this->updatedAt;
    }

    #[ORM\PrePersist]
    public function onPrePersist(): void
    {
        $now = new \DateTimeImmutable();
        $this->createdAt ??= $now;
        $this->updatedAt = $now;
    }

    #[ORM\PreUpdate]
    public function onPreUpdate(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }
}
