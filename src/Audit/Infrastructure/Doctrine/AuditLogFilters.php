<?php

declare(strict_types=1);

namespace App\Audit\Infrastructure\Doctrine;

/**
 * Query filters of GET /api/admin/audit-log (#89). Null: no filter.
 */
final readonly class AuditLogFilters
{
    public function __construct(
        public ?int $actorId = null,
        public ?int $companyId = null,
        public ?string $resource = null,
        public ?string $resourceId = null,
        public ?\DateTimeImmutable $since = null,
        public ?\DateTimeImmutable $until = null,
    ) {
    }
}
