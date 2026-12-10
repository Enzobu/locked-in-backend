<?php

declare(strict_types=1);

namespace App\Device\Infrastructure\Api\Resource;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\Link;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use App\Device\Infrastructure\Api\Processor\OpenLockerProcessor;
use App\Device\Infrastructure\Api\Provider\LockerProvider;

/**
 * Result of a locker opening request. The LockerAction and LockerEvent
 * entities are never serialized directly.
 */
#[ApiResource(
    shortName: 'LockerOpening',
    operations: [
        // Kept as GET with a side effect for the mobile app; to be replaced by
        // a reservation-scoped POST with ownership, payment and time checks (#58).
        new Get(
            uriTemplate: '/locker/{id}/open',
            uriVariables: ['id' => new Link(fromClass: self::class, identifiers: ['locker'])],
            requirements: ['id' => '\d+'],
            name: 'app_api_locker_open',
            security: "is_granted('ROLE_CUSTOMER')",
            provider: LockerProvider::class,
            // GET is a safe method: API Platform only runs the processor when asked to.
            write: true,
            processor: OpenLockerProcessor::class,
            openapi: new OpenApiOperation(
                summary: 'Open a locker',
                description: 'Sends an open command to the locker device and waits for its answer. 404 if the locker does not exist, 504 if the device does not answer in time, 500 if the device reports a failure. Every attempt is recorded as a locker action.',
            ),
        ),
    ],
    // Plain JSON first: a request without Accept header gets application/json,
    // as with the former hand-written controller. JSON-LD stays available.
    outputFormats: ['json' => ['application/json'], 'jsonld' => ['application/ld+json']],
)]
final class LockerOpeningResource
{
    public function __construct(
        // Id of the opened locker.
        #[ApiProperty(identifier: true)]
        public readonly int $locker,
        // "opened", or "already_open" when the door was not closed.
        public readonly string $status,
    ) {
    }
}
