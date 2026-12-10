<?php

namespace App\Booking\Infrastructure\Api\Processor\Admin;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Booking\Application\ResolveIncident\ResolveIncident;
use App\Booking\Domain\Repository\LockerLookupInterface;
use App\Booking\Infrastructure\Api\BookingHttpErrors;
use App\Booking\Infrastructure\Api\Dto\Admin\ResolveIncidentInput;
use App\Booking\Infrastructure\Api\Provider\Admin\ScopedBooking;
use App\Booking\Infrastructure\Api\Resource\Admin\AdminIncidentResource;
use App\Identity\Application\AdminScope;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * POST /api/admin/incidents/{id}/resolve (#99).
 *
 * @implements ProcessorInterface<ResolveIncidentInput, AdminIncidentResource>
 */
final class ResolveIncidentProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly ScopedBooking $scoped,
        private readonly AdminScope $scope,
        private readonly LockerLookupInterface $lockers,
        private readonly ResolveIncident $resolveIncident,
    ) {
    }

    /**
     * @param ResolveIncidentInput $data
     */
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): AdminIncidentResource
    {
        $incident = $this->scoped->incident($uriVariables);

        $locker = null;
        if ($data->lockerId !== null) {
            $locker = $this->lockers->findLocker($data->lockerId);
            // A locker out of the user's scope does not exist for them.
            if ($locker === null || !$this->scope->allows($locker->getLockerBay()?->getCompany())) {
                throw new UnprocessableEntityHttpException('Unknown locker.');
            }
        }

        $incident = BookingHttpErrors::call(fn () => ($this->resolveIncident)($incident, $data->toCommand($this->scope->user(), $locker)));

        return AdminIncidentResource::fromEntity($incident);
    }
}
