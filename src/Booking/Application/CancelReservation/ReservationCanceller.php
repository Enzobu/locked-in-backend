<?php

namespace App\Booking\Application\CancelReservation;

use App\Booking\Application\Audit\Actor;
use App\Booking\Application\LockerStateService;
use App\Booking\Application\Notification\ReservationNotifier;
use App\Booking\Application\PendingPaymentCanceller;
use App\Booking\Application\RefundResult;
use App\Booking\Application\ReservationRefunder;
use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Enum\ReservationAuditAction;
use App\Booking\Domain\Enum\ReservationStatus;
use App\Booking\Domain\Exception\InvalidRefundAmount;
use App\Booking\Domain\Exception\InvalidReservationTransition;
use App\Booking\Domain\Exception\NothingToRefund;
use App\Booking\Domain\Repository\ReservationAuditTrailInterface;
use App\Booking\Domain\Service\CancellationPolicy;
use App\Payment\Domain\Enum\PaymentStatus;
use App\Payment\Domain\Enum\RefundStatus;

/**
 * Cancels an unstarted reservation (PENDING or CONFIRMED) for the customer
 * (#76) or the back office (#88): cancels a pending payment, refunds as
 * decided, frees the locker, records who did it and tells the customer
 * (email with the refund, push notification).
 */
final class ReservationCanceller
{
    public function __construct(
        private readonly PendingPaymentCanceller $paymentCanceller,
        private readonly ReservationRefunder $refunder,
        private readonly LockerStateService $lockerState,
        private readonly ReservationNotifier $notifier,
        private readonly ReservationAuditTrailInterface $auditTrail,
    ) {
    }

    /**
     * @throws InvalidReservationTransition when the reservation is not PENDING or CONFIRMED
     * @throws InvalidRefundAmount          when a partial refund is out of bounds
     * @throws NothingToRefund              when a partial refund is asked on a reservation not paid
     */
    public function cancel(Reservation $reservation, CancellationRefund $refund, Actor $actor, ?string $reason, \DateTimeImmutable $now): Reservation
    {
        // Checked before refunding so an illegal cancellation never triggers a refund.
        if (!in_array($reservation->getStatus(), Reservation::CANCELLABLE_STATUSES, true)) {
            throw InvalidReservationTransition::cannot('cancelled', $reservation->getStatus());
        }

        // A payment that succeeded just before the cancellation is refunded
        // like any paid reservation; a later success is refunded by the webhook.
        if ($reservation->getStatus() === ReservationStatus::PENDING
            && $this->paymentCanceller->cancel($reservation) === PaymentStatus::SUCCEEDED) {
            $reservation->confirmPayment();
        }

        $refunded = $this->refund($reservation, $refund, $now);
        $reservation->cancel($now);

        $this->lockerState->saveAndSync($reservation, $now);
        $this->auditTrail->add($actor->entry($reservation, ReservationAuditAction::CANCELLED, $reason, [
            'refundMode' => $refund->mode,
            'refundStatus' => $reservation->getRefundStatus()->value,
            'refundAmountCents' => $refunded !== null ? $refunded->amountCents : 0,
            'refundId' => $refunded?->refundId,
        ], $now));
        $this->notifier->reservationCancelled($reservation);

        return $reservation;
    }

    private function refund(Reservation $reservation, CancellationRefund $refund, \DateTimeImmutable $now): ?RefundResult
    {
        if ($refund->mode === CancellationRefund::PARTIAL) {
            // Validated even when nothing is refundable: the request is wrong.
            return $this->refunder->refund($reservation, $refund->amountCents);
        }

        $granted = match ($refund->mode) {
            CancellationRefund::FULL => true,
            CancellationRefund::NONE => false,
            default => CancellationPolicy::grantsRefund($reservation, $now),
        };

        if ($granted && $reservation->getRefundableAmountCents() > 0) {
            return $this->refunder->refund($reservation);
        }

        // Nothing refunded now: say why, unless an earlier refund already did.
        if ($reservation->getRefundAmountCents() === 0) {
            $reservation->recordRefund($reservation->isPaid() ? RefundStatus::NOT_APPLICABLE : RefundStatus::NONE);
        }

        return null;
    }
}
