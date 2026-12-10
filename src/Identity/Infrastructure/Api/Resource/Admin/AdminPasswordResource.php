<?php

namespace App\Identity\Infrastructure\Api\Resource\Admin;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use App\Identity\Domain\Enum\AccountType;
use App\Identity\Infrastructure\Api\Dto\AcceptedRequestOutput;
use App\Identity\Infrastructure\Api\Dto\AccountEmailInput;
use App\Identity\Infrastructure\Api\Dto\ResetPasswordInput;
use App\Identity\Infrastructure\Api\Processor\AccountTypeOfOperation;
use App\Identity\Infrastructure\Api\Processor\RequestPasswordResetProcessor;
use App\Identity\Infrastructure\Api\Processor\ResetPasswordProcessor;

/**
 * Forgotten password of a back-office account (#63): same flow as the
 * customers, the link opens the back-office front (BACKOFFICE_APP_URL).
 */
#[ApiResource(
    shortName: 'AdminPassword',
    operations: [
        new Post(
            uriTemplate: '/admin/password/forgot',
            name: 'api_admin_password_forgot',
            status: 202,
            input: AccountEmailInput::class,
            output: AcceptedRequestOutput::class,
            processor: RequestPasswordResetProcessor::class,
            extraProperties: [AccountTypeOfOperation::EXTRA_PROPERTY => AccountType::BACK_OFFICE->value],
            openapi: new OpenApiOperation(
                summary: 'Forgotten password of a back-office account',
                description: 'Emails a link to choose a new password (valid 1 hour, single use). Always 202 with the same body. 429 after 5 requests in 15 minutes from the same IP.',
                extensionProperties: ['x-apiplatform-tag' => 'admin'],
            ),
        ),
        new Post(
            uriTemplate: '/admin/password/reset',
            name: 'api_admin_password_reset',
            status: 204,
            input: ResetPasswordInput::class,
            output: false,
            processor: ResetPasswordProcessor::class,
            extraProperties: [AccountTypeOfOperation::EXTRA_PROPERTY => AccountType::BACK_OFFICE->value],
            openapi: new OpenApiOperation(
                summary: 'Choose a new back-office password with the emailed token',
                description: 'Sets the new password, logs the account out everywhere and notifies it by email. 400 when the link is invalid, expired or already used.',
                extensionProperties: ['x-apiplatform-tag' => 'admin'],
            ),
        ),
    ],
    outputFormats: ['json' => ['application/json'], 'jsonld' => ['application/ld+json']],
)]
final class AdminPasswordResource
{
}
