<?php

namespace App\Identity\Infrastructure\Api\Processor;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Identity\Application\VerifyCustomerEmail\VerifyCustomerEmail;
use App\Identity\Domain\Exception\InvalidAccountToken;
use App\Identity\Application\RefreshToken\RefreshTokens;
use App\Identity\Infrastructure\Api\Dto\AuthTokenOutput;
use App\Identity\Infrastructure\Api\Dto\VerifyEmailInput;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * POST /api/register/verify: confirms the address with the emailed token and
 * logs the customer in.
 *
 * @implements ProcessorInterface<VerifyEmailInput, AuthTokenOutput>
 */
final class VerifyCustomerEmailProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly VerifyCustomerEmail $verifyCustomerEmail,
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
            $customer = ($this->verifyCustomerEmail)((string) $data->token);
        } catch (InvalidAccountToken $e) {
            throw new BadRequestHttpException($e->getMessage(), $e);
        }

        return new AuthTokenOutput($this->jwtTokenManager->create($customer), $this->refreshTokens->issue($customer));
    }
}
