<?php

namespace App\Identity\Infrastructure\Api\Processor;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Identity\Application\UpdateCustomerProfile\UpdateCustomerProfile;
use App\Identity\Domain\Exception\EmailAlreadyInUse;
use App\Identity\Infrastructure\Api\Dto\UpdateCustomerProfileInput;
use App\Identity\Infrastructure\Api\Resource\CustomerResource;
use App\Identity\Infrastructure\Security\CurrentCustomer;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * PATCH /api/customers: updates the authenticated customer.
 *
 * @implements ProcessorInterface<UpdateCustomerProfileInput, CustomerResource>
 */
final class UpdateCustomerProfileProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly UpdateCustomerProfile $updateCustomerProfile,
        private readonly CurrentCustomer $currentCustomer,
    ) {
    }

    /**
     * @param UpdateCustomerProfileInput $data
     */
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): CustomerResource
    {
        try {
            $customer = ($this->updateCustomerProfile)($this->currentCustomer->get(), $data->toCommand());
        } catch (EmailAlreadyInUse $e) {
            throw new ConflictHttpException($e->getMessage(), $e);
        }

        return CustomerResource::fromEntity($customer);
    }
}
