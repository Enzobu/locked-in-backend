<?php

namespace App\Booking\Infrastructure\Push;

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
 *   reservation.ending_soon, reservation.ended, reservation.overtime),
 *   `reservationId` and `category`, to open the reservation.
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

    private function send(Reservation $reservation, NotificationCategory $category, string $event): void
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
            $this->translator->trans('reservation_'.$event.'.title', $parameters, 'push', $locale),
            $this->translator->trans('reservation_'.$event.'.body', $parameters, 'push', $locale),
            ['type' => 'reservation.'.$event, 'reservationId' => (string) $reservation->getId()],
        );
    }
}
