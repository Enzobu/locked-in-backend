<?php

namespace App\Identity\Infrastructure\Api\Resource;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use App\Identity\Infrastructure\Api\Dto\AuthTokenOutput;
use App\Identity\Infrastructure\Api\Dto\RefreshTokenInput;
use App\Identity\Infrastructure\Api\Processor\LogoutProcessor;
use App\Identity\Infrastructure\Api\Processor\RefreshSessionProcessor;

/**
 * Session of a customer (#67): POST /api/login returns a JWT valid 15 minutes
 * and a refresh token valid 30 days, exchanged here for new ones.
 */
#[ApiResource(
    shortName: 'Session',
    operations: [
        new Post(
            uriTemplate: '/token/refresh',
            name: 'api_token_refresh',
            status: 200,
            input: RefreshTokenInput::class,
            output: AuthTokenOutput::class,
            processor: RefreshSessionProcessor::class,
            openapi: new OpenApiOperation(
                summary: 'Get a new JWT with a refresh token',
                description: 'Single use: the response carries a new refresh token, the one sent stops working. 401 when it is unknown, expired, already used, or revoked (logout, password change, deactivated account): log in again.',
            ),
        ),
        new Post(
            uriTemplate: '/logout',
            name: 'api_logout',
            status: 204,
            input: RefreshTokenInput::class,
            output: false,
            processor: LogoutProcessor::class,
            openapi: new OpenApiOperation(
                summary: 'Log out this device',
                description: 'Revokes the refresh token. The current JWT expires on its own within 15 minutes. Always 204.',
            ),
        ),
    ],
    outputFormats: ['json' => ['application/json'], 'jsonld' => ['application/ld+json']],
)]
final class SessionResource
{
}
