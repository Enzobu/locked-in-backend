<?php

declare(strict_types=1);

namespace App\Device\Infrastructure\Api\Resource\Admin;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use ApiPlatform\OpenApi\Model\Parameter;
use App\Device\Domain\Entity\LockerDevice;
use App\Device\Infrastructure\Api\Dto\Admin\DeviceLockerBayReference;
use App\Device\Infrastructure\Api\Dto\Admin\RegisterLockerDeviceInput;
use App\Device\Infrastructure\Api\Processor\Admin\RegisterLockerDeviceProcessor;
use App\Device\Infrastructure\Api\Provider\Admin\AdminLockerDeviceProvider;

/**
 * Locker board installed in a bay (#70). Its lockers are wired to its doors
 * with PUT /admin/lockers/{id}/door. Operators read the devices of their
 * company; registering one is for platform admins.
 */
#[ApiResource(
    shortName: 'AdminLockerDevice',
    operations: [
        new GetCollection(
            uriTemplate: '/admin/locker-devices',
            security: "is_granted('ROLE_OPERATOR')",
            provider: AdminLockerDeviceProvider::class,
            openapi: new OpenApiOperation(
                summary: 'List the locker devices in scope',
                parameters: [
                    new Parameter(name: 'lockerBayId', in: 'query', description: 'Only the devices of this bay.', required: false, schema: ['type' => 'integer']),
                    new Parameter(name: 'q', in: 'query', description: 'Search on the identifier.', required: false, schema: ['type' => 'string']),
                ],
                extensionProperties: ['x-apiplatform-tag' => 'admin'],
            ),
        ),
        new Get(
            uriTemplate: '/admin/locker-devices/{id}',
            security: "is_granted('ROLE_OPERATOR')",
            provider: AdminLockerDeviceProvider::class,
            openapi: new OpenApiOperation(summary: 'Get a locker device in scope', extensionProperties: ['x-apiplatform-tag' => 'admin']),
        ),
        new Post(
            uriTemplate: '/admin/locker-devices',
            security: "is_granted('ROLE_ADMIN')",
            input: RegisterLockerDeviceInput::class,
            processor: RegisterLockerDeviceProcessor::class,
            denormalizationContext: ['allow_extra_attributes' => false],
            openapi: new OpenApiOperation(summary: 'Register a locker device in a bay', extensionProperties: ['x-apiplatform-tag' => 'admin']),
        ),
    ],
    normalizationContext: ['skip_null_values' => false],
)]
final class AdminLockerDeviceResource
{
    public function __construct(
        #[ApiProperty(identifier: true)]
        public readonly ?int $id = null,
        // What the board sends as "deviceId" in its identify message.
        public readonly ?string $identifier = null,
        public readonly ?DeviceLockerBayReference $lockerBay = null,
        public readonly ?\DateTimeImmutable $lastSeenAt = null,
        public readonly ?\DateTimeImmutable $createdAt = null,
    ) {
    }

    public static function fromEntity(LockerDevice $device): self
    {
        return new self(
            id: $device->getId(),
            identifier: $device->getIdentifier(),
            lockerBay: DeviceLockerBayReference::fromEntity($device->getLockerBay()),
            lastSeenAt: $device->getLastSeenAt(),
            createdAt: $device->getCreatedAt(),
        );
    }
}
