<?php

namespace App\Tests\Double\Booking;

use App\Booking\Domain\Entity\Incident;
use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Port\BookingMailerInterface;

/**
 * Records the Booking emails the use cases ask for (unit tests).
 */
final class RecordingBookingMailer implements BookingMailerInterface
{
    /** @var list<array{type: string, reservation: ?int}> */
    public array $sent = [];

    public bool $fail = false;

    public function sendReservationConfirmed(Reservation $reservation): void
    {
        $this->record('reservation_confirmed', $reservation);
    }

    public function sendReservationEndingSoon(Reservation $reservation): void
    {
        $this->record('reservation_ending_soon', $reservation);
    }

    public function sendOvertimeCharged(Reservation $reservation): void
    {
        $this->record('overtime_charged', $reservation);
    }

    public function sendReservationCancelled(Reservation $reservation): void
    {
        $this->record('reservation_cancelled', $reservation);
    }

    public function sendLatePaymentRefunded(Reservation $reservation): void
    {
        $this->record('late_payment_refunded', $reservation);
    }

    public function sendReservationRefunded(Reservation $reservation, int $amountCents): void
    {
        $this->record('reservation_refunded', $reservation);
    }

    public function sendIncidentResolved(Incident $incident): void
    {
        $this->record('incident_resolved', $incident->getReservation());
    }

    public function sendIncidentReported(Incident $incident): void
    {
        $this->record('incident_reported', $incident->getReservation());
    }

    /**
     * @return list<string>
     */
    public function types(): array
    {
        return array_column($this->sent, 'type');
    }

    private function record(string $type, Reservation $reservation): void
    {
        if ($this->fail) {
            throw new \RuntimeException('Mailer down');
        }

        $this->sent[] = ['type' => $type, 'reservation' => $reservation->getId()];
    }
}
