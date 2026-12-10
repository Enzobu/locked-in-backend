<?php

namespace App\Identity\Infrastructure\Api\Provider\Admin;

use ApiPlatform\Metadata\CollectionOperationInterface;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Identity\Application\AdminScope;
use App\Identity\Domain\Entity\Customer;
use App\Identity\Infrastructure\Api\Resource\Admin\AdminCustomerResource;
use App\Identity\Infrastructure\Doctrine\Repository\CustomerRepository;
use App\Shared\Infrastructure\Api\PaginatedCollection;

/**
 * Reads the customers inside the user's scope (#61).
 *
 * @implements ProviderInterface<AdminCustomerResource>
 */
final class AdminCustomerProvider implements ProviderInterface
{
    public function __construct(
        private readonly CustomerRepository $customers,
        private readonly AdminScope $scope,
        private readonly PaginatedCollection $paginatedCollection,
    ) {
    }

    /**
     * @return AdminCustomerResource|iterable<AdminCustomerResource>|null
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): object|array|null
    {
        $company = $this->scope->company();

        if ($operation instanceof CollectionOperationInterface) {
            $deleted = PaginatedCollection::boolFilter($context, 'deleted');
            $search = PaginatedCollection::stringFilter($context, 'q');

            return $this->paginatedCollection->provide(
                $operation,
                $context,
                fn (int $offset, ?int $limit) => $this->customers->paginateForAdmin($company, $deleted, $search, $offset, $limit),
                static fn (Customer $customer) => AdminCustomerResource::fromEntity($customer),
            );
        }

        $id = PaginatedCollection::id($uriVariables);
        $customer = $id !== null ? $this->customers->findOneForAdmin($id, $company) : null;

        return $customer !== null ? AdminCustomerResource::fromEntity($customer) : null;
    }
}
