<?php

namespace App\Identity\Infrastructure\Api\Processor;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Identity\Application\RefreshToken\RefreshTokens;
use App\Identity\Infrastructure\Api\Dto\RefreshTokenInput;

/**
 * POST /api/logout and /api/admin/logout (#67): revokes the refresh token of
 * the device. The current JWT stays valid until it expires (15 minutes at most).
 *
 * @implements ProcessorInterface<RefreshTokenInput, null>
 */
final class LogoutProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly RefreshTokens $refreshTokens,
    ) {
    }

    /**
     * @param RefreshTokenInput $data
     */
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): null
    {
        $this->refreshTokens->revoke((string) $data->refreshToken);

        return null;
    }
}
