<?php

namespace App\Identity\Domain\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Long-lived token that obtains new short-lived JWTs (#67). One per logged-in
 * device; rotated at each use (the used token is deleted, a new one issued).
 *
 * Only the SHA-256 hash is stored. The token records the session version of
 * its account when it was issued: a password change bumps the version, which
 * revokes every refresh token of the account at once.
 *
 * No repositoryClass, see AccountToken.
 */
#[ORM\Entity]
#[ORM\Table(name: 'refresh_token')]
#[ORM\UniqueConstraint(name: 'UNIQ_REFRESH_TOKEN_HASH', fields: ['tokenHash'])]
#[ORM\Index(name: 'IDX_REFRESH_TOKEN_EXPIRES_AT', fields: ['expiresAt'])]
class RefreshToken
{
    public const LIFETIME = 'P30D';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
    private ?Customer $customer = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
    private ?User $user = null;

    #[ORM\Column(length: 64)]
    private string $tokenHash;

    #[ORM\Column]
    private int $sessionVersion;

    #[ORM\Column]
    private \DateTimeImmutable $expiresAt;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct(Customer|User $account, string $tokenHash, \DateTimeImmutable $now)
    {
        if ($account instanceof Customer) {
            $this->customer = $account;
        } else {
            $this->user = $account;
        }
        $this->tokenHash = $tokenHash;
        $this->sessionVersion = $account->getSessionVersion();
        $this->createdAt = $now;
        $this->expiresAt = $now->add(new \DateInterval(self::LIFETIME));
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getAccount(): Customer|User
    {
        return $this->customer ?? $this->user ?? throw new \LogicException('A refresh token always belongs to an account.');
    }

    public function getTokenHash(): string
    {
        return $this->tokenHash;
    }

    public function getSessionVersion(): int
    {
        return $this->sessionVersion;
    }

    public function getExpiresAt(): \DateTimeImmutable
    {
        return $this->expiresAt;
    }

    /**
     * Expired, or issued before the account's sessions were revoked.
     */
    public function isUsable(\DateTimeImmutable $now): bool
    {
        return $now < $this->expiresAt && $this->sessionVersion === $this->getAccount()->getSessionVersion();
    }
}
