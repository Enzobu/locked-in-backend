<?php

namespace App\Booking\Application\ExpireStaleReservations;

use App\Booking\Application\LockerStateService;
use App\Booking\Application\Notification\ReservationNotifier;
use App\Booking\Application\PendingPaymentCanceller;
use App\Booking\Domain\Repository\ReservationRepositoryInterface;
use App\Payment\Domain\Enum\PaymentStatus;

/**
 * Expires unpaid PENDING reservations created at or before a threshold and
 * frees their lockers, so a payment that is never completed does not block a
 * locker forever.
 *
 * The payment is cancelled at the provider first (#74):
 * - it succeeded in the meantime: the reservation is confirmed, not expired;
 * - it is being processed, or the provider is unreachable: the reservation is
 *   left PENDING, and examined again at the next run (the webhook usually
 *   settles it first).
 */
final class ExpireStaleReservations
{
    public function __construct(
        private readonly ReservationRepositoryInterface $reservations,
        private readonly LockerStateService $lockerState,
        private readonly PendingPaymentCanceller $paymentCanceller,
        private readonly ReservationNotifier $notifier,
    ) {
    }

    /**
     * @return int number of expired reservations
     */
    public function __invoke(\DateTimeImmutable $createdBefore): int
    {
        $expired = 0;
        foreach ($this->reservations->findExpirablePending($createdBefore) as $reservation) {
            $uncancelled = $this->paymentCanceller->cancel($reservation);

            if ($uncancelled === PaymentStatus::SUCCEEDED) {
                if ($reservation->confirmPayment()) {
                    $this->lockerState->saveAndSync($reservation);
                    $this->notifier->reservationConfirmed($reservation);
                }

                continue;
            }

            if ($uncancelled !== null) {
                continue;
            }

            if ($reservation->expire()) {
                $this->lockerState->saveAndSync($reservation);
                ++$expired;
            }
        }

        return $expired;
    }
}
