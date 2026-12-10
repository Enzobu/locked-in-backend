<?php

namespace App\Booking\Infrastructure\Api\Processor\Admin;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Booking\Application\RefundReservation\RefundReservation;
use App\Booking\Infrastructure\Api\BookingHttpErrors;
use App\Booking\Infrastructure\Api\Dto\Admin\AdminRefundReservationInput;
use App\Booking\Infrastructure\Api\Provider\Admin\ScopedBooking;
use App\Booking\Infrastructure\Api\Resource\Admin\AdminReservationResource;
use App\Identity\Application\AdminScope;

/**
 * POST /api/admin/reservations/{id}/refund (#88).
 *
 * @implements ProcessorInterface<AdminRefundReservationInput, AdminReservationResource>
 */
final class AdminRefundReservationProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly ScopedBooking $scoped,
        private readonly AdminScope $scope,
        private readonly RefundReservation $useCase,
    ) {
    }

    /**
     * @param AdminRefundReservationInput $data
     */
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): AdminReservationResource
    {
        $reservation = $this->scoped->reservation($uriVariables);
        $reservation = BookingHttpErrors::call(fn () => ($this->useCase)($reservation, $data->toCommand($this->scope->user())));

        return AdminReservationResource::fromEntity($reservation);
    }
}
