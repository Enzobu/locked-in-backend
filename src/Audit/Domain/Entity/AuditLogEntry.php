<?php

declare(strict_types=1);

namespace App\Audit\Domain\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * One write made through the admin API (#89): who, what, when. Immutable,
 * and self-contained: the account and the company are copied as plain
 * values, so that an entry outlives them unchanged.
 */
#[ORM\Entity]
#[ORM\Index(name: 'idx_audit_log_occurred_at', columns: ['occurred_at'])]
#[ORM\Index(name: 'idx_audit_log_company', columns: ['company_id', 'occurred_at'])]
#[ORM\Index(name: 'idx_audit_log_resource', columns: ['resource', 'resource_id'])]
class AuditLogEntry
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /**
     * @param array<string, mixed>|null $payload request body, secrets masked
     */
    public function __construct(
        #[ORM\Column]
        private \DateTimeImmutable $occurredAt,
        // Back-office user, as it was when acting.
        #[ORM\Column]
        private int $actorId,
        #[ORM\Column(length: 180)]
        private string $actorEmail,
        // Company of the user; null for a platform admin.
        #[ORM\Column(nullable: true)]
        private ?int $companyId,
        #[ORM\Column(length: 10)]
        private string $method,
        #[ORM\Column(length: 255)]
        private string $path,
        // API Platform operation name, e.g. "api_admin_lockers_open".
        #[ORM\Column(length: 255)]
        private string $operation,
        // Short name of the resource, e.g. "AdminLocker".
        #[ORM\Column(length: 100)]
        private string $resource,
        #[ORM\Column(length: 64, nullable: true)]
        private ?string $resourceId,
        #[ORM\Column]
        private int $statusCode,
        #[ORM\Column(type: 'json', nullable: true)]
        private ?array $payload,
        #[ORM\Column(length: 45, nullable: true)]
        private ?string $ip,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getOccurredAt(): \DateTimeImmutable
    {
        return $this->occurredAt;
    }

    public function getActorId(): int
    {
        return $this->actorId;
    }

    public function getActorEmail(): string
    {
        return $this->actorEmail;
    }

    public function getCompanyId(): ?int
    {
        return $this->companyId;
    }

    public function getMethod(): string
    {
        return $this->method;
    }

    public function getPath(): string
    {
        return $this->path;
    }

    public function getOperation(): string
    {
        return $this->operation;
    }

    public function getResource(): string
    {
        return $this->resource;
    }

    public function getResourceId(): ?string
    {
        return $this->resourceId;
    }

    public function getStatusCode(): int
    {
        return $this->statusCode;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getPayload(): ?array
    {
        return $this->payload;
    }

    public function getIp(): ?string
    {
        return $this->ip;
    }
}
