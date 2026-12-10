<?php

namespace App\Identity\Infrastructure\Api\Processor;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Identity\Application\DeleteCustomerAccount\DeleteCustomerAccount;
use App\Identity\Domain\Exception\AccountDeletionBlocked;
use App\Identity\Domain\Exception\InvalidPassword;
use App\Identity\Infrastructure\Api\Dto\DeleteCustomerAccountInput;
use App\Identity\Infrastructure\Security\CurrentCustomer;
use App\Payment\Domain\Exception\PaymentGatewayFailure;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

/**
 * DELETE /api/customers/me: deletes the authenticated customer's account.
 *
 * @implements ProcessorInterface<DeleteCustomerAccountInput, null>
 */
final class DeleteCustomerAccountProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly DeleteCustomerAccount $deleteCustomerAccount,
        private readonly CurrentCustomer $currentCustomer,
    ) {
    }

    /**
     * @param DeleteCustomerAccountInput $data
     */
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): null
    {
        try {
            ($this->deleteCustomerAccount)($this->currentCustomer->get(), $data->toCommand());
        } catch (InvalidPassword $e) {
            throw new AccessDeniedHttpException($e->getMessage(), $e);
        } catch (AccountDeletionBlocked $e) {
            throw new ConflictHttpException($e->getMessage(), $e);
        } catch (PaymentGatewayFailure $e) {
            throw new ServiceUnavailableHttpException(null, 'The account could not be deleted at the payment provider. Please try again later.', $e);
        }

        return null;
    }
}
