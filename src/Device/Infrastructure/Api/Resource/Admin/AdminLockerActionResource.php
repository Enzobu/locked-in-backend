<?php

namespace App\Device\Infrastructure\Api\Resource\Admin;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use ApiPlatform\OpenApi\Model\Parameter;
use App\Device\Domain\Entity\LockerAction;
use App\Device\Domain\Enum\LockerActionStatus;
use App\Device\Infrastructure\Api\Dto\Admin\ActionRequester;
use App\Device\Infrastructure\Api\Dto\Admin\ActivityLockerReference;
use App\Device\Infrastructure\Api\Dto\Admin\RemoteOpeningInput;
use App\Device\Infrastructure\Api\Processor\Admin\RemoteOpeningProcessor;
use App\Device\Infrastructure\Api\Provider\Admin\AdminLockerActivityProvider;

/**
 * Command sent to a locker (opening…), as read by the back office, most recent
 * first. Operators also open a locker of their company remotely (#89), with a
 * mandatory reason kept on the action.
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
                parameters: [
                    new Parameter(name: 'lockerId', in: 'query', description: 'Only the actions of this locker.', required: false, schema: ['type' => 'integer']),
                    new Parameter(name: 'remote', in: 'query', description: 'true: only the remote openings by back-office users (#89).', required: false, schema: ['type' => 'boolean']),
                ],
                extensionProperties: ['x-apiplatform-tag' => 'admin'],
            ),
        ),
        new Get(
            uriTemplate: '/admin/locker-actions/{id}',
            security: "is_granted('ROLE_OPERATOR')",
            provider: AdminLockerActivityProvider::class,
            openapi: new OpenApiOperation(summary: 'Get a locker action in scope', extensionProperties: ['x-apiplatform-tag' => 'admin']),
        ),
        new Post(
            uriTemplate: '/admin/lockers/{id}/open',
            name: 'api_admin_lockers_open',
            security: "is_granted('ROLE_OPERATOR')",
            input: RemoteOpeningInput::class,
            read: false,
            processor: RemoteOpeningProcessor::class,
            denormalizationContext: ['allow_extra_attributes' => false],
            openapi: new OpenApiOperation(
                summary: 'Open a locker in scope remotely',
                description: 'For a customer stuck or a maintenance, without reservation rule (an out-of-order locker is opened too). `reason` is mandatory (3 to 500 characters). Returns the recorded action (201). The device refusing or failing gives 502, not answering 504; the attempt is recorded as a failed action in both cases.',
                extensionProperties: ['x-apiplatform-tag' => 'admin'],
            ),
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
        // Reason of a remote opening by a back-office user (#89).
        public readonly ?string $reason = null,
    ) {
    }

    public static function fromEntity(LockerAction $action): self
    {
        $locker = $action->getLocker();

        return new self(
            id: $action->getId(),
            type: $action->getType()?->value,
            status: $action->getStatus(),
            locker: $locker !== null ? ActivityLockerReference::fromEntity($locker) : null,
            reservationId: $action->getReservation()?->getId(),
            requestedBy: ActionRequester::fromAction($action),
            requestedAt: $action->getRequestedAt(),
            processedAt: $action->getProcessedAt(),
            errorMessage: $action->getErrorMessage(),
            reason: $action->getReason(),
        );
    }
}
