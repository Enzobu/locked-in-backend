<?php

namespace App\Booking\Domain\Port;

use App\Booking\Domain\Entity\Incident;
use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Enum\ReservationReminder;

/**
 * Push notifications of the Booking module (#93), sent to the devices of the
 * customer of the reservation, in their language, when their notification
 * preferences allow it. Queued: these calls never wait for the push provider.
 */
interface BookingPushNotifierInterface
{
    public function notifyReservationConfirmed(Reservation $reservation): void;

    public function notifyReservationCancelled(Reservation $reservation): void;

    /**
     * End-of-reservation reminder (ENDING_SOON, ENDED or OVERTIME).
     */
    public function notifyReminder(Reservation $reservation, ReservationReminder $reminder): void;

    /**
     * An incident the customer reported is resolved (#99).
     */
    public function notifyIncidentResolved(Incident $incident): void;
}
