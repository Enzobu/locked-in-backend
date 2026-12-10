<?php

namespace App\Device\Infrastructure\Api\Resource\Admin;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use ApiPlatform\OpenApi\Model\Parameter;
use App\Device\Domain\Entity\LockerAction;
use App\Device\Domain\Enum\LockerActionStatus;
use App\Device\Infrastructure\Api\Dto\Admin\ActionRequester;
use App\Device\Infrastructure\Api\Dto\Admin\ActivityLockerReference;
use App\Device\Infrastructure\Api\Provider\Admin\AdminLockerActivityProvider;

/**
 * Command sent to a locker (opening…), as read by the back office, most recent first.
 */
#[ApiResource(
    shortName: 'AdminLockerAction',
    operations: [
        new GetCollection(
            uriTemplate: '/admin/locker-actions',
            security: "is_granted('ROLE_OPERATOR')",
            provider: AdminLockerActivityProvider::class,
            openapi: new OpenApiOperation(
                summary: 'List the locker actions in scope, most recent first',
                parameters: [new Parameter(name: 'lockerId', in: 'query', description: 'Only the actions of this locker.', required: false, schema: ['type' => 'integer'])],
                extensionProperties: ['x-apiplatform-tag' => 'admin'],
            ),
        ),
        new Get(
            uriTemplate: '/admin/locker-actions/{id}',
            security: "is_granted('ROLE_OPERATOR')",
            provider: AdminLockerActivityProvider::class,
            openapi: new OpenApiOperation(summary: 'Get a locker action in scope', extensionProperties: ['x-apiplatform-tag' => 'admin']),
        ),
    ],
    normalizationContext: ['skip_null_values' => false],
)]
final class AdminLockerActionResource
{
    public function __construct(
        #[ApiProperty(identifier: true)]
        public readonly ?int $id = null,
        public readonly ?string $type = null,
        public readonly ?LockerActionStatus $status = null,
        public readonly ?ActivityLockerReference $locker = null,
        public readonly ?int $reservationId = null,
        public readonly ?ActionRequester $requestedBy = null,
        public readonly ?\DateTimeImmutable $requestedAt = null,
        public readonly ?\DateTimeImmutable $processedAt = null,
        public readonly ?string $errorMessage = null,
    ) {
    }

    public static function fromEntity(LockerAction $action): self
    {
        $locker = $action->getLocker();

        return new self(
            id: $action->getId(),
            type: $action->getType(),
            status: $action->getStatus(),
            locker: $locker !== null ? ActivityLockerReference::fromEntity($locker) : null,
            reservationId: $action->getReservation()?->getId(),
            requestedBy: ActionRequester::fromAction($action),
            requestedAt: $action->getRequestedAt(),
            processedAt: $action->getProcessedAt(),
            errorMessage: $action->getErrorMessage(),
        );
    }
}
