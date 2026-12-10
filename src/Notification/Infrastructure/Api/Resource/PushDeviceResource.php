<?php

namespace App\Notification\Infrastructure\Api\Resource;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use ApiPlatform\OpenApi\Model\Response as OpenApiResponse;
use App\Notification\Infrastructure\Api\Dto\PushDeviceOutput;
use App\Notification\Infrastructure\Api\Dto\RegisterPushDeviceInput;
use App\Notification\Infrastructure\Api\Processor\RegisterPushDeviceProcessor;
use App\Notification\Infrastructure\Api\Processor\UnregisterPushDeviceProcessor;
use App\Notification\Infrastructure\Api\Provider\PushDeviceTokenProvider;

/**
 * A device of the authenticated customer that receives push notifications
 * (#93), identified by its Firebase Cloud Messaging registration token.
 * POST answers a PushDeviceOutput.
 */
#[ApiResource(
    shortName: 'PushDevice',
    operations: [
        new Post(
            uriTemplate: '/push-devices',
            name: 'api_push_devices_register',
            security: "is_granted('ROLE_CUSTOMER')",
            input: RegisterPushDeviceInput::class,
            output: PushDeviceOutput::class,
            processor: RegisterPushDeviceProcessor::class,
            denormalizationContext: ['allow_extra_attributes' => false],
            openapi: new OpenApiOperation(
                summary: 'Register the push token of this device',
                description: 'FCM registration token of the app installation (iOS and Android). Call it at each launch once logged in, and when FCM rotates the token. Idempotent: a known token is updated, and moves to the authenticated customer if another account had registered it on the same device.',
                responses: [
                    '201' => new OpenApiResponse(description: 'Registered.'),
                    '401' => new OpenApiResponse(description: 'Not authenticated.'),
                    '422' => new OpenApiResponse(description: 'Missing or invalid token or platform.'),
                ],
            ),
        ),
        new Delete(
            uriTemplate: '/push-devices/{token}',
            name: 'api_push_devices_unregister',
            requirements: ['token' => '[^/]+'],
            security: "is_granted('ROLE_CUSTOMER')",
            provider: PushDeviceTokenProvider::class,
            processor: UnregisterPushDeviceProcessor::class,
            openapi: new OpenApiOperation(
                summary: 'Unregister the push token of this device',
                description: 'Call it before logging out, or when the customer turns notifications off on the device. Idempotent: always 204, an unknown token or a token of another customer changes nothing.',
                responses: [
                    '204' => new OpenApiResponse(description: 'The device no longer receives the notifications of this customer.'),
                    '401' => new OpenApiResponse(description: 'Not authenticated.'),
                ],
            ),
        ),
    ],
    outputFormats: ['json' => ['application/json'], 'jsonld' => ['application/ld+json']],
)]
final class PushDeviceResource
{
    public function __construct(
        #[ApiProperty(identifier: true)]
        public readonly string $token = '',
    ) {
    }
}
