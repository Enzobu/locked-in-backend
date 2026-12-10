<?php

namespace App\Booking\Domain\Port;

use App\Booking\Domain\Entity\Reservation;

/**
 * Transactional emails of the Booking module (#90, #76), sent to the customer
 * of the reservation in their language (Customer::locale). Implemented with
 * Symfony Mailer; the emails are queued (Messenger) and sent by the worker,
 * so these calls never wait for the mail server.
 *
 * The reservation is read when the call is made: the email describes its
 * state at that moment.
 */
interface BookingMailerInterface
{
    /**
     * The payment went through: confirmation with the receipt of the payment.
     */
    public function sendReservationConfirmed(Reservation $reservation): void;

    /**
     * Reminder sent before the end of an ACTIVE reservation, with the
     * overtime price.
     */
    public function sendReservationEndingSoon(Reservation $reservation): void;

    /**
     * The reservation was closed with an overtime: amount and whether the
     * charge went through or must be settled in the app.
     */
    public function sendOvertimeCharged(Reservation $reservation): void;

    /**
     * Cancellation confirmation, with the refund (or why there is none).
     */
    public function sendReservationCancelled(Reservation $reservation): void;

    /**
     * A payment that went through after the reservation was cancelled or
     * expired has been refunded.
     */
    public function sendLatePaymentRefunded(Reservation $reservation): void;
}
