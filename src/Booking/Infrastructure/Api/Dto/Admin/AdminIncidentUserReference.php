<?php

namespace App\Booking\Infrastructure\Api\Dto\Admin;

use App\Identity\Domain\Entity\User;

/**
 * Back-office user who handled an incident.
 */
final class AdminIncidentUserReference
{
    public function __construct(
        public readonly ?int $id,
        public readonly ?string $email,
    ) {
    }

    public static function fromEntity(?User $user): ?self
    {
        return $user !== null ? new self($user->getId(), $user->getEmail()) : null;
    }
}
