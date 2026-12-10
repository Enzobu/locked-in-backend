<?php

namespace App\Booking\Application\Notification;

use App\Booking\Domain\Entity\Incident;
use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Enum\ReservationReminder;
use App\Booking\Domain\Port\BookingMailerInterface;
use App\Booking\Domain\Port\BookingPushNotifierInterface;
use Psr\Log\LoggerInterface;

/**
 * Tells the customer what happened to a reservation, by email (#90) and push
 * notification (#93). Called by the use cases once the change is saved.
 *
 * A notification never fails the operation that triggers it (payment webhook,
 * cancellation, scheduled job): an error is logged and the operation goes on.
 * An anonymized customer is never notified.
 *
 * | Event                  | Email                     | Push                  |
 * |------------------------|---------------------------|-----------------------|
 * | payment confirmed      | confirmation with receipt | yes (updates)         |
 * | cancelled              | cancellation and refund   | yes (updates)         |
 * | 15 min before the end  | reminder                  | yes (reminders)       |
 * | end of the slot        | -                         | yes (reminders)       |
 * | overtime starts        | -                         | yes (reminders)       |
 * | closed with overtime   | overtime charged          | -                     |
 * | late payment refunded  | refund                    | -                     |
 * | refunded (back office) | refund                    | -                     |
 * | incident resolved      | resolution                | yes (updates)         |
 *
 * The back office is told about a new incident (#99) by email.
 */
final class ReservationNotifier
{
    public function __construct(
        private readonly BookingMailerInterface $mailer,
        private readonly BookingPushNotifierInterface $push,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function reservationConfirmed(Reservation $reservation): void
    {
        $this->notify($reservation, 'confirmed', [
            fn () => $this->mailer->sendReservationConfirmed($reservation),
            fn () => $this->push->notifyReservationConfirmed($reservation),
        ]);
    }

    public function reservationCancelled(Reservation $reservation): void
    {
        $this->notify($reservation, 'cancelled', [
            fn () => $this->mailer->sendReservationCancelled($reservation),
            fn () => $this->push->notifyReservationCancelled($reservation),
        ]);
    }

    public function reminder(Reservation $reservation, ReservationReminder $reminder): void
    {
        $sends = [fn () => $this->push->notifyReminder($reservation, $reminder)];
        if ($reminder === ReservationReminder::ENDING_SOON) {
            $sends[] = fn () => $this->mailer->sendReservationEndingSoon($reservation);
        }

        $this->notify($reservation, 'reminder '.$reminder->value, $sends);
    }

    /**
     * Sent once, when the reservation is closed with an overtime to pay.
     */
    public function overtimeCharged(Reservation $reservation): void
    {
        if ($reservation->getOvertimeAmountCents() <= 0) {
            return;
        }

        $this->notify($reservation, 'overtime charged', [
            fn () => $this->mailer->sendOvertimeCharged($reservation),
        ]);
    }

    public function latePaymentRefunded(Reservation $reservation): void
    {
        $this->notify($reservation, 'late payment refunded', [
            fn () => $this->mailer->sendLatePaymentRefunded($reservation),
        ]);
    }

    /**
     * A refund made by the back office, outside a cancellation (#88).
     */
    public function reservationRefunded(Reservation $reservation, int $amountCents): void
    {
        $this->notify($reservation, 'refunded', [
            fn () => $this->mailer->sendReservationRefunded($reservation, $amountCents),
        ]);
    }

    public function incidentResolved(Incident $incident): void
    {
        $this->notify($incident->getReservation(), 'incident resolved', [
            fn () => $this->mailer->sendIncidentResolved($incident),
            fn () => $this->push->notifyIncidentResolved($incident),
        ]);
    }

    /**
     * Alerts the back office of the locker's company (and the platform
     * support) about a new incident. Never fails the report.
     */
    public function incidentReported(Incident $incident): void
    {
        try {
            $this->mailer->sendIncidentReported($incident);
        } catch (\Throwable $e) {
            $this->logger->error('Alert of incident {id} failed: {error}', [
                'id' => $incident->getId(),
                'error' => $e->getMessage(),
                'exception' => $e,
            ]);
        }
    }

    /**
     * @param list<callable(): void> $sends
     */
    private function notify(Reservation $reservation, string $event, array $sends): void
    {
        $customer = $reservation->getCustomer();
        if ($customer === null || $customer->isAnonymized()) {
            return;
        }

        foreach ($sends as $send) {
            try {
                $send();
            } catch (\Throwable $e) {
                $this->logger->error('Notification "{event}" of reservation {id} failed: {error}', [
                    'event' => $event,
                    'id' => $reservation->getId(),
                    'error' => $e->getMessage(),
                    'exception' => $e,
                ]);
            }
        }
    }
}
