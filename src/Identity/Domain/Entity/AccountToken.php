<?php

namespace App\Identity\Domain\Entity;

use App\Identity\Domain\Enum\AccountTokenPurpose;
use Doctrine\ORM\Mapping as ORM;

/**
 * One-time token sent by email (email verification, password reset).
 *
 * Only the SHA-256 hash of the token is stored: the token itself is 256
 * random bits, so a fast hash is enough and a database leak does not reveal
 * usable links. A token belongs to exactly one account, customer or
 * back-office user, and is deleted when used, replaced or when the account is
 * deleted.
 *
 * No repositoryClass: persistence goes through AccountTokenRepositoryInterface
 * (same choice as LockerAction, see docs/architecture.md).
 */
#[ORM\Entity]
#[ORM\Table(name: 'account_token')]
#[ORM\UniqueConstraint(name: 'UNIQ_ACCOUNT_TOKEN_HASH', fields: ['tokenHash'])]
class AccountToken
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 32, enumType: AccountTokenPurpose::class)]
    private AccountTokenPurpose $purpose;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
    private ?Customer $customer = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
    private ?User $user = null;

    #[ORM\Column(length: 64)]
    private string $tokenHash;

    #[ORM\Column]
    private \DateTimeImmutable $expiresAt;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct(Customer|User $account, AccountTokenPurpose $purpose, string $tokenHash, \DateTimeImmutable $now)
    {
        if ($account instanceof Customer) {
            $this->customer = $account;
        } else {
            $this->user = $account;
        }
        $this->purpose = $purpose;
        $this->tokenHash = $tokenHash;
        $this->createdAt = $now;
        $this->expiresAt = $now->add($purpose->lifetime());
    }

    public static function hash(string $plainToken): string
    {
        return hash('sha256', $plainToken);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getPurpose(): AccountTokenPurpose
    {
        return $this->purpose;
    }

    public function getAccount(): Customer|User
    {
        return $this->customer ?? $this->user ?? throw new \LogicException('An account token always belongs to an account.');
    }

    public function getTokenHash(): string
    {
        return $this->tokenHash;
    }

    public function getExpiresAt(): \DateTimeImmutable
    {
        return $this->expiresAt;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function isExpired(\DateTimeImmutable $now): bool
    {
        return $now >= $this->expiresAt;
    }
}
