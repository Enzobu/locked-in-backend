<?php

namespace App\Identity\Infrastructure\Api\Resource;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use App\Identity\Infrastructure\Api\Dto\AcceptedRequestOutput;
use App\Identity\Infrastructure\Api\Dto\AccountEmailInput;
use App\Identity\Infrastructure\Api\Dto\AuthTokenOutput;
use App\Identity\Infrastructure\Api\Dto\ChangePasswordInput;
use App\Identity\Infrastructure\Api\Dto\ResetPasswordInput;
use App\Identity\Infrastructure\Api\Processor\ChangeCustomerPasswordProcessor;
use App\Identity\Infrastructure\Api\Processor\RequestPasswordResetProcessor;
use App\Identity\Infrastructure\Api\Processor\ResetPasswordProcessor;

/**
 * Password of a customer account: forgotten password, reset (#63) and change
 * by the authenticated customer (#64). Every change revokes the sessions of
 * the account and is notified by email.
 */
#[ApiResource(
    shortName: 'Password',
    operations: [
        new Post(
            uriTemplate: '/password/forgot',
            name: 'api_password_forgot',
            status: 202,
            input: AccountEmailInput::class,
            output: AcceptedRequestOutput::class,
            processor: RequestPasswordResetProcessor::class,
            openapi: new OpenApiOperation(
                summary: 'Forgotten password',
                description: 'Emails a link to choose a new password (valid 1 hour, single use). Always 202 with the same body, whether the address has an account or not. 429 after 5 requests in 15 minutes from the same IP.',
            ),
        ),
        new Post(
            uriTemplate: '/password/reset',
            name: 'api_password_reset',
            status: 204,
            input: ResetPasswordInput::class,
            output: false,
            processor: ResetPasswordProcessor::class,
            openapi: new OpenApiOperation(
                summary: 'Choose a new password with the emailed token',
                description: 'Sets the new password (8 characters at least), confirms the email address, logs the account out everywhere and notifies it by email. 400 when the link is invalid, expired or already used. Log in afterwards.',
            ),
        ),
        new Post(
            uriTemplate: '/customers/me/password',
            name: 'api_customer_change_password',
            status: 200,
            security: "is_granted('ROLE_CUSTOMER')",
            input: ChangePasswordInput::class,
            output: AuthTokenOutput::class,
            processor: ChangeCustomerPasswordProcessor::class,
            openapi: new OpenApiOperation(
                summary: 'Change the password of the current customer',
                description: 'Checks the current password (403 when wrong, 429 after 5 wrong passwords in 15 minutes), refuses the same password (422). Every previous token stops working, the one of the caller included: use the token of the response. The customer is notified by email.',
            ),
        ),
    ],
    outputFormats: ['json' => ['application/json'], 'jsonld' => ['application/ld+json']],
)]
final class PasswordResource
{
}
