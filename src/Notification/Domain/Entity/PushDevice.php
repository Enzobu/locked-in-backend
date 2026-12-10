<?php

namespace App\Notification\Domain\Entity;

use App\Identity\Domain\Entity\Customer;
use App\Notification\Domain\Enum\PushPlatform;
use Doctrine\ORM\Mapping as ORM;

/**
 * A device of a customer that receives push notifications (#93): its
 * Firebase Cloud Messaging registration token.
 *
 * A token identifies one app installation: it belongs to the last customer
 * who registered it (a shared phone switching accounts moves it). The token
 * is removed when the app unregisters it (logout), when FCM reports it
 * invalid, or when the customer account is anonymized.
 */
#[ORM\Entity]
#[ORM\Table(name: 'push_device')]
#[ORM\UniqueConstraint(name: 'uniq_push_device_token', columns: ['token'])]
class PushDevice
{
    public const TOKEN_MAX_LENGTH = 512;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Customer $customer;

    #[ORM\Column(length: self::TOKEN_MAX_LENGTH)]
    private string $token;

    #[ORM\Column(length: 10, enumType: PushPlatform::class)]
    private PushPlatform $platform;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    // Last registration by the app (at each launch): tells live devices from forgotten ones.
    #[ORM\Column]
    private \DateTimeImmutable $lastRegisteredAt;

    public function __construct(Customer $customer, string $token, PushPlatform $platform, \DateTimeImmutable $now)
    {
        $this->customer = $customer;
        $this->token = $token;
        $this->platform = $platform;
        $this->createdAt = $now;
        $this->lastRegisteredAt = $now;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCustomer(): Customer
    {
        return $this->customer;
    }

    public function getToken(): string
    {
        return $this->token;
    }

    public function getPlatform(): PushPlatform
    {
        return $this->platform;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getLastRegisteredAt(): \DateTimeImmutable
    {
        return $this->lastRegisteredAt;
    }

    /**
     * The app registered the token again, possibly for another customer.
     */
    public function register(Customer $customer, PushPlatform $platform, \DateTimeImmutable $now): void
    {
        $this->customer = $customer;
        $this->platform = $platform;
        $this->lastRegisteredAt = $now;
    }
}
