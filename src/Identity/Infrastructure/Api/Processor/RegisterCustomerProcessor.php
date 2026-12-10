<?php

namespace App\Identity\Infrastructure\Api\Processor;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Identity\Application\RegisterCustomer\RegisterCustomer;
use App\Identity\Domain\Exception\EmailAlreadyInUse;
use App\Identity\Infrastructure\Api\Dto\RegisteredCustomerOutput;
use App\Identity\Infrastructure\Api\Dto\RegisterCustomerInput;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * POST /api/register. Rate limiting happens before deserialization, see
 * RegistrationRateLimitListener.
 *
 * @implements ProcessorInterface<RegisterCustomerInput, RegisteredCustomerOutput>
 */
final class RegisterCustomerProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly RegisterCustomer $registerCustomer,
        private readonly JWTTokenManagerInterface $jwtTokenManager,
    ) {
    }

    /**
     * @param RegisterCustomerInput $data
     */
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): RegisteredCustomerOutput
    {
        try {
            $customer = ($this->registerCustomer)($data->toCommand());
        } catch (EmailAlreadyInUse $e) {
            throw new ConflictHttpException($e->getMessage(), $e);
        }

        return new RegisteredCustomerOutput(
            id: (int) $customer->getId(),
            email: (string) $customer->getEmail(),
            token: $this->jwtTokenManager->create($customer),
        );
    }
}
