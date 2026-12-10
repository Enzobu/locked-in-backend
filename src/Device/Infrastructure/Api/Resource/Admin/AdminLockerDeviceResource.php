<?php

declare(strict_types=1);

namespace App\Device\Infrastructure\Api\Resource\Admin;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use ApiPlatform\OpenApi\Model\Parameter;
use App\Catalog\Domain\Entity\Locker;
use App\Device\Domain\Entity\LockerDevice;
use App\Device\Infrastructure\Api\Dto\Admin\DeviceDoorOutput;
use App\Device\Infrastructure\Api\Dto\Admin\DeviceLockerBayReference;
use App\Device\Infrastructure\Api\Dto\Admin\RegisterLockerDeviceInput;
use App\Device\Infrastructure\Api\Dto\Admin\UpdateLockerDeviceInput;
use App\Device\Infrastructure\Api\Processor\Admin\ConfigureLockerDeviceProcessor;
use App\Device\Infrastructure\Api\Processor\Admin\LockerDeviceCredentialsProcessor;
use App\Device\Infrastructure\Api\Processor\Admin\RegisterLockerDeviceProcessor;
use App\Device\Infrastructure\Api\Provider\Admin\AdminLockerDeviceProvider;

/**
 * Locker board installed in a bay (#70). Its lockers are wired to its doors
 * with PUT /admin/lockers/{id}/door. Operators read the devices of their
 * company, with their presence and the state of their doors (#89);
 * registering, configuring or deleting one and managing its secret (#71) is
 * for platform admins. The secret is only returned by the registration and
 * the rotation.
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
            openapi: new OpenApiOperation(
                summary: 'Register a locker device in a bay',
                description: 'Returns the secret of the device, to flash into the board. It is shown only once.',
                extensionProperties: ['x-apiplatform-tag' => 'admin'],
            ),
        ),
        new Patch(
            uriTemplate: '/admin/locker-devices/{id}',
            security: "is_granted('ROLE_ADMIN')",
            input: UpdateLockerDeviceInput::class,
            inputFormats: ['json' => ['application/merge-patch+json', 'application/json']],
            read: false,
            processor: ConfigureLockerDeviceProcessor::class,
            denormalizationContext: ['allow_extra_attributes' => false],
            openapi: new OpenApiOperation(
                summary: 'Configure a locker device',
                description: 'Number of doors (`channelCount`, not below a wired channel) and bay (`lockerBayId`, only without wired locker). Absent or null fields are left unchanged.',
                extensionProperties: ['x-apiplatform-tag' => 'admin'],
            ),
        ),
        new Delete(
            uriTemplate: '/admin/locker-devices/{id}',
            security: "is_granted('ROLE_ADMIN')",
            read: false,
            processor: ConfigureLockerDeviceProcessor::class,
            openapi: new OpenApiOperation(
                summary: 'Delete a locker device without wired locker',
                description: 'The board is disconnected and cannot connect again. Its past events are kept.',
                extensionProperties: ['x-apiplatform-tag' => 'admin'],
            ),
        ),
        new Post(
            uriTemplate: '/admin/locker-devices/{id}/rotate-secret',
            name: 'api_admin_locker_devices_rotate_secret',
            status: 200,
            security: "is_granted('ROLE_ADMIN')",
            read: false,
            deserialize: false,
            validate: false,
            processor: LockerDeviceCredentialsProcessor::class,
            openapi: new OpenApiOperation(
                summary: 'Issue a new secret to a locker device',
                description: 'The previous secret stops working and the board is disconnected. Also re-enables a revoked device. Returns the new secret, shown only once. No body.',
                extensionProperties: ['x-apiplatform-tag' => 'admin'],
            ),
        ),
        new Post(
            uriTemplate: '/admin/locker-devices/{id}/revoke',
            name: 'api_admin_locker_devices_revoke',
            status: 200,
            security: "is_granted('ROLE_ADMIN')",
            read: false,
            deserialize: false,
            validate: false,
            processor: LockerDeviceCredentialsProcessor::class,
            openapi: new OpenApiOperation(
                summary: 'Revoke the secret of a locker device',
                description: 'The board is disconnected and cannot connect again; its lockers cannot be opened until a new secret is issued. No body.',
                extensionProperties: ['x-apiplatform-tag' => 'admin'],
            ),
        ),
    ],
    normalizationContext: ['skip_null_values' => false],
)]
final class AdminLockerDeviceResource
{
    /**
     * @param list<DeviceDoorOutput> $doors
     */
    public function __construct(
        #[ApiProperty(identifier: true)]
        public readonly ?int $id = null,
        // What the board sends as "deviceId" in its identify message.
        public readonly ?string $identifier = null,
        public readonly ?DeviceLockerBayReference $lockerBay = null,
        // Number of doors of the board (#89).
        public readonly int $channelCount = LockerDevice::DEFAULT_CHANNEL_COUNT,
        // Sent a message recently (heartbeat every 30 s), see LOCKER_DEVICE_OFFLINE_AFTER (#89).
        public readonly bool $online = false,
        // Last message received from the board (heartbeat included).
        public readonly ?\DateTimeImmutable $lastSeenAt = null,
        // False when the secret was revoked: the board cannot connect.
        public readonly bool $hasCredentials = false,
        public readonly ?\DateTimeImmutable $credentialsIssuedAt = null,
        public readonly ?\DateTimeImmutable $revokedAt = null,
        // Every channel of the board, with the locker wired to it (#89).
        public readonly array $doors = [],
        // Only right after registration or rotation; null otherwise.
        public readonly ?string $secret = null,
        public readonly ?\DateTimeImmutable $createdAt = null,
    ) {
    }

    /**
     * @param list<Locker> $wiredLockers the lockers wired to the device
     */
    public static function fromEntity(LockerDevice $device, bool $online, array $wiredLockers, ?string $secret = null): self
    {
        $byChannel = [];
        foreach ($wiredLockers as $locker) {
            $byChannel[(int) $locker->getChannel()] = $locker;
        }
        $doors = [];
        // A locker wired beyond the channel count (older data) is listed too.
        $last = max([$device->getChannelCount(), ...array_keys($byChannel)]);
        for ($channel = 1; $channel <= $last; ++$channel) {
            $doors[] = isset($byChannel[$channel]) ? DeviceDoorOutput::wired($channel, $byChannel[$channel]) : DeviceDoorOutput::free($channel);
        }

        return new self(
            id: $device->getId(),
            identifier: $device->getIdentifier(),
            lockerBay: DeviceLockerBayReference::fromEntity($device->getLockerBay()),
            channelCount: $device->getChannelCount(),
            online: $online,
            lastSeenAt: $device->getLastSeenAt(),
            hasCredentials: $device->hasCredentials(),
            credentialsIssuedAt: $device->getCredentialsIssuedAt(),
            revokedAt: $device->getRevokedAt(),
            doors: $doors,
            secret: $secret,
            createdAt: $device->getCreatedAt(),
        );
    }
}
