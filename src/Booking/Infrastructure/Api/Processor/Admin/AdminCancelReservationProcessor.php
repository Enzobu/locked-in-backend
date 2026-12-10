<?php

namespace App\Booking\Infrastructure\Api\Processor\Admin;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Booking\Application\AdminCancelReservation\AdminCancelReservation;
use App\Booking\Infrastructure\Api\BookingHttpErrors;
use App\Booking\Infrastructure\Api\Dto\Admin\AdminCancelReservationInput;
use App\Booking\Infrastructure\Api\Provider\Admin\ScopedBooking;
use App\Booking\Infrastructure\Api\Resource\Admin\AdminReservationResource;
use App\Identity\Application\AdminScope;

/**
 * POST /api/admin/reservations/{id}/cancel (#88).
 *
 * @implements ProcessorInterface<AdminCancelReservationInput, AdminReservationResource>
 */
final class AdminCancelReservationProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly ScopedBooking $scoped,
        private readonly AdminScope $scope,
        private readonly AdminCancelReservation $useCase,
    ) {
    }

    /**
     * @param AdminCancelReservationInput $data
     */
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): AdminReservationResource
    {
        $reservation = $this->scoped->reservation($uriVariables);
        $reservation = BookingHttpErrors::call(fn () => ($this->useCase)($reservation, $data->toCommand($this->scope->user())));

        return AdminReservationResource::fromEntity($reservation);
    }
}
