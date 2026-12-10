<?php

namespace App\Tests\Double\Booking;

use App\Booking\Domain\Entity\Incident;
use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Enum\ReservationReminder;
use App\Booking\Domain\Port\BookingPushNotifierInterface;

/**
 * Records the Booking push notifications the use cases ask for (unit tests).
 */
final class RecordingBookingPushNotifier implements BookingPushNotifierInterface
{
    /** @var list<array{type: string, reservation: ?int}> */
    public array $sent = [];

    public function notifyReservationConfirmed(Reservation $reservation): void
    {
        $this->sent[] = ['type' => 'confirmed', 'reservation' => $reservation->getId()];
    }

    public function notifyReservationCancelled(Reservation $reservation): void
    {
        $this->sent[] = ['type' => 'cancelled', 'reservation' => $reservation->getId()];
    }

    public function notifyReminder(Reservation $reservation, ReservationReminder $reminder): void
    {
        $this->sent[] = ['type' => $reminder->value, 'reservation' => $reservation->getId()];
    }

    public function notifyIncidentResolved(Incident $incident): void
    {
        $this->sent[] = ['type' => 'incident_resolved', 'reservation' => $incident->getReservation()->getId()];
    }

    /**
     * @return list<string>
     */
    public function types(): array
    {
        return array_column($this->sent, 'type');
    }
}
