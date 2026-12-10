<?php

namespace App\Identity\Infrastructure\Api\Processor;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Identity\Application\ConfirmCustomerEmailChange\ConfirmCustomerEmailChange;
use App\Identity\Application\RefreshToken\RefreshTokens;
use App\Identity\Domain\Exception\EmailAlreadyInUse;
use App\Identity\Domain\Exception\InvalidAccountToken;
use App\Identity\Infrastructure\Api\Dto\AuthTokenOutput;
use App\Identity\Infrastructure\Api\Dto\VerifyEmailInput;
use App\Identity\Infrastructure\Security\CurrentCustomer;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * POST /api/customers/me/email/confirm: applies the pending email with the
 * token of the link sent to it. The previous sessions are revoked (the JWT
 * carries the email): the response carries a new token for the caller.
 *
 * @implements ProcessorInterface<VerifyEmailInput, AuthTokenOutput>
 */
final class ConfirmCustomerEmailChangeProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly ConfirmCustomerEmailChange $confirmCustomerEmailChange,
        private readonly CurrentCustomer $currentCustomer,
        private readonly JWTTokenManagerInterface $jwtTokenManager,
        private readonly RefreshTokens $refreshTokens,
    ) {
    }

    /**
     * @param VerifyEmailInput $data
     */
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): AuthTokenOutput
    {
        try {
            $customer = ($this->confirmCustomerEmailChange)($this->currentCustomer->get(), (string) $data->token);
        } catch (InvalidAccountToken $e) {
            throw new BadRequestHttpException($e->getMessage(), $e);
        } catch (EmailAlreadyInUse $e) {
            throw new ConflictHttpException($e->getMessage(), $e);
        }

        return new AuthTokenOutput($this->jwtTokenManager->create($customer), $this->refreshTokens->issue($customer));
    }
}
