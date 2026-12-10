<?php

declare(strict_types=1);

namespace App\Device\Infrastructure\Api\Processor;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Catalog\Domain\Entity\Locker;
use App\Device\Application\OpenLocker\OpenLocker;
use App\Device\Application\OpenLocker\OpenLockerCommand;
use App\Device\Domain\Enum\LockerCommandOutcome;
use App\Device\Infrastructure\Api\Resource\LockerOpeningResource;
use App\Identity\Domain\Entity\Customer;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * GET /api/locker/{id}/open. Translates the business outcome into an HTTP status:
 * this is the only place where locker outcomes meet HTTP.
 *
 * @implements ProcessorInterface<Locker, LockerOpeningResource>
 */
final class OpenLockerProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly OpenLocker $openLocker,
        private readonly Security $security,
    ) {
    }

    /**
     * @param Locker $data
     */
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): LockerOpeningResource
    {
        $user = $this->security->getUser();

        $result = ($this->openLocker)(new OpenLockerCommand(
            locker: $data,
            requestedBy: $user instanceof Customer ? $user : null,
        ));

        return match ($result->outcome) {
            LockerCommandOutcome::OPENED, LockerCommandOutcome::ALREADY_OPEN => new LockerOpeningResource(
                locker: (int) $data->getId(),
                status: $result->outcome->value,
            ),
            LockerCommandOutcome::TIMEOUT => throw new HttpException(Response::HTTP_GATEWAY_TIMEOUT, 'The locker did not answer in time.'),
            LockerCommandOutcome::FAILED => throw new HttpException(Response::HTTP_INTERNAL_SERVER_ERROR, 'The locker could not be opened.'),
        };
    }
}
