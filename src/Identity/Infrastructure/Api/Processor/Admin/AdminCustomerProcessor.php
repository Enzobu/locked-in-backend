<?php

namespace App\Identity\Infrastructure\Api\Processor\Admin;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Identity\Application\ChangeAccountActivation\ChangeAccountActivation;
use App\Identity\Application\SetCustomerPassword\SetCustomerPassword;
use App\Identity\Application\AdminChangeCustomerEmail\AdminChangeCustomerEmail;
use App\Identity\Application\UpdateCustomerProfile\UpdateCustomerProfile;
use App\Identity\Domain\Entity\Customer;
use App\Identity\Infrastructure\Api\Dto\Admin\AdminUpdateCustomerInput;
use App\Identity\Infrastructure\Api\IdentityHttpErrors;
use App\Identity\Infrastructure\Api\Resource\Admin\AdminCustomerResource;
use App\Identity\Infrastructure\Doctrine\Repository\CustomerRepository;
use App\Shared\Infrastructure\Api\PaginatedCollection;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Writes on /api/admin/customers/{id} (platform admins): profile update,
 * deactivation, reactivation. The profile update reuses UpdateCustomerProfile.
 *
 * @implements ProcessorInterface<AdminUpdateCustomerInput|null, AdminCustomerResource>
 */
final class AdminCustomerProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly CustomerRepository $customers,
        private readonly UpdateCustomerProfile $updateCustomerProfile,
        private readonly AdminChangeCustomerEmail $changeCustomerEmail,
        private readonly SetCustomerPassword $setCustomerPassword,
        private readonly ChangeAccountActivation $activation,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): AdminCustomerResource
    {
        $id = PaginatedCollection::id($uriVariables);
        // The write operations are for platform admins: no company scope.
        $customer = ($id !== null ? $this->customers->findOneForAdmin($id, null) : null)
            ?? throw new NotFoundHttpException('Customer not found.');

        $customer = IdentityHttpErrors::call(fn () => match ($operation->getName()) {
            'api_admin_customers_deactivate' => $this->activation->deactivateCustomer($customer),
            'api_admin_customers_reactivate' => $this->activation->reactivateCustomer($customer),
            default => $this->update($customer, $data),
        });

        return AdminCustomerResource::fromEntity($customer);
    }

    private function update(Customer $customer, mixed $data): Customer
    {
        \assert($data instanceof AdminUpdateCustomerInput);
        if ($data->email !== null) {
            $customer = ($this->changeCustomerEmail)($customer, $data->email);
        }
        $customer = ($this->updateCustomerProfile)($customer, $data->toProfileCommand());

        return $data->password !== null ? ($this->setCustomerPassword)($customer, $data->password) : $customer;
    }
}
