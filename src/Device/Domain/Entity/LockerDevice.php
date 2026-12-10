<?php

declare(strict_types=1);

namespace App\Device\Domain\Entity;

use App\Catalog\Domain\Entity\LockerBay;
use App\Device\Domain\Service\DeviceSecret;
use Doctrine\ORM\Mapping as ORM;

/**
 * A locker board (ESP32) installed in a bay. It drives one door per channel:
 * a locker is wired to a (device, channel) pair (Locker::wireTo()). The
 * identifier is what the board sends in its "identify" message, with its
 * secret (#71, see DeviceSecret). A board without credentials (never issued,
 * or revoked) cannot connect, and no command is signed for it.
 */
#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'uniq_locker_device_identifier', columns: ['identifier'])]
class LockerDevice
{
    // Same alphabet and length as the identifier accepted by the WebSocket server.
    public const IDENTIFIER_PATTERN = '/^[A-Za-z0-9._:-]{1,100}$/';

    // Doors a board drives (#89): 8 by default, 64 at most (protocol limit).
    public const DEFAULT_CHANNEL_COUNT = 8;
    public const MAX_CHANNEL_COUNT = 64;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 100)]
    private string $identifier;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private LockerBay $lockerBay;

    // SHA-256 of the secret (hex), null when revoked or never issued.
    #[ORM\Column(length: 64, nullable: true)]
    private ?string $secretHash = null;

    // Key the commands are signed with (hex), derived from the secret.
    #[ORM\Column(length: 64, nullable: true)]
    private ?string $signingKey = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $credentialsIssuedAt = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $revokedAt = null;

    // Last message received from the board (identify, heartbeat, answer…).
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $lastSeenAt = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    // Number of doors of the board: a locker is wired to a channel from 1 to it.
    #[ORM\Column(type: 'smallint', options: ['unsigned' => true, 'default' => self::DEFAULT_CHANNEL_COUNT])]
    private int $channelCount = self::DEFAULT_CHANNEL_COUNT;

    public function __construct(string $identifier, LockerBay $lockerBay, ?\DateTimeImmutable $createdAt = null, int $channelCount = self::DEFAULT_CHANNEL_COUNT)
    {
        if (preg_match(self::IDENTIFIER_PATTERN, $identifier) !== 1) {
            throw new \InvalidArgumentException('A device identifier is 1 to 100 letters, digits or "._:-".');
        }

        $this->identifier = $identifier;
        $this->lockerBay = $lockerBay;
        $this->createdAt = $createdAt ?? new \DateTimeImmutable();
        $this->changeChannelCount($channelCount);
    }

    public function getChannelCount(): int
    {
        return $this->channelCount;
    }

    public function hasChannel(int $channel): bool
    {
        return $channel >= 1 && $channel <= $this->channelCount;
    }

    /**
     * The wiring stays consistent: UpdateLockerDevice refuses a count below
     * a wired channel.
     */
    public function changeChannelCount(int $channelCount): void
    {
        if ($channelCount < 1 || $channelCount > self::MAX_CHANNEL_COUNT) {
            throw new \InvalidArgumentException(\sprintf('A device drives 1 to %d doors.', self::MAX_CHANNEL_COUNT));
        }

        $this->channelCount = $channelCount;
    }

    /**
     * The board was installed in another bay. Only when no locker is wired
     * to it (checked by UpdateLockerDevice).
     */
    public function moveTo(LockerBay $lockerBay): void
    {
        $this->lockerBay = $lockerBay;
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

    /**
     * Replaces the credentials of the board with this secret: the previous
     * secret stops working.
     */
    public function issueCredentials(string $secret, \DateTimeImmutable $issuedAt): void
    {
        if (!DeviceSecret::isWellFormed($secret)) {
            throw new \InvalidArgumentException('A device secret is 16 to 128 base64url characters.');
        }

        $this->secretHash = DeviceSecret::hash($secret);
        $this->signingKey = DeviceSecret::signingKey($secret);
        $this->credentialsIssuedAt = $issuedAt;
        $this->revokedAt = null;
    }

    /**
     * The board can no longer connect until new credentials are issued.
     */
    public function revokeCredentials(\DateTimeImmutable $revokedAt): void
    {
        $this->secretHash = null;
        $this->signingKey = null;
        $this->revokedAt = $revokedAt;
    }

    public function hasCredentials(): bool
    {
        return $this->secretHash !== null && $this->signingKey !== null;
    }

    public function verifySecret(mixed $secret): bool
    {
        return $this->secretHash !== null
            && DeviceSecret::isWellFormed($secret)
            && hash_equals($this->secretHash, DeviceSecret::hash($secret));
    }

    public function getSigningKey(): ?string
    {
        return $this->signingKey;
    }

    public function getCredentialsIssuedAt(): ?\DateTimeImmutable
    {
        return $this->credentialsIssuedAt;
    }

    public function getRevokedAt(): ?\DateTimeImmutable
    {
        return $this->revokedAt;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
