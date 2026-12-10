<?php

declare(strict_types=1);

namespace App\Audit\Application\RecordAdminAction;

use App\Audit\Domain\Entity\AuditLogEntry;
use App\Audit\Domain\Repository\AuditLogRepositoryInterface;
use App\Audit\Domain\Service\AuditPayload;
use Psr\Clock\ClockInterface;

/**
 * Records a successful write of a back-office user in the audit log (#89),
 * with its body, secrets masked. The entry belongs to the company of the
 * user (operators read the entries of their company), or to none for a
 * platform admin.
 */
final class RecordAdminAction
{
    public function __construct(
        private readonly AuditLogRepositoryInterface $entries,
        private readonly ClockInterface $clock,
    ) {
    }

    public function __invoke(RecordAdminActionCommand $command): AuditLogEntry
    {
        $entry = new AuditLogEntry(
            occurredAt: $this->clock->now(),
            actorId: (int) $command->actor->getId(),
            actorEmail: (string) $command->actor->getEmail(),
            companyId: $command->platformWide ? null : $command->actor->getCompany()?->getId(),
            method: $command->method,
            path: mb_substr($command->path, 0, 255),
            operation: mb_substr($command->operation, 0, 255),
            resource: mb_substr($command->resource, 0, 100),
            resourceId: $command->resourceId !== null ? mb_substr($command->resourceId, 0, 64) : null,
            statusCode: $command->statusCode,
            payload: $command->payload !== null ? AuditPayload::sanitize($command->payload) : null,
            ip: $command->ip,
        );
        $this->entries->add($entry);

        return $entry;
    }
}
