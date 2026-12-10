<?php

declare(strict_types=1);

namespace App\Device\Infrastructure\Api\Processor\Admin;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Device\Application\OpenLockerRemotely\OpenLockerRemotely;
use App\Device\Application\OpenLockerRemotely\OpenLockerRemotelyCommand;
use App\Device\Domain\Enum\LockerCommandOutcome;
use App\Device\Infrastructure\Api\DeviceHttpErrors;
use App\Device\Infrastructure\Api\Dto\Admin\RemoteOpeningInput;
use App\Device\Infrastructure\Api\Resource\Admin\AdminLockerActionResource;
use App\Device\Infrastructure\Doctrine\Admin\AdminLockerDeviceQuery;
use App\Identity\Application\AdminScope;
use App\Shared\Infrastructure\Api\PaginatedCollection;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * POST /api/admin/lockers/{id}/open (#89): remote opening by a back-office
 * user, inside its scope (a locker of another company is not found).
 *
 * @implements ProcessorInterface<RemoteOpeningInput, AdminLockerActionResource>
 */
final class RemoteOpeningProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly AdminLockerDeviceQuery $query,
        private readonly AdminScope $scope,
        private readonly OpenLockerRemotely $openLockerRemotely,
    ) {
    }

    /**
     * @param RemoteOpeningInput $data
     */
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): AdminLockerActionResource
    {
        $id = PaginatedCollection::id($uriVariables);
        $locker = ($id !== null ? $this->query->findLocker($id, $this->scope->company()) : null)
            ?? throw new NotFoundHttpException('Locker not found.');

        $opening = DeviceHttpErrors::call(fn () => ($this->openLockerRemotely)(
            new OpenLockerRemotelyCommand($locker, $this->scope->user(), (string) $data->reason),
        ));

        if ($opening->result->isSuccessful()) {
            return AdminLockerActionResource::fromEntity($opening->action);
        }

        // The failed attempt is recorded: its id lets the back office show it.
        $detail = \sprintf('(%s, locker action %d).', $opening->result->error ?? $opening->result->outcome->value, (int) $opening->action->getId());

        throw $opening->result->outcome === LockerCommandOutcome::TIMEOUT
            ? new HttpException(Response::HTTP_GATEWAY_TIMEOUT, 'The locker did not answer in time '.$detail)
            : new HttpException(Response::HTTP_BAD_GATEWAY, 'The locker could not be opened '.$detail);
    }
}
