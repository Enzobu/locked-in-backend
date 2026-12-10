<?php

namespace App\Payment\Application\HandlePaymentEvent;

use App\Booking\Application\LockerStateService;
use App\Booking\Domain\Entity\Reservation;
use App\Booking\Domain\Repository\ReservationRepositoryInterface;
use App\Payment\Domain\Enum\PaymentStatus;

/**
 * Applies a payment event to the reservation it pays: confirms or cancels the
 * reservation (initial payment) or updates the overtime charge status.
 *
 * Idempotent: the provider retries events, and replaying one changes nothing.
 * Event types other than the payment intent lifecycle ones are ignored.
 */
final class HandlePaymentEvent
{
    public const PAYMENT_SUCCEEDED = 'payment_intent.succeeded';
    public const PAYMENT_FAILED = 'payment_intent.payment_failed';
    public const PAYMENT_CANCELED = 'payment_intent.canceled';

    private const FLOW_INITIAL = 'initial';

    public function __construct(
        private readonly ReservationRepositoryInterface $reservations,
        private readonly LockerStateService $lockerState,
    ) {
    }

    /**
     * @return bool false when no reservation matches the payment
     */
    public function __invoke(HandlePaymentEventCommand $command): bool
    {
        $reservation = $this->findReservation($command);
        if ($reservation === null) {
            return false;
        }

        $flow = $command->flow ?? '';
        if ($flow === '') {
            $flow = $reservation->getPaymentIntentId() === $command->paymentId ? self::FLOW_INITIAL : 'overtime';
        }
        $isInitial = $flow === self::FLOW_INITIAL;
        $status = PaymentStatus::fromProvider($command->paymentStatus);

        switch ($command->eventType) {
            case self::PAYMENT_SUCCEEDED:
                if (!$isInitial) {
                    $reservation->updateOvertimePaymentStatus($status);
                    $this->reservations->save($reservation);
                } elseif ($reservation->confirmPayment()) {
                    $this->lockerState->saveAndSync($reservation);
                }
                break;

            case self::PAYMENT_FAILED:
            case self::PAYMENT_CANCELED:
                if (!$isInitial) {
                    $reservation->updateOvertimePaymentStatus($status);
                    $this->reservations->save($reservation);
                } else {
                    $reservation->failPayment($status, new \DateTimeImmutable());
                    $this->lockerState->saveAndSync($reservation);
                }
                break;
        }

        return true;
    }

    private function findReservation(HandlePaymentEventCommand $command): ?Reservation
    {
        if ($command->reservationId !== null && $command->reservationId > 0) {
            $reservation = $this->reservations->findById($command->reservationId);
            if ($reservation !== null) {
                return $reservation;
            }
        }

        return $this->reservations->findOneByPaymentId($command->paymentId);
    }
}
