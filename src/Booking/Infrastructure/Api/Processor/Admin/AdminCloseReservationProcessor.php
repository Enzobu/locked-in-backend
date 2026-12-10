<?php

namespace App\Booking\Infrastructure\Api\Processor\Admin;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Booking\Application\AdminCloseReservation\AdminCloseReservation;
use App\Booking\Infrastructure\Api\BookingHttpErrors;
use App\Booking\Infrastructure\Api\Dto\Admin\AdminCloseReservationInput;
use App\Booking\Infrastructure\Api\Provider\Admin\ScopedBooking;
use App\Booking\Infrastructure\Api\Resource\Admin\AdminReservationResource;
use App\Identity\Application\AdminScope;

/**
 * POST /api/admin/reservations/{id}/close (#88).
 *
 * @implements ProcessorInterface<AdminCloseReservationInput, AdminReservationResource>
 */
final class AdminCloseReservationProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly ScopedBooking $scoped,
        private readonly AdminScope $scope,
        private readonly AdminCloseReservation $useCase,
    ) {
    }

    /**
     * @param AdminCloseReservationInput $data
     */
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): AdminReservationResource
    {
        $reservation = $this->scoped->reservation($uriVariables);
        $reservation = BookingHttpErrors::call(fn () => ($this->useCase)($reservation, $data->toCommand($this->scope->user())));

        return AdminReservationResource::fromEntity($reservation);
    }
}
