<?php

namespace App\Booking\Infrastructure\Push;

use App\Booking\Domain\Entity\Incident;
use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Enum\ReservationReminder;
use App\Booking\Domain\Port\BookingPushNotifierInterface;
use App\Booking\Infrastructure\Notification\ReservationPresenter;
use App\Notification\Application\SendPushNotification\SendPushNotification;
use App\Notification\Domain\Enum\NotificationCategory;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Push notifications of the Booking module (#93), through the Notification
 * module (devices, preferences, FCM).
 *
 * - Texts: translations/push.<locale>.yaml, in the customer's language.
 * - Data read by the app: `type` (reservation.confirmed, reservation.cancelled,
 *   reservation.ending_soon, reservation.ended, reservation.overtime,
 *   reservation.incident_resolved with `incidentId`, #99), `reservationId`
 *   and `category`, to open the reservation.
 */
final class BookingPushNotifier implements BookingPushNotifierInterface
{
    public function __construct(
        private readonly SendPushNotification $sendPushNotification,
        private readonly TranslatorInterface $translator,
        private readonly ReservationPresenter $presenter,
    ) {
    }

    public function notifyReservationConfirmed(Reservation $reservation): void
    {
        $this->send($reservation, NotificationCategory::RESERVATION_UPDATES, 'confirmed');
    }

    public function notifyReservationCancelled(Reservation $reservation): void
    {
        $this->send($reservation, NotificationCategory::RESERVATION_UPDATES, 'cancelled');
    }

    public function notifyReminder(Reservation $reservation, ReservationReminder $reminder): void
    {
        if ($reminder === ReservationReminder::NONE) {
            return;
        }

        $this->send($reservation, NotificationCategory::RESERVATION_REMINDERS, $reminder->value);
    }

    public function notifyIncidentResolved(Incident $incident): void
    {
        $this->send($incident->getReservation(), NotificationCategory::RESERVATION_UPDATES, 'incident_resolved', 'incident_resolved', ['incidentId' => (string) $incident->getId()]);
    }

    /**
     * @param array<string, string> $data
     */
    private function send(Reservation $reservation, NotificationCategory $category, string $event, ?string $key = null, array $data = []): void
    {
        $customer = $reservation->getCustomer() ?? throw new \LogicException('A reservation always has a customer.');
        $locale = $customer->getLocale();
        $details = $this->presenter->present($reservation, $locale);
        $parameters = [
            '%code%' => $details['code'],
            '%start%' => $details['startsAt'],
            '%time%' => $details['endsAtTime'],
            '%grace%' => $details['graceMinutes'],
            '%step%' => $details['overtimeStepMinutes'],
            '%price%' => $details['overtimeStepAmount'],
        ];

        ($this->sendPushNotification)(
            $customer,
            $category,
            $this->translator->trans(($key ?? 'reservation_'.$event).'.title', $parameters, 'push', $locale),
            $this->translator->trans(($key ?? 'reservation_'.$event).'.body', $parameters, 'push', $locale),
            ['type' => 'reservation.'.$event, 'reservationId' => (string) $reservation->getId()] + $data,
        );
    }
}
