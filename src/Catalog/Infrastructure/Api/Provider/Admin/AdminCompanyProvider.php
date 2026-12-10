<?php

namespace App\Catalog\Infrastructure\Api\Provider\Admin;

use ApiPlatform\Metadata\CollectionOperationInterface;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Catalog\Domain\Entity\Company;
use App\Catalog\Infrastructure\Api\Resource\Admin\AdminCompanyResource;
use App\Catalog\Infrastructure\Doctrine\Repository\CompanyRepository;
use App\Shared\Infrastructure\Api\PaginatedCollection;

/**
 * Reads companies for platform admins (the operations require ROLE_ADMIN).
 *
 * @implements ProviderInterface<AdminCompanyResource>
 */
final class AdminCompanyProvider implements ProviderInterface
{
    public function __construct(
        private readonly CompanyRepository $companies,
        private readonly PaginatedCollection $paginatedCollection,
    ) {
    }

    /**
     * @return AdminCompanyResource|iterable<AdminCompanyResource>|null
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): object|array|null
    {
        if ($operation instanceof CollectionOperationInterface) {
            $search = PaginatedCollection::stringFilter($context, 'q');

            return $this->paginatedCollection->provide(
                $operation,
                $context,
                fn (int $offset, ?int $limit) => $this->companies->paginateForAdmin($search, $offset, $limit),
                static fn (Company $company) => AdminCompanyResource::fromEntity($company),
            );
        }

        $id = PaginatedCollection::id($uriVariables);
        $company = $id !== null ? $this->companies->findById($id) : null;

        return $company !== null ? AdminCompanyResource::fromEntity($company) : null;
    }
}
