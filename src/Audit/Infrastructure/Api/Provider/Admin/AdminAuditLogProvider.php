<?php

declare(strict_types=1);

namespace App\Audit\Infrastructure\Api\Provider\Admin;

use ApiPlatform\Metadata\CollectionOperationInterface;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Audit\Domain\Entity\AuditLogEntry;
use App\Audit\Infrastructure\Api\Resource\Admin\AdminAuditLogResource;
use App\Audit\Infrastructure\Doctrine\AuditLogFilters;
use App\Audit\Infrastructure\Doctrine\AuditLogRepository;
use App\Identity\Application\AdminScope;
use App\Shared\Infrastructure\Api\PaginatedCollection;

/**
 * Reads the audit log inside the user's scope (#89): an operator reads the
 * actions of the users of its company; an entry out of scope is not found.
 *
 * @implements ProviderInterface<AdminAuditLogResource>
 */
final class AdminAuditLogProvider implements ProviderInterface
{
    public function __construct(
        private readonly AuditLogRepository $entries,
        private readonly AdminScope $scope,
        private readonly PaginatedCollection $paginatedCollection,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): object|array|null
    {
        $company = $this->scope->company();

        if ($operation instanceof CollectionOperationInterface) {
            $filters = new AuditLogFilters(
                actorId: PaginatedCollection::intFilter($context, 'actorId'),
                companyId: PaginatedCollection::intFilter($context, 'companyId'),
                resource: PaginatedCollection::stringFilter($context, 'resource'),
                resourceId: PaginatedCollection::stringFilter($context, 'resourceId'),
                since: PaginatedCollection::dateTimeFilter($context, 'since'),
                until: PaginatedCollection::dateTimeFilter($context, 'until'),
            );

            return $this->paginatedCollection->provide(
                $operation,
                $context,
                fn (int $offset, ?int $limit) => $this->entries->paginate($company, $filters, $offset, $limit),
                static fn (AuditLogEntry $entry) => AdminAuditLogResource::fromEntity($entry),
            );
        }

        $id = PaginatedCollection::id($uriVariables);
        $entry = $id !== null ? $this->entries->find($id, $company) : null;

        return $entry !== null ? AdminAuditLogResource::fromEntity($entry) : null;
    }
}
