<?php

namespace App\Booking\Domain\Port;

use App\Booking\Domain\Entity\Incident;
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

    /**
     * The back office refunded the customer, in full or in part, outside a
     * cancellation (#88): amount of this refund.
     */
    public function sendReservationRefunded(Reservation $reservation, int $amountCents): void;

    /**
     * An incident the customer reported is resolved (#99): how.
     */
    public function sendIncidentResolved(Incident $incident): void;

    /**
     * Alert to the back office: a customer reported an incident (#99). Sent
     * to the active back-office users of the locker's company and to the
     * platform support address.
     */
    public function sendIncidentReported(Incident $incident): void;
}
