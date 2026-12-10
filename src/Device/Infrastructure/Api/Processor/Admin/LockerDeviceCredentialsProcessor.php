<?php

declare(strict_types=1);

namespace App\Device\Infrastructure\Api\Processor\Admin;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Device\Application\RevokeDeviceCredentials\RevokeDeviceCredentials;
use App\Device\Application\RotateDeviceSecret\RotateDeviceSecret;
use App\Device\Infrastructure\Api\Resource\Admin\AdminLockerDeviceResource;
use App\Device\Infrastructure\Doctrine\Admin\AdminLockerDeviceQuery;
use App\Identity\Application\AdminScope;
use App\Shared\Infrastructure\Api\PaginatedCollection;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * POST /api/admin/locker-devices/{id}/rotate-secret and …/revoke (#71).
 *
 * @implements ProcessorInterface<mixed, AdminLockerDeviceResource>
 */
final class LockerDeviceCredentialsProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly AdminLockerDeviceQuery $query,
        private readonly AdminScope $scope,
        private readonly RotateDeviceSecret $rotateSecret,
        private readonly RevokeDeviceCredentials $revokeCredentials,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): AdminLockerDeviceResource
    {
        $id = PaginatedCollection::id($uriVariables);
        $device = ($id !== null ? $this->query->findDevice($id, $this->scope->company()) : null)
            ?? throw new NotFoundHttpException('Locker device not found.');

        return $operation->getName() === 'api_admin_locker_devices_revoke'
            ? AdminLockerDeviceResource::fromEntity(($this->revokeCredentials)($device))
            : AdminLockerDeviceResource::withSecret(($this->rotateSecret)($device));
    }
}
