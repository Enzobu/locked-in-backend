<?php

namespace App\Identity\Infrastructure\Api\Processor;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Identity\Application\RefreshToken\RefreshTokens;
use App\Identity\Domain\Exception\InvalidRefreshToken;
use App\Identity\Infrastructure\Api\Dto\AuthTokenOutput;
use App\Identity\Infrastructure\Api\Dto\RefreshTokenInput;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;

/**
 * POST /api/token/refresh and /api/admin/token/refresh (#67): rotates the
 * refresh token and issues a new JWT.
 *
 * @implements ProcessorInterface<RefreshTokenInput, AuthTokenOutput>
 */
final class RefreshSessionProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly RefreshTokens $refreshTokens,
        private readonly JWTTokenManagerInterface $jwtTokenManager,
    ) {
    }

    /**
     * @param RefreshTokenInput $data
     */
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): AuthTokenOutput
    {
        try {
            [$account, $refreshToken] = $this->refreshTokens->rotate((string) $data->refreshToken, AccountTypeOfOperation::get($operation));
        } catch (InvalidRefreshToken $e) {
            throw new UnauthorizedHttpException('Bearer', $e->getMessage(), $e);
        }

        return new AuthTokenOutput($this->jwtTokenManager->create($account), $refreshToken);
    }
}
