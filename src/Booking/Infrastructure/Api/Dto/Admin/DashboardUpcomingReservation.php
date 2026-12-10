<?php

namespace App\Booking\Infrastructure\Api\Dto\Admin;

use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Enum\ReservationStatus;

final class DashboardUpcomingReservation
{
    public function __construct(
        public readonly ?int $id,
        public readonly ?\DateTimeImmutable $startsAt,
        public readonly ?\DateTimeImmutable $endsAt,
        public readonly ReservationStatus $status,
        public readonly ?AdminCustomerReference $customer,
        public readonly ?AdminLockerReference $locker,
    ) {
    }

    public static function fromEntity(Reservation $reservation): self
    {
        $customer = $reservation->getCustomer();
        $locker = $reservation->getLocker();

        return new self(
            $reservation->getId(),
            $reservation->getStartsAt(),
            $reservation->getEndsAt(),
            $reservation->getStatus(),
            $customer !== null ? AdminCustomerReference::fromEntity($customer) : null,
            $locker !== null ? AdminLockerReference::fromEntity($locker) : null,
        );
    }
}
