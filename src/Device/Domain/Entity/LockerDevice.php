<?php

declare(strict_types=1);

namespace App\Device\Domain\Entity;

use App\Catalog\Domain\Entity\LockerBay;
use Doctrine\ORM\Mapping as ORM;

/**
 * A locker board (ESP32) installed in a bay. It drives one door per channel:
 * a locker is wired to a (device, channel) pair (Locker::wireTo()). The
 * identifier is what the board sends in its "identify" message.
 */
#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'uniq_locker_device_identifier', columns: ['identifier'])]
class LockerDevice
{
    // Same alphabet and length as the identifier accepted by the WebSocket server.
    public const IDENTIFIER_PATTERN = '/^[A-Za-z0-9._:-]{1,100}$/';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 100)]
    private string $identifier;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private LockerBay $lockerBay;

    // Last message received from the board (identify, heartbeat, answer…).
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $lastSeenAt = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct(string $identifier, LockerBay $lockerBay, ?\DateTimeImmutable $createdAt = null)
    {
        if (preg_match(self::IDENTIFIER_PATTERN, $identifier) !== 1) {
            throw new \InvalidArgumentException('A device identifier is 1 to 100 letters, digits or "._:-".');
        }

        $this->identifier = $identifier;
        $this->lockerBay = $lockerBay;
        $this->createdAt = $createdAt ?? new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getIdentifier(): string
    {
        return $this->identifier;
    }

    public function getLockerBay(): LockerBay
    {
        return $this->lockerBay;
    }

    public function getLastSeenAt(): ?\DateTimeImmutable
    {
        return $this->lastSeenAt;
    }

    public function markSeen(\DateTimeImmutable $seenAt): void
    {
        if ($this->lastSeenAt === null || $seenAt > $this->lastSeenAt) {
            $this->lastSeenAt = $seenAt;
        }
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
