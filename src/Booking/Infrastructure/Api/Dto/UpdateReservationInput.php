<?php

namespace App\Booking\Infrastructure\Api\Dto;

use App\Booking\Domain\Enum\ReservationStatus;

/**
 * Body of PATCH /api/reservations/{id}. A customer can only cancel a
 * reservation ({"status": "cancelled"}); any other field is refused (#59).
 */
final class UpdateReservationInput
{
    public ?ReservationStatus $status = null;
}
