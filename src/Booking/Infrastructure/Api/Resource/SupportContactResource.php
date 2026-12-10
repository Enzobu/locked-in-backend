<?php

namespace App\Booking\Infrastructure\Api\Resource;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use App\Booking\Infrastructure\Api\Provider\SupportContactProvider;

/**
 * How to reach the support (#99), shown by the app next to a reservation and
 * when a locker does not open. Public: also useful before logging in.
 */
#[ApiResource(
    shortName: 'SupportContact',
    operations: [
        new Get(
            uriTemplate: '/support',
            provider: SupportContactProvider::class,
            openapi: new OpenApiOperation(
                summary: 'Support contact details',
                description: 'Email and phone of the support (phone null when there is none). For a problem on a reservation, report an incident from the app (POST /api/reservations/{id}/incidents): the support is alerted with the details of the locker.',
            ),
        ),
    ],
    normalizationContext: ['skip_null_values' => false],
)]
final class SupportContactResource
{
    public function __construct(
        public readonly string $email,
        public readonly ?string $phone,
    ) {
    }
}
