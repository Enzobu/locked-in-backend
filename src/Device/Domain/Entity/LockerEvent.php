<?php

namespace App\Device\Domain\Entity;

use App\Device\Domain\Enum\LockerEventType;
use App\Booking\Domain\Entity\Reservation;
use App\Catalog\Domain\Entity\Locker;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class LockerEvent
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private Locker $locker;

    #[ORM\ManyToOne]
    private ?Reservation $reservation = null;

    #[ORM\Column(length: 100, enumType: LockerEventType::class)]
    private LockerEventType $type;

    /** @var array<string, mixed>|null */
    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $payload = null;

    #[ORM\Column]
    private \DateTimeImmutable $occurredAt;

    public function __construct()
    {
        $this->occurredAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getLocker(): ?Locker
    {
        return $this->locker ?? null;
    }

    public function setLocker(Locker $locker): static
    {
        $this->locker = $locker;

        return $this;
    }

    public function getReservation(): ?Reservation
    {
        return $this->reservation;
    }

    public function setReservation(?Reservation $reservation): static
    {
        $this->reservation = $reservation;

        return $this;
    }

    public function getType(): ?LockerEventType
    {
        return $this->type ?? null;
    }

    public function setType(LockerEventType $type): static
    {
        $this->type = $type;

        return $this;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getPayload(): ?array
    {
        return $this->payload;
    }

    /**
     * @param array<string, mixed>|null $payload
     */
    public function setPayload(?array $payload): static
    {
        $this->payload = $payload;

        return $this;
    }

    public function getOccurredAt(): \DateTimeImmutable
    {
        return $this->occurredAt;
    }

    public function setOccurredAt(\DateTimeImmutable $occurredAt): static
    {
        $this->occurredAt = $occurredAt;

        return $this;
    }
}
