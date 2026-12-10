<?php

namespace App\Identity\Infrastructure\Api\Resource\Admin;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use App\Identity\Domain\Enum\AccountType;
use App\Identity\Infrastructure\Api\Dto\AuthTokenOutput;
use App\Identity\Infrastructure\Api\Dto\RefreshTokenInput;
use App\Identity\Infrastructure\Api\Processor\AccountTypeOfOperation;
use App\Identity\Infrastructure\Api\Processor\LogoutProcessor;
use App\Identity\Infrastructure\Api\Processor\RefreshSessionProcessor;

/**
 * Session of a back-office user (#67), same contract as the customers'.
 */
#[ApiResource(
    shortName: 'AdminSession',
    operations: [
        new Post(
            uriTemplate: '/admin/token/refresh',
            name: 'api_admin_token_refresh',
            status: 200,
            input: RefreshTokenInput::class,
            output: AuthTokenOutput::class,
            processor: RefreshSessionProcessor::class,
            extraProperties: [AccountTypeOfOperation::EXTRA_PROPERTY => AccountType::BACK_OFFICE->value],
            openapi: new OpenApiOperation(
                summary: 'Get a new back-office JWT with a refresh token',
                description: 'Single use, rotated. 401 when invalid: log in again.',
                extensionProperties: ['x-apiplatform-tag' => 'admin'],
            ),
        ),
        new Post(
            uriTemplate: '/admin/logout',
            name: 'api_admin_logout',
            status: 204,
            input: RefreshTokenInput::class,
            output: false,
            processor: LogoutProcessor::class,
            extraProperties: [AccountTypeOfOperation::EXTRA_PROPERTY => AccountType::BACK_OFFICE->value],
            openapi: new OpenApiOperation(
                summary: 'Log out this back-office device',
                description: 'Revokes the refresh token. Always 204.',
                extensionProperties: ['x-apiplatform-tag' => 'admin'],
            ),
        ),
    ],
    outputFormats: ['json' => ['application/json'], 'jsonld' => ['application/ld+json']],
)]
final class AdminSessionResource
{
}
