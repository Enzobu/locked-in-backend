<?php

declare(strict_types=1);

namespace App\Audit\Infrastructure\Api\Resource\Admin;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use ApiPlatform\OpenApi\Model\Parameter;
use App\Audit\Domain\Entity\AuditLogEntry;
use App\Audit\Infrastructure\Api\Provider\Admin\AdminAuditLogProvider;

/**
 * Audit log of the admin API (#89): who changed what, and when. One entry per
 * successful write under /api/admin, with its body (secrets masked). Read
 * only, most recent first. Operators read the entries of the users of their
 * company, platform admins every entry.
 */
#[ApiResource(
    shortName: 'AdminAuditLog',
    operations: [
        new GetCollection(
            uriTemplate: '/admin/audit-log',
            security: "is_granted('ROLE_OPERATOR')",
            provider: AdminAuditLogProvider::class,
            openapi: new OpenApiOperation(
                summary: 'List the admin actions in scope, most recent first',
                parameters: [
                    new Parameter(name: 'actorId', in: 'query', description: 'Only the actions of this back-office user.', required: false, schema: ['type' => 'integer']),
                    new Parameter(name: 'companyId', in: 'query', description: 'Only the actions of the users of this company (platform admins).', required: false, schema: ['type' => 'integer']),
                    new Parameter(name: 'resource', in: 'query', description: 'Only the actions on this resource (AdminLocker, AdminLockerDevice…).', required: false, schema: ['type' => 'string']),
                    new Parameter(name: 'resourceId', in: 'query', description: 'Only the actions on this resource id (with resource).', required: false, schema: ['type' => 'string']),
                    new Parameter(name: 'since', in: 'query', description: 'Only the actions at or after this date (ISO 8601 with an offset, "+" encoded as %2B; 400 without one).', required: false, schema: ['type' => 'string', 'format' => 'date-time']),
                    new Parameter(name: 'until', in: 'query', description: 'Only the actions before this date (ISO 8601 with an offset).', required: false, schema: ['type' => 'string', 'format' => 'date-time']),
                ],
                extensionProperties: ['x-apiplatform-tag' => 'admin'],
            ),
        ),
        new Get(
            uriTemplate: '/admin/audit-log/{id}',
            security: "is_granted('ROLE_OPERATOR')",
            provider: AdminAuditLogProvider::class,
            openapi: new OpenApiOperation(summary: 'Get an admin action in scope', extensionProperties: ['x-apiplatform-tag' => 'admin']),
        ),
    ],
    normalizationContext: ['skip_null_values' => false],
)]
final class AdminAuditLogResource
{
    /**
     * @param array<mixed>|null $payload
     */
    public function __construct(
        #[ApiProperty(identifier: true)]
        public readonly ?int $id = null,
        public readonly ?\DateTimeImmutable $occurredAt = null,
        public readonly ?int $actorId = null,
        public readonly ?string $actorEmail = null,
        public readonly ?int $companyId = null,
        public readonly ?string $method = null,
        public readonly ?string $path = null,
        public readonly ?string $operation = null,
        public readonly ?string $resource = null,
        public readonly ?string $resourceId = null,
        public readonly ?int $statusCode = null,
        // Request body, secrets (password, secret, token) masked.
        public readonly ?array $payload = null,
        public readonly ?string $ip = null,
    ) {
    }

    public static function fromEntity(AuditLogEntry $entry): self
    {
        return new self(
            id: $entry->getId(),
            occurredAt: $entry->getOccurredAt(),
            actorId: $entry->getActorId(),
            actorEmail: $entry->getActorEmail(),
            companyId: $entry->getCompanyId(),
            method: $entry->getMethod(),
            path: $entry->getPath(),
            operation: $entry->getOperation(),
            resource: $entry->getResource(),
            resourceId: $entry->getResourceId(),
            statusCode: $entry->getStatusCode(),
            payload: $entry->getPayload(),
            ip: $entry->getIp(),
        );
    }
}
