<?php

namespace App\Identity\Infrastructure\Api\Processor;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Identity\Application\UpdateCustomerProfile\UpdateCustomerProfile;
use App\Identity\Domain\Exception\EmailAlreadyInUse;
use App\Identity\Domain\Exception\InvalidPassword;
use App\Identity\Domain\Exception\PasswordConfirmationRequired;
use App\Identity\Infrastructure\Api\Dto\UpdateCustomerProfileInput;
use App\Identity\Infrastructure\Api\Resource\CustomerResource;
use App\Identity\Infrastructure\Security\CurrentCustomer;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * PATCH /api/customers: updates the authenticated customer.
 *
 * An email change is confirmed by the current password: wrong passwords are
 * throttled per customer, with the limiter of the password change and the
 * account deletion.
 *
 * @implements ProcessorInterface<UpdateCustomerProfileInput, CustomerResource>
 */
final class UpdateCustomerProfileProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly UpdateCustomerProfile $updateCustomerProfile,
        private readonly CurrentCustomer $currentCustomer,
        private readonly RateLimiterFactoryInterface $passwordConfirmationLimiter,
    ) {
    }

    /**
     * @param UpdateCustomerProfileInput $data
     */
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): CustomerResource
    {
        $customer = $this->currentCustomer->get();
        $limiter = null;
        if ($data->currentPassword !== null && $data->currentPassword !== '') {
            $limiter = $this->passwordConfirmationLimiter->create('customer-'.$customer->getId());
            if ($limiter->consume(0)->getRemainingTokens() === 0) {
                throw new TooManyRequestsHttpException(null, 'Too many wrong passwords. Please try again later.');
            }
        }

        try {
            $customer = ($this->updateCustomerProfile)($customer, $data->toCommand());
        } catch (EmailAlreadyInUse $e) {
            throw new ConflictHttpException($e->getMessage(), $e);
        } catch (PasswordConfirmationRequired $e) {
            throw new UnprocessableEntityHttpException($e->getMessage(), $e);
        } catch (InvalidPassword $e) {
            $limiter?->consume(1);

            throw new AccessDeniedHttpException('Current password is incorrect.', $e);
        }

        return CustomerResource::fromEntity($customer);
    }
}
