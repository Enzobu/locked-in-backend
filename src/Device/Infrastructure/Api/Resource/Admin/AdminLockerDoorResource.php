<?php

declare(strict_types=1);

namespace App\Device\Infrastructure\Api\Resource\Admin;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\Put;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use App\Catalog\Domain\Entity\Locker;
use App\Device\Infrastructure\Api\Dto\Admin\LockerDoorInput;
use App\Device\Infrastructure\Api\Processor\Admin\WireLockerDoorProcessor;
use App\Device\Infrastructure\Api\Provider\Admin\AdminLockerDoorProvider;

/**
 * Door of a locker (#70): the board driving it and the door index on the
 * board. A locker without door cannot be opened.
 */
#[ApiResource(
    shortName: 'AdminLockerDoor',
    operations: [
        new Get(
            uriTemplate: '/admin/lockers/{id}/door',
            security: "is_granted('ROLE_OPERATOR')",
            provider: AdminLockerDoorProvider::class,
            openapi: new OpenApiOperation(summary: 'Get the door of a locker in scope', extensionProperties: ['x-apiplatform-tag' => 'admin']),
        ),
        new Put(
            uriTemplate: '/admin/lockers/{id}/door',
            name: 'api_admin_lockers_door',
            security: "is_granted('ROLE_ADMIN')",
            input: LockerDoorInput::class,
            read: false,
            processor: WireLockerDoorProcessor::class,
            denormalizationContext: ['allow_extra_attributes' => false],
            openapi: new OpenApiOperation(
                summary: 'Wire a locker to a door of a device of its bay',
                description: '`deviceId` is the id of an AdminLockerDevice of the same bay, `channel` the door index on the board (from 1). Both null unwire the locker.',
                extensionProperties: ['x-apiplatform-tag' => 'admin'],
            ),
        ),
    ],
    normalizationContext: ['skip_null_values' => false],
)]
final class AdminLockerDoorResource
{
    public function __construct(
        // Id of the locker.
        #[ApiProperty(identifier: true)]
        public readonly ?int $id = null,
        public readonly ?int $deviceId = null,
        public readonly ?string $deviceIdentifier = null,
        public readonly ?int $channel = null,
    ) {
    }

    public static function fromEntity(Locker $locker): self
    {
        $device = $locker->getDevice();

        return new self(
            id: $locker->getId(),
            deviceId: $device?->getId(),
            deviceIdentifier: $device?->getIdentifier(),
            channel: $locker->getChannel(),
        );
    }
}
