<?php

namespace App\Booking\Infrastructure\Api\Processor\Admin;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Booking\Application\RemindOvertime\RemindOvertime;
use App\Booking\Application\RemindOvertime\RemindOvertimeCommand;
use App\Booking\Infrastructure\Api\BookingHttpErrors;
use App\Booking\Infrastructure\Api\Provider\Admin\ScopedBooking;
use App\Booking\Infrastructure\Api\Resource\Admin\AdminReservationResource;
use App\Identity\Application\AdminScope;

/**
 * POST /api/admin/reservations/{id}/overtime-reminder (#88). No body.
 *
 * @implements ProcessorInterface<null, AdminReservationResource>
 */
final class AdminRemindOvertimeProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly ScopedBooking $scoped,
        private readonly AdminScope $scope,
        private readonly RemindOvertime $remindOvertime,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): AdminReservationResource
    {
        $reservation = $this->scoped->reservation($uriVariables);
        $result = BookingHttpErrors::call(fn () => ($this->remindOvertime)($reservation, new RemindOvertimeCommand($this->scope->user())));

        return AdminReservationResource::fromEntity($result->reservation);
    }
}
