<?php

namespace App\Catalog\Infrastructure\Api\Resource\Admin;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\Put;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use ApiPlatform\OpenApi\Model\Parameter;
use App\Catalog\Domain\Entity\Locker;
use App\Catalog\Domain\Enum\LockerStatus;
use App\Catalog\Infrastructure\Api\Dto\Admin\AdminLockerBayReference;
use App\Catalog\Infrastructure\Api\Dto\Admin\AdminLockerDoorOutput;
use App\Catalog\Infrastructure\Api\Dto\Admin\AdminSpecificationReference;
use App\Catalog\Infrastructure\Api\Dto\Admin\CreateLockerInput;
use App\Catalog\Infrastructure\Api\Dto\Admin\LockerPriceInput;
use App\Catalog\Infrastructure\Api\Dto\Admin\UpdateLockerInput;
use App\Catalog\Infrastructure\Api\Processor\Admin\ChangeLockerPriceProcessor;
use App\Catalog\Infrastructure\Api\Processor\Admin\CreateLockerProcessor;
use App\Catalog\Infrastructure\Api\Processor\Admin\UpdateLockerProcessor;
use App\Catalog\Infrastructure\Api\Provider\Admin\AdminLockerProvider;
use App\Device\Application\DevicePresence;
use App\Device\Domain\Enum\DoorState;

/**
 * Locker as managed in the admin API. Operators see the lockers of their
 * company, with their live status (#89: board online, door state, last
 * message), set their price and open them remotely (POST
 * /admin/lockers/{id}/open); creating or editing a locker is for platform
 * admins. Reservations, actions and events of a locker are listed by
 * /admin/reservations, /admin/locker-actions and /admin/locker-events.
 */
#[ApiResource(
    shortName: 'AdminLocker',
    operations: [
        new GetCollection(
            uriTemplate: '/admin/lockers',
            security: "is_granted('ROLE_OPERATOR')",
            provider: AdminLockerProvider::class,
            openapi: new OpenApiOperation(
                summary: 'List the lockers in scope',
                parameters: [
                    new Parameter(name: 'lockerBayId', in: 'query', description: 'Only the lockers of this bay.', required: false, schema: ['type' => 'integer']),
                    new Parameter(name: 'status', in: 'query', description: 'Only the lockers with this status.', required: false, schema: ['type' => 'string', 'enum' => ['available', 'reserved', 'occupied', 'out_of_order', 'offline']]),
                    new Parameter(name: 'q', in: 'query', description: 'Search on number or device identifier.', required: false, schema: ['type' => 'string']),
                    new Parameter(name: 'doorState', in: 'query', description: 'Only the lockers whose door is in this state (#89).', required: false, schema: ['type' => 'string', 'enum' => ['open', 'closed', 'unknown']]),
                ],
                extensionProperties: ['x-apiplatform-tag' => 'admin'],
            ),
        ),
        new Get(
            uriTemplate: '/admin/lockers/{id}',
            security: "is_granted('ROLE_OPERATOR')",
            provider: AdminLockerProvider::class,
            openapi: new OpenApiOperation(summary: 'Get a locker in scope', extensionProperties: ['x-apiplatform-tag' => 'admin']),
        ),
        new Post(
            uriTemplate: '/admin/lockers',
            security: "is_granted('ROLE_ADMIN')",
            input: CreateLockerInput::class,
            processor: CreateLockerProcessor::class,
            denormalizationContext: ['allow_extra_attributes' => false],
            openapi: new OpenApiOperation(summary: 'Create a locker', extensionProperties: ['x-apiplatform-tag' => 'admin']),
        ),
        new Patch(
            uriTemplate: '/admin/lockers/{id}',
            security: "is_granted('ROLE_ADMIN')",
            input: UpdateLockerInput::class,
            inputFormats: ['json' => ['application/merge-patch+json', 'application/json']],
            read: false,
            processor: UpdateLockerProcessor::class,
            denormalizationContext: ['allow_extra_attributes' => false],
            openapi: new OpenApiOperation(summary: 'Update a locker', description: 'Absent or null fields are left unchanged.', extensionProperties: ['x-apiplatform-tag' => 'admin']),
        ),
        new Put(
            uriTemplate: '/admin/lockers/{id}/price',
            name: 'api_admin_lockers_price',
            security: "is_granted('ROLE_OPERATOR')",
            input: LockerPriceInput::class,
            read: false,
            processor: ChangeLockerPriceProcessor::class,
            denormalizationContext: ['allow_extra_attributes' => false],
            openapi: new OpenApiOperation(summary: 'Set the price of a locker in scope', description: 'The price is an integer in cents.', extensionProperties: ['x-apiplatform-tag' => 'admin']),
        ),
    ],
    normalizationContext: ['skip_null_values' => false],
)]
final class AdminLockerResource
{
    public function __construct(
        #[ApiProperty(identifier: true)]
        public readonly ?int $id = null,
        public readonly ?int $number = null,
        // Door of the locker (#70): board and channel, null when not wired.
        public readonly ?AdminLockerDoorOutput $door = null,
        public readonly ?AdminSpecificationReference $specification = null,
        public readonly ?int $priceCents = null,
        public readonly LockerStatus $status = LockerStatus::AVAILABLE,
        // Live status (#89): the board driving the door sent a message
        // recently (false when not wired), last message of that board, and
        // last state of the door reported by it.
        public readonly bool $online = false,
        public readonly ?\DateTimeImmutable $lastSeenAt = null,
        public readonly DoorState $doorState = DoorState::UNKNOWN,
        public readonly ?\DateTimeImmutable $doorStateChangedAt = null,
        public readonly ?AdminLockerBayReference $lockerBay = null,
        public readonly ?\DateTimeImmutable $createdAt = null,
        public readonly ?\DateTimeImmutable $updatedAt = null,
    ) {
    }

    public static function fromEntity(Locker $locker, DevicePresence $presence): self
    {
        $specification = $locker->getSpecification();
        $lockerBay = $locker->getLockerBay();

        return new self(
            id: $locker->getId(),
            number: $locker->getNumber(),
            door: AdminLockerDoorOutput::fromEntity($locker),
            specification: $specification !== null ? AdminSpecificationReference::fromEntity($specification) : null,
            priceCents: $locker->getPriceCents(),
            status: $locker->getStatus(),
            online: $presence->isOnline($locker->getDevice()),
            lastSeenAt: $locker->getDevice()?->getLastSeenAt() ?? $locker->getLastSeenAt(),
            doorState: $locker->getDoorState(),
            doorStateChangedAt: $locker->getDoorStateChangedAt(),
            lockerBay: $lockerBay !== null ? AdminLockerBayReference::fromEntity($lockerBay) : null,
            createdAt: $locker->getCreatedAt(),
            updatedAt: $locker->getUpdatedAt(),
        );
    }
}
