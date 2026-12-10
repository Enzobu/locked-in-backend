<?php

namespace App\Identity\Infrastructure\Api\Processor;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Identity\Application\ChangeCustomerPassword\ChangeCustomerPassword;
use App\Identity\Domain\Exception\InvalidPassword;
use App\Identity\Domain\Exception\SamePassword;
use App\Identity\Application\RefreshToken\RefreshTokens;
use App\Identity\Infrastructure\Api\Dto\AuthTokenOutput;
use App\Identity\Infrastructure\Api\Dto\ChangePasswordInput;
use App\Identity\Infrastructure\Security\CurrentCustomer;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * POST /api/customers/me/password (#64). The previous tokens are revoked:
 * the response carries a new one for the caller.
 *
 * Wrong current passwords are throttled per customer (same limiter as the
 * account deletion): a stolen token must not allow guessing the password.
 *
 * @implements ProcessorInterface<ChangePasswordInput, AuthTokenOutput>
 */
final class ChangeCustomerPasswordProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly ChangeCustomerPassword $changeCustomerPassword,
        private readonly CurrentCustomer $currentCustomer,
        private readonly JWTTokenManagerInterface $jwtTokenManager,
        private readonly RefreshTokens $refreshTokens,
        private readonly RateLimiterFactoryInterface $passwordConfirmationLimiter,
    ) {
    }

    /**
     * @param ChangePasswordInput $data
     */
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): AuthTokenOutput
    {
        $customer = $this->currentCustomer->get();
        $limiter = $this->passwordConfirmationLimiter->create('customer-'.$customer->getId());
        if ($limiter->consume(0)->getRemainingTokens() === 0) {
            throw new TooManyRequestsHttpException(null, 'Too many wrong passwords. Please try again later.');
        }

        try {
            ($this->changeCustomerPassword)($customer, $data->toCommand());
        } catch (InvalidPassword $e) {
            $limiter->consume(1);

            throw new AccessDeniedHttpException('Current password is incorrect.', $e);
        } catch (SamePassword $e) {
            throw new UnprocessableEntityHttpException($e->getMessage(), $e);
        }

        return new AuthTokenOutput($this->jwtTokenManager->create($customer), $this->refreshTokens->issue($customer));
    }
}
