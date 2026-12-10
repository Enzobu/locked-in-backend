<?php

namespace App\Tests\Double;

use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Minimal customer account (id + ROLE_CUSTOMER) for the audit log tests.
 */
final class AuditedCustomer implements UserInterface
{
    public function __construct(private readonly int $id, private readonly string $email)
    {
    }

    public function getId(): int
    {
        return $this->id;
    }

    public function getRoles(): array
    {
        return ['ROLE_CUSTOMER'];
    }

    public function eraseCredentials(): void
    {
    }

    public function getUserIdentifier(): string
    {
        return $this->email;
    }
}
