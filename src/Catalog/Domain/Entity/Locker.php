<?php

namespace App\Catalog\Domain\Entity;

use App\Catalog\Domain\Enum\LockerStatus;
use App\Catalog\Infrastructure\Doctrine\Repository\LockerRepository;
use App\Device\Domain\Entity\LockerDevice;
use App\Device\Domain\Enum\DoorState;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: LockerRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_locker_bay_number', columns: ['locker_bay_id', 'number'])]
#[ORM\UniqueConstraint(name: 'uniq_locker_device_channel', columns: ['device_id', 'channel'])]
#[ORM\HasLifecycleCallbacks]
class Locker
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column]
    private int $number;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Specification $specification;

    #[ORM\Column]
    private int $priceCents;

    #[ORM\ManyToOne(inversedBy: 'lockers')]
    #[ORM\JoinColumn(nullable: false)]
    private LockerBay $lockerBay;

    #[ORM\Column(length: 50, enumType: LockerStatus::class)]
    private LockerStatus $status = LockerStatus::AVAILABLE;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $lastSeenAt = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column]
    private \DateTimeImmutable $updatedAt;

    // Board driving the door, and index of the door on the board (#70). Both
    // null when the locker is not wired yet: it cannot be opened.
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true)]
    private ?LockerDevice $device = null;

    #[ORM\Column(type: 'smallint', nullable: true, options: ['unsigned' => true])]
    private ?int $channel = null;

    // Last state of the door reported by its board (#89), and when it changed.
    #[ORM\Column(length: 20, enumType: DoorState::class, options: ['default' => 'unknown'])]
    private DoorState $doorState = DoorState::UNKNOWN;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $doorStateChangedAt = null;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNumber(): ?int
    {
        return $this->number ?? null;
    }

    public function setNumber(int $number): static
    {
        if ($number < 1) {
            throw new \InvalidArgumentException('A locker number starts at 1.');
        }
        $this->number = $number;

        return $this;
    }

    public function getSpecification(): ?Specification
    {
        return $this->specification ?? null;
    }

    public function setSpecification(Specification $specification): static
    {
        $this->specification = $specification;

        return $this;
    }

    public function getPriceCents(): ?int
    {
        return $this->priceCents ?? null;
    }

    public function setPriceCents(int $priceCents): static
    {
        if ($priceCents < 0) {
            throw new \InvalidArgumentException('A locker price cannot be negative.');
        }
        $this->priceCents = $priceCents;

        return $this;
    }

    public function getLockerBay(): ?LockerBay
    {
        return $this->lockerBay ?? null;
    }

    public function setLockerBay(LockerBay $lockerBay): static
    {
        $this->lockerBay = $lockerBay;

        return $this;
    }

    public function getStatus(): LockerStatus
    {
        return $this->status;
    }

    public function setStatus(LockerStatus $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getLastSeenAt(): ?\DateTimeImmutable
    {
        return $this->lastSeenAt;
    }

    public function setLastSeenAt(?\DateTimeImmutable $lastSeenAt): static
    {
        $this->lastSeenAt = $lastSeenAt;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    #[ORM\PrePersist]
    public function onPrePersist(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }

    #[ORM\PreUpdate]
    public function onPreUpdate(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getDevice(): ?LockerDevice
    {
        return $this->device;
    }

    /**
     * Door index on the board, starting at 1.
     */
    public function getChannel(): ?int
    {
        return $this->channel;
    }

    public function isWired(): bool
    {
        return $this->device !== null && $this->channel !== null;
    }

    /**
     * Wires the locker to a door of a board. Consistency (same bay, free
     * channel) is checked by Device's WireLockerDoor use case.
     */
    public function wireTo(LockerDevice $device, int $channel): static
    {
        if ($channel < 1) {
            throw new \InvalidArgumentException('A door channel starts at 1.');
        }

        if ($this->device !== $device || $this->channel !== $channel) {
            // Another door: what was known about the previous one no longer applies.
            $this->forgetDoorState();
        }

        $this->device = $device;
        $this->channel = $channel;

        return $this;
    }

    public function unwire(): static
    {
        $this->device = null;
        $this->channel = null;
        $this->forgetDoorState();

        return $this;
    }

    public function getDoorState(): DoorState
    {
        return $this->doorState;
    }

    public function getDoorStateChangedAt(): ?\DateTimeImmutable
    {
        return $this->doorStateChangedAt;
    }

    /**
     * Records the door state reported by the board (#89). A report older than
     * the known state is ignored. Returns true when the state changed.
     */
    public function recordDoorState(DoorState $state, \DateTimeImmutable $at): bool
    {
        if ($this->doorStateChangedAt !== null && $at < $this->doorStateChangedAt) {
            return false;
        }
        if ($state === $this->doorState) {
            return false;
        }

        $this->doorState = $state;
        $this->doorStateChangedAt = $at;

        return true;
    }

    private function forgetDoorState(): void
    {
        $this->doorState = DoorState::UNKNOWN;
        $this->doorStateChangedAt = null;
    }
}
