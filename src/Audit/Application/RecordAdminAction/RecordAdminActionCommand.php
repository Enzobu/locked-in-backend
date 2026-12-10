<?php

declare(strict_types=1);

namespace App\Audit\Application\RecordAdminAction;

use App\Identity\Domain\Entity\User;

final readonly class RecordAdminActionCommand
{
    /**
     * @param array<mixed>|null $payload raw request body (decoded JSON)
     */
    public function __construct(
        public User $actor,
        public string $method,
        public string $path,
        public string $operation,
        public string $resource,
        public ?string $resourceId,
        public int $statusCode,
        public ?array $payload,
        public ?string $ip,
        // ROLE_ADMIN: acts for the whole platform, the entry belongs to no company.
        public bool $platformWide = false,
    ) {
    }
}
